<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Department;
use App\Models\InventoryResponse;
use App\Models\InventorySubmission;
use App\Models\Program;
use App\Models\QuestionCategory;
use App\Models\StudentInformationSheet;
use Illuminate\Http\Request;

class HistoricalRecordsController extends Controller
{
    public function index(Request $request, AcademicYear $academic_year)
    {
        $user = $request->user();

        $allowedDeptIds = $user->isCounselor() ? $user->getAllowedDepartmentIds() : null;
        $allowedProgramIds = $user->isCounselor() ? $user->getAllowedProgramIds() : null;

        $departments = $allowedDeptIds !== null
            ? (! empty($allowedDeptIds) ? Department::whereIn('id', $allowedDeptIds)->orderBy('name')->get() : collect())
            : Department::orderBy('name')->get();

        $programs = $allowedProgramIds !== null
            ? (! empty($allowedProgramIds) ? Program::whereIn('id', $allowedProgramIds)->orderBy('name')->get() : collect())
            : Program::orderBy('name')->get();

        $query = InventorySubmission::query()
            ->select('inventory_submissions.*')
            ->where('inventory_submissions.academic_year', $academic_year->label)
            ->accessibleByStaff($user)
            ->with(['user.structuredProgram.department', 'qualityAssessment', 'scores'])
            ->withCount('flags');

        if ($request->filled('search')) {
            $escaped = addcslashes((string) $request->input('search'), '%_\\');
            $term = "%{$escaped}%";
            $query->whereHas('user', function ($q) use ($term) {
                $q->where('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhere('student_id', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        if ($request->filled('department_id')) {
            $deptId = (int) $request->input('department_id');
            if ($allowedDeptIds !== null && ! in_array($deptId, $allowedDeptIds, true)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('user.structuredProgram', fn ($q) => $q->where('department_id', $deptId));
            }
        }

        if ($request->filled('program')) {
            $programInput = (string) $request->input('program');
            $matchedProgram = is_numeric($programInput)
                ? Program::find((int) $programInput)
                : Program::where('code', $programInput)->orWhere('name', $programInput)->first();

            $query->whereHas('user', function ($q) use ($programInput, $matchedProgram) {
                $q->where(function ($sub) use ($programInput, $matchedProgram) {
                    $sub->where('program', $programInput);
                    if ($matchedProgram) {
                        $sub->orWhere('program_id', $matchedProgram->id)
                            ->orWhereIn('program', array_filter([$matchedProgram->code, $matchedProgram->name]));
                    }
                });
            });
        }

        if ($request->filled('form_year_level')) {
            $formYear = (string) $request->input('form_year_level');
            $query->where('inventory_submissions.year_level', $formYear);
        }

        if ($request->filled('actual_year_level')) {
            $actualYear = (string) $request->input('actual_year_level');
            $query->whereHas('user', fn ($q) => $q->where('year_level', $actualYear));
        }

        if ($request->filled('classification')) {
            $classification = (string) $request->input('classification');
            if ($classification === 'regular') {
                $query->whereHas('user', fn ($q) => $q->where('is_irregular', false));
            } elseif ($classification === 'irregular') {
                $query->whereHas('user', fn ($q) => $q->where('is_irregular', true));
            }
        }

        if ($request->filled('status')) {
            $status = (string) $request->input('status');
            if ($status === 'submitted') {
                $query->whereNotNull('inventory_submissions.submitted_at');
            } elseif ($status === 'draft') {
                $query->whereNull('inventory_submissions.submitted_at');
            }
        }

        if ($request->filled('category')) {
            $category = (string) $request->input('category');
            $query->whereHas('responses', fn ($q) => $q->where('category', $category));
        }

        $submissions = $query
            ->orderByDesc('inventory_submissions.submitted_at')
            ->orderByDesc('inventory_submissions.id')
            ->paginate(20)
            ->withQueryString();

        $summaryCounts = InventorySubmission::query()
            ->where('academic_year', $academic_year->label)
            ->accessibleByStaff($user)
            ->selectRaw('
                COUNT(*) as total_records,
                SUM(CASE WHEN submitted_at IS NOT NULL THEN 1 ELSE 0 END) as submitted_records,
                SUM(CASE WHEN submitted_at IS NULL THEN 1 ELSE 0 END) as draft_records
            ')
            ->first();

        $categories = InventoryResponse::query()
            ->whereHas('submission', function ($q) use ($academic_year, $user) {
                $q->where('academic_year', $academic_year->label)->accessibleByStaff($user);
            })
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return view('staff.institution.historical-records', compact(
            'academic_year',
            'submissions',
            'departments',
            'programs',
            'categories',
            'summaryCounts'
        ));
    }

    public function show(Request $request, AcademicYear $academic_year, InventorySubmission $submission)
    {
        $user = $request->user();

        if ($submission->academic_year !== $academic_year->label || ! $user->canAccessSubmission($submission)) {
            abort(404);
        }

        $submission->load([
            'user.structuredProgram.department',
            'scores',
            'flags.reviewer',
            'responses',
            'qualityAssessment',
        ]);

        $responseCategoryNames = $submission->responses->pluck('category')->unique()->filter()->values()->all();
        $submissionYearLevel = $submission->year_level;

        $categories = collect();
        if (! empty($responseCategoryNames)) {
            if ($submissionYearLevel) {
                $categories = QuestionCategory::with(['questionItems.subcategory', 'yearLevelAssignments'])
                    ->forYearLevel($submissionYearLevel, $academic_year->id)
                    ->whereIn('name', $responseCategoryNames)
                    ->orderBy('display_order')
                    ->get();
            }

            $missingNames = array_values(array_diff($responseCategoryNames, $categories->pluck('name')->all()));
            if (! empty($missingNames)) {
                $fallbackCategories = QuestionCategory::with(['questionItems.subcategory', 'yearLevelAssignments'])
                    ->where('academic_year_id', $academic_year->id)
                    ->whereIn('name', $missingNames)
                    ->orderBy('display_order')
                    ->get()
                    ->unique('name');

                $categories = $categories->concat($fallbackCategories);
            }

            $categories = $categories->unique('name')->values();
        }

        foreach ($submission->responses as $response) {
            $cat = $categories->firstWhere('name', $response->category);
            if ($cat) {
                $response->questionItem = $cat->questionItems->firstWhere('item_number', $response->item_number);
            }
        }

        $groupedResponses = $submission->responses->groupBy('category');
        $responsesByCategory = collect();
        foreach ($categories as $cat) {
            if ($groupedResponses->has($cat->name)) {
                $responsesByCategory->put($cat->name, $groupedResponses->get($cat->name)->sortBy('item_number')->values());
            }
        }
        foreach ($groupedResponses as $catKey => $items) {
            if (! $responsesByCategory->has($catKey)) {
                $responsesByCategory->put($catKey, $items->sortBy('item_number')->values());
            }
        }

        $scoresByCategory = $submission->scores->groupBy('category_name');
        $studentInfoSheet = StudentInformationSheet::where('user_id', $submission->user_id)
            ->where('academic_year', $submission->academic_year)
            ->first();

        return view('staff.institution.historical-submission', compact(
            'academic_year',
            'submission',
            'categories',
            'responsesByCategory',
            'scoresByCategory',
            'studentInfoSheet'
        ));
    }
}
