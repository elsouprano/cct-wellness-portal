<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\InventorySubmission;
use App\Models\QuestionCategory;
use App\Models\User;
use App\Models\YearLevelAuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SectionConfirmationController extends Controller
{
    private const YEAR_MAP = [
        '1' => '1st',
        '1st' => '1st',
        '2' => '2nd',
        '2nd' => '2nd',
        '3' => '3rd',
        '3rd' => '3rd',
        '4' => '4th',
        '4th' => '4th',
    ];

    private const NEXT_YEAR_MAP = [
        '1st' => '2nd',
        '2nd' => '3rd',
        '3rd' => '4th',
    ];

    /**
     * Show the academic information confirmation prompt for the active academic year.
     */
    public function show()
    {
        $user = auth()->user();
        $currentYear = AcademicYear::where('is_current', true)->first();

        if (! $user || ! $user->needsAcademicYearConfirmation($currentYear)) {
            return redirect()->route('dashboard');
        }

        return view('student.confirm-section', compact('user', 'currentYear'));
    }

    /**
     * Validate inputs and compute server-side review summary without persisting changes.
     */
    public function review(Request $request)
    {
        $user = $request->user();
        $currentYear = AcademicYear::where('is_current', true)->first();

        if (! $user || ! $user->needsAcademicYearConfirmation($currentYear)) {
            return response()->json([
                'message' => 'Confirmation is not required.',
                'redirect' => route('dashboard'),
            ], 409);
        }

        $proposal = $this->resolveConfirmationProposal($request, $user, $currentYear);

        if ($proposal['error'] !== null) {
            return response()->json([
                'message' => $proposal['error'],
                'errors' => [
                    'is_irregular' => [$proposal['error']],
                ],
            ], 422);
        }

        $isIrregular = $proposal['is_irregular'];
        $actualYearLevel = $proposal['entered_year_level'];
        $assignedInventoryYearLevel = $proposal['assigned_inventory_year_level'];

        return response()->json([
            'valid' => true,
            'summary' => [
                'academic_year' => $currentYear?->label ?? 'Current Academic Year',
                'is_irregular' => $isIrregular,
                'classification' => $isIrregular ? 'Irregular' : 'Regular',
                'actual_year_level' => $actualYearLevel,
                'actual_year_label' => "{$actualYearLevel} Year",
                'section' => $proposal['entered_section'],
                'section_display' => $isIrregular ? 'No fixed section' : $proposal['entered_section'],
                'assigned_inventory_year_level' => $assignedInventoryYearLevel,
                'assigned_inventory_year_label' => "{$assignedInventoryYearLevel} Year Form",
            ],
        ]);
    }

    /**
     * Validate and store the student's academic information and inventory form assignment.
     */
    public function store(Request $request)
    {
        $user = $request->user();
        $currentYear = AcademicYear::where('is_current', true)->first();

        if (! $user || ! $user->needsAcademicYearConfirmation($currentYear)) {
            return redirect()->route('dashboard');
        }

        $proposal = $this->resolveConfirmationProposal($request, $user, $currentYear);

        if ($proposal['error'] !== null) {
            return back()
                ->withInput()
                ->withErrors(['is_irregular' => $proposal['error']]);
        }

        $isIrregular = $proposal['is_irregular'];
        $enteredYearLevel = $proposal['entered_year_level'];
        $enteredSection = $proposal['entered_section'];
        $assignedInventoryYearLevel = $proposal['assigned_inventory_year_level'];

        $confirmedYearLevel = $enteredYearLevel;
        $confirmedSection = $enteredSection;

        DB::transaction(function () use (
            $user,
            $currentYear,
            $enteredYearLevel,
            $enteredSection,
            $isIrregular,
            $assignedInventoryYearLevel,
            &$confirmedYearLevel,
            &$confirmedSection
        ) {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (! $lockedUser->needsAcademicYearConfirmation($currentYear)) {
                $confirmedYearLevel = $lockedUser->year_level;
                $confirmedSection = $lockedUser->section;

                return;
            }

            $oldYearLevel = $lockedUser->year_level;
            $oldSection = $lockedUser->section;

            $lockedUser->year_level = $enteredYearLevel;
            $lockedUser->section = $enteredSection;
            $lockedUser->is_irregular = $isIrregular;
            $lockedUser->inventory_year_level = $assignedInventoryYearLevel;
            $lockedUser->needs_section_confirmation = false;
            $lockedUser->year_level_confirmed = true;
            if ($currentYear) {
                $lockedUser->confirmed_academic_year_id = $currentYear->id;
            }
            $lockedUser->save();

            $confirmedYearLevel = $lockedUser->year_level;
            $confirmedSection = $lockedUser->section;

            YearLevelAuditLog::create([
                'user_id' => $lockedUser->id,
                'actor_id' => $lockedUser->id,
                'action' => 'student_academic_info_update',
                'old_year_level' => $oldYearLevel,
                'new_year_level' => $lockedUser->year_level,
                'old_section' => $oldSection,
                'new_section' => $lockedUser->section,
            ]);
        });

        $label = $confirmedSection
            ? "{$confirmedYearLevel} Year ({$confirmedSection})"
            : "{$confirmedYearLevel} Year (Irregular)";

        return redirect()->route('dashboard')->with('success', "Academic information updated: {$label}.");
    }

    /**
     * Validate student confirmation inputs and resolve the server-calculated inventory year assignment.
     *
     * @return array{is_irregular: bool, entered_year_level: string, entered_section: ?string, assigned_inventory_year_level: ?string, error: ?string}
     */
    private function resolveConfirmationProposal(Request $request, User $user, ?AcademicYear $currentYear): array
    {
        $baseValidated = $request->validate([
            'is_irregular' => ['required', 'in:0,1'],
        ], [
            'is_irregular.required' => 'Please indicate whether you are a regular or irregular student.',
            'is_irregular.in' => 'Please select a valid student classification.',
        ]);

        $isIrregular = $baseValidated['is_irregular'] === '1';

        if (! $isIrregular) {
            $request->merge([
                'year_section' => trim((string) $request->input('year_section', '')),
            ]);

            $regularValidated = $request->validate([
                'year_section' => ['required', 'string', 'regex:/^([1-4])-(\d+)$/'],
            ], [
                'year_section.required' => 'Please enter your current year and section (e.g. 2-1).',
                'year_section.regex' => 'Year and section must use the YEAR-SECTION numeric format (e.g. 1-1, 2-1, 3-2).',
            ]);

            preg_match('/^([1-4])-(\d+)$/', $regularValidated['year_section'], $matches);
            $enteredYearLevel = self::YEAR_MAP[$matches[1]];

            return [
                'is_irregular' => false,
                'entered_year_level' => $enteredYearLevel,
                'entered_section' => $regularValidated['year_section'],
                'assigned_inventory_year_level' => $enteredYearLevel,
                'error' => null,
            ];
        }

        $irregularValidated = $request->validate([
            'year_level' => ['required', 'string', 'in:1,2,3,4,1st,2nd,3rd,4th'],
        ], [
            'year_level.required' => 'Please select your current academic year level.',
            'year_level.in' => 'Please select a valid academic year level (1st to 4th Year).',
        ]);

        $enteredYearLevel = self::YEAR_MAP[$irregularValidated['year_level']];

        $latestCompletedSubmission = InventorySubmission::where('user_id', $user->id)
            ->whereNotNull('submitted_at')
            ->latest('submitted_at')
            ->latest('id')
            ->first();

        if ($latestCompletedSubmission && ! empty($latestCompletedSubmission->year_level)) {
            $nextLevel = self::NEXT_YEAR_MAP[$latestCompletedSubmission->year_level] ?? null;

            if (! $nextLevel) {
                return [
                    'is_irregular' => true,
                    'entered_year_level' => $enteredYearLevel,
                    'entered_section' => null,
                    'assigned_inventory_year_level' => null,
                    'error' => 'You have already completed the highest available inventory form (4th Year). No higher-level inventory form is available; please contact the Guidance Office.',
                ];
            }

            $assignedInventoryYearLevel = $nextLevel;
        } else {
            $assignedInventoryYearLevel = $enteredYearLevel;
        }

        if ($currentYear) {
            $formExists = QuestionCategory::forYearLevel($assignedInventoryYearLevel, $currentYear->id)->exists();
            if (! $formExists) {
                return [
                    'is_irregular' => true,
                    'entered_year_level' => $enteredYearLevel,
                    'entered_section' => null,
                    'assigned_inventory_year_level' => null,
                    'error' => "The {$assignedInventoryYearLevel} Year inventory form is not yet configured for {$currentYear->label}. Please contact the Guidance Office before continuing.",
                ];
            }
        }

        return [
            'is_irregular' => true,
            'entered_year_level' => $enteredYearLevel,
            'entered_section' => null,
            'assigned_inventory_year_level' => $assignedInventoryYearLevel,
            'error' => null,
        ];
    }
}
