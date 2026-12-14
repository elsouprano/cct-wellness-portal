<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Department;
use App\Models\InventorySubmission;
use App\Models\Program;
use App\Models\User;
use App\Services\DashboardStatsService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    public function index(Request $request, DashboardStatsService $statsService)
    {
        $user = auth()->user();

        // 1. Get filter options
        $academicYears = Cache::remember('filter_academic_years_all', 3600, fn () => AcademicYear::orderBy('label', 'desc')->get());

        $allowedDeptIds = $user->isCounselor() ? $user->getAllowedDepartmentIds() : [];
        if ($user->isCounselor()) {
            if (! empty($allowedDeptIds)) {
                $departments = Department::whereIn('id', $allowedDeptIds)->orderBy('name')->get();
                $programs = Program::whereIn('department_id', $allowedDeptIds)->orderBy('name')->get();
            } else {
                $departments = collect();
                $programs = collect();
            }
        } else {
            $departments = Cache::remember('filter_departments', 3600, fn () => Department::orderBy('name')->get());
            $programs = Cache::remember('filter_programs', 3600, fn () => Program::orderBy('name')->get());
        }

        // Distinct sections within staff scope for the Section filter dropdown
        $sections = User::where('role', 'student')
            ->accessibleByStaff($user)
            ->whereNotNull('section')
            ->whereRaw("TRIM(section) != ''")
            ->distinct()
            ->orderBy('section')
            ->pluck('section');

        $currentYear = Cache::remember('current_academic_year', 3600, fn () => AcademicYear::where('is_current', true)->first());
        $filters = $this->parseFilters($request, $user, $currentYear, $allowedDeptIds);

        // 2. Canonical participation summary for the selected academic year (matches Dashboard & Submissions Index)
        $participationSummary = $statsService->getCompletionSummary($filters['academic_year'], $user);
        $isCurrentAcademicYear = $participationSummary['isCurrentAcademicYear'];

        // 3. Build Base Query for Deduplicated Submitted Submissions (latest per student per academic year)
        $submissionsSubQuery = $this->buildDeduplicatedSubmissionIdsQuery($user, $filters, $isCurrentAcademicYear);

        $cacheVersion = Cache::get('analytics_cache_version', 1);
        $userScope = $user->isAdmin() ? 'all' : implode('-', $allowedDeptIds ?: ['none']);
        $yearScopeKey = $isCurrentAcademicYear ? 'cur' : 'hist';
        $cacheKey = 'analytics_charts_v' . $cacheVersion . '_' . $yearScopeKey . '_' . $userScope . '_' . md5(json_encode($filters));

        $chartData = Cache::remember($cacheKey, 300, function () use ($submissionsSubQuery) {
            // Chart 1: DASS-21 Severity Distribution (case-normalized subscales)
            $dass21Raw = DB::table('inventory_scores')
                ->whereIn('inventory_submission_id', $submissionsSubQuery)
                ->whereIn('category_name', ['dass21', 'DASS21', 'DASS-21'])
                ->whereNotNull('subscale_name')
                ->whereNotNull('severity_label')
                ->select('subscale_name', 'severity_label', DB::raw('count(*) as count'))
                ->groupBy('subscale_name', 'severity_label')
                ->get();

            $dass21Data = $this->normalizeDass21Distribution($dass21Raw);

            // Chart 2: Submission completion trend over time (deduplicated per student per AY)
            $trendData = DB::table('inventory_submissions')
                ->whereIn('id', $submissionsSubQuery)
                ->select(DB::raw('DATE(submitted_at) as date'), DB::raw('count(*) as count'))
                ->groupBy(DB::raw('DATE(submitted_at)'))
                ->orderBy('date')
                ->get();

            // Chart 3: Learning Style distribution (count of students by dominant preference, with tie handling)
            $learningStyleRaw = DB::table('inventory_scores')
                ->whereIn('inventory_submission_id', $submissionsSubQuery)
                ->whereIn('category_name', ['learning_style', 'Learning Style', 'learning style'])
                ->whereNotNull('subscale_name')
                ->select('inventory_submission_id', 'subscale_name', 'raw_score')
                ->get();

            $learningStyleData = $this->computeDominantLearningStyles($learningStyleRaw);

            // Chart 4: Flag rate breakdown
            $flagData = DB::table('inventory_flags')
                ->whereIn('inventory_submission_id', $submissionsSubQuery)
                ->select('flag_type', 'is_reviewed', DB::raw('count(*) as count'))
                ->groupBy('flag_type', 'is_reviewed')
                ->get();

            // Chart 5A: Comparison by Program (Average DASS-21 raw scores, normalized subscales)
            $programRaw = DB::table('inventory_scores')
                ->join('inventory_submissions', 'inventory_scores.inventory_submission_id', '=', 'inventory_submissions.id')
                ->join('users', 'inventory_submissions.user_id', '=', 'users.id')
                ->leftJoin('programs', 'users.program_id', '=', 'programs.id')
                ->whereIn('inventory_submissions.id', $submissionsSubQuery)
                ->whereIn('inventory_scores.category_name', ['dass21', 'DASS21', 'DASS-21'])
                ->whereNotNull('inventory_scores.subscale_name')
                ->select(
                    DB::raw("COALESCE(programs.name, NULLIF(TRIM(users.program), ''), 'Unassigned Program') as group_name"),
                    'inventory_scores.subscale_name',
                    DB::raw('SUM(inventory_scores.raw_score) as sum_score'),
                    DB::raw('COUNT(*) as score_count')
                )
                ->groupBy('group_name', 'inventory_scores.subscale_name')
                ->get();

            $programComparisonData = $this->normalizeComparisonAverages($programRaw);

            // Chart 5B: Comparison by Section (Average DASS-21 raw scores, normalized subscales)
            $sectionRaw = DB::table('inventory_scores')
                ->join('inventory_submissions', 'inventory_scores.inventory_submission_id', '=', 'inventory_submissions.id')
                ->join('users', 'inventory_submissions.user_id', '=', 'users.id')
                ->whereIn('inventory_submissions.id', $submissionsSubQuery)
                ->whereIn('inventory_scores.category_name', ['dass21', 'DASS21', 'DASS-21'])
                ->whereNotNull('inventory_scores.subscale_name')
                ->select(
                    DB::raw("COALESCE(NULLIF(TRIM(users.section), ''), CASE WHEN users.is_irregular = 1 THEN 'Irregular' ELSE 'Unassigned Section' END) as group_name"),
                    'inventory_scores.subscale_name',
                    DB::raw('SUM(inventory_scores.raw_score) as sum_score'),
                    DB::raw('COUNT(*) as score_count')
                )
                ->groupBy('group_name', 'inventory_scores.subscale_name')
                ->get();

            $sectionComparisonData = $this->normalizeComparisonAverages($sectionRaw);

            return compact(
                'dass21Data',
                'trendData',
                'learningStyleData',
                'flagData',
                'programComparisonData',
                'sectionComparisonData'
            );
        });

        $dass21Data = $chartData['dass21Data'];
        $trendData = $chartData['trendData'];
        $learningStyleData = $chartData['learningStyleData'];
        $flagData = $chartData['flagData'];
        $programComparisonData = $chartData['programComparisonData'];
        $sectionComparisonData = $chartData['sectionComparisonData'];
        $comparisonData = $programComparisonData;

        return view('staff.analytics.index', compact(
            'academicYears',
            'departments',
            'programs',
            'sections',
            'filters',
            'participationSummary',
            'dass21Data',
            'trendData',
            'learningStyleData',
            'flagData',
            'comparisonData',
            'programComparisonData',
            'sectionComparisonData'
        ));
    }

    public static function clearCache(): void
    {
        Cache::put('analytics_cache_version', time());
    }

    public function export(Request $request, DashboardStatsService $statsService)
    {
        $user = auth()->user();
        $currentYear = Cache::remember('current_academic_year', 3600, fn () => AcademicYear::where('is_current', true)->first());
        $allowedDeptIds = $user->isCounselor() ? $user->getAllowedDepartmentIds() : [];
        $filters = $this->parseFilters($request, $user, $currentYear, $allowedDeptIds, strictUnauthorizedDept: true);
        $academicYear = $filters['academic_year'];
        $isCurrentAcademicYear = $statsService->isCurrentAcademicYear($academicYear);

        $submissionsSubQuery = $this->buildDeduplicatedSubmissionIdsQuery($user, $filters, $isCurrentAcademicYear);

        $headers = [
            'Content-type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename=analytics_report.csv',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $rawExportRows = DB::table('inventory_scores')
            ->join('inventory_submissions', 'inventory_scores.inventory_submission_id', '=', 'inventory_submissions.id')
            ->join('users', 'inventory_submissions.user_id', '=', 'users.id')
            ->leftJoin('programs', 'users.program_id', '=', 'programs.id')
            ->whereIn('inventory_submissions.id', $submissionsSubQuery)
            ->whereIn('inventory_scores.category_name', ['dass21', 'DASS21', 'DASS-21'])
            ->whereNotNull('inventory_scores.subscale_name')
            ->whereNotNull('inventory_scores.severity_label')
            ->select(
                DB::raw("COALESCE(programs.name, NULLIF(TRIM(users.program), ''), 'Unassigned Program') as program_name"),
                DB::raw("COALESCE(NULLIF(TRIM(users.section), ''), CASE WHEN users.is_irregular = 1 THEN 'Irregular' ELSE 'Unassigned Section' END) as section_name"),
                'inventory_scores.subscale_name',
                'inventory_scores.severity_label',
                DB::raw('count(*) as count')
            )
            ->groupBy('program_name', 'section_name', 'inventory_scores.subscale_name', 'inventory_scores.severity_label')
            ->get();

        // Normalize subscale casing and merge counts across case variants
        $aggregated = [];
        foreach ($rawExportRows as $row) {
            $subscale = $this->normalizeSubscaleName($row->subscale_name);
            $severity = trim((string) $row->severity_label);
            $key = $row->program_name . '|' . $row->section_name . '|' . $subscale . '|' . $severity;
            if (! isset($aggregated[$key])) {
                $aggregated[$key] = (object) [
                    'program_name' => $row->program_name,
                    'section_name' => $row->section_name,
                    'subscale_name' => $subscale,
                    'severity_label' => $severity,
                    'count' => 0,
                ];
            }
            $aggregated[$key]->count += (int) $row->count;
        }
        $exportRows = array_values($aggregated);

        $sanitizeCsvCell = static function ($value): string {
            $str = (string) ($value ?? '');
            if ($str !== '' && preg_match('/^[\s]*[=+\-@\t\r]/', $str)) {
                return "'" . $str;
            }

            return $str;
        };

        $callback = function () use ($exportRows, $sanitizeCsvCell) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Program', 'Section', 'Subscale', 'Severity', 'Count']);

            foreach ($exportRows as $row) {
                fputcsv($file, [
                    $sanitizeCsvCell($row->program_name),
                    $sanitizeCsvCell($row->section_name),
                    $sanitizeCsvCell($row->subscale_name),
                    $sanitizeCsvCell($row->severity_label),
                    $row->count,
                ]);
            }

            fclose($file);
        };

        app(\App\Services\ActivityLogService::class)->log(
            action: 'report.analytics_exported',
            module: 'Reports',
            description: 'Downloaded analytics summary report' . ($academicYear ? " for A.Y. {$academicYear}" : '') . '.',
            newValues: array_filter([
                'report_type' => 'analytics_csv',
                'academic_year' => $academicYear,
                'year_level' => $filters['year_level'],
                'department_id' => $filters['department_id'],
                'program_id' => $filters['program_id'],
                'section' => $filters['section'],
                'date_from' => $filters['date_from'],
                'date_to' => $filters['date_to'],
            ], fn ($v) => $v !== null && $v !== ''),
        );

        return response()->stream($callback, 200, $headers);
    }

    private function parseFilters(Request $request, $user, ?AcademicYear $currentYear, array $allowedDeptIds, bool $strictUnauthorizedDept = false): array
    {
        $requestedDeptId = $request->input('department_id');
        $effectiveDeptId = null;
        $unauthorizedDept = false;

        if ($user->isCounselor()) {
            if ($requestedDeptId !== null && $requestedDeptId !== '') {
                if (in_array((int) $requestedDeptId, $allowedDeptIds, true)) {
                    $effectiveDeptId = (int) $requestedDeptId;
                } elseif ($strictUnauthorizedDept) {
                    $unauthorizedDept = true;
                }
            }
        } else {
            $effectiveDeptId = ($requestedDeptId !== null && $requestedDeptId !== '') ? (int) $requestedDeptId : null;
        }

        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $validDate = static fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        $section = is_string($request->input('section')) ? trim($request->input('section')) : null;

        return [
            'academic_year' => $request->input('academic_year', $currentYear ? $currentYear->label : null),
            'year_level' => $request->input('year_level'),
            'department_id' => $effectiveDeptId,
            'program_id' => $request->filled('program_id') ? (int) $request->input('program_id') : null,
            'section' => $section !== '' ? $section : null,
            'date_from' => $validDate($dateFrom) ? $dateFrom : null,
            'date_to' => $validDate($dateTo) ? $dateTo : null,
            '_unauthorized_dept' => $unauthorizedDept,
        ];
    }

    /**
     * Build a deduplicated subquery of latest submitted submission IDs per (user_id, academic_year)
     * so students with multiple submission records in the same academic year are counted once.
     */
    private function buildDeduplicatedSubmissionIdsQuery($user, array $filters, bool $isCurrentAcademicYear = false)
    {
        $baseQuery = $this->buildFilteredSubmissionsQuery($user, $filters, $isCurrentAcademicYear);

        return $baseQuery
            ->selectRaw('MAX(inventory_submissions.id) as id')
            ->groupBy('inventory_submissions.user_id', 'inventory_submissions.academic_year');
    }

    private function buildFilteredSubmissionsQuery($user, array $filters, bool $isCurrentAcademicYear = false)
    {
        $query = InventorySubmission::query()
            ->join('users', 'inventory_submissions.user_id', '=', 'users.id')
            ->leftJoin('programs', 'users.program_id', '=', 'programs.id')
            ->whereNotNull('inventory_submissions.submitted_at');

        if ($isCurrentAcademicYear) {
            $query->where('users.is_active', true)
                ->whereNull('users.deactivated_at');
        }

        if (! empty($filters['_unauthorized_dept'])) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isCounselor()) {
            $allowedPrograms = $user->getAllowedProgramIds();
            if (empty($allowedPrograms)) {
                return $query->whereRaw('1 = 0');
            }
            $allowedStrings = $user->getAllowedProgramStrings();
            $query->where(function ($q) use ($allowedPrograms, $allowedStrings) {
                $q->whereIn('users.program_id', $allowedPrograms);
                if (! empty($allowedStrings)) {
                    $q->orWhere(function ($fallback) use ($allowedStrings) {
                        $fallback->whereNull('users.program_id')
                            ->whereIn('users.program', $allowedStrings);
                    });
                }
            });
        }

        if ($filters['academic_year']) {
            $query->where('inventory_submissions.academic_year', $filters['academic_year']);
        }

        // Use submission-recorded year_level (falling back to users.year_level only for legacy rows with NULL)
        if ($filters['year_level']) {
            $requestedYearLevel = $filters['year_level'];
            $query->where(function ($q) use ($requestedYearLevel) {
                $q->where('inventory_submissions.year_level', $requestedYearLevel)
                    ->orWhere(function ($legacy) use ($requestedYearLevel) {
                        $legacy->whereNull('inventory_submissions.year_level')
                            ->where('users.year_level', $requestedYearLevel);
                    });
            });
        }

        if ($filters['program_id']) {
            if ($user->isCounselor() && ! in_array((int) $filters['program_id'], $user->getAllowedProgramIds() ?? [], true)) {
                return $query->whereRaw('1 = 0');
            }
            $query->where('users.program_id', $filters['program_id']);
        } elseif ($filters['department_id']) {
            $query->where('programs.department_id', $filters['department_id']);
        }

        if ($filters['section']) {
            $query->where('users.section', $filters['section']);
        }
        if ($filters['date_from']) {
            $query->where('inventory_submissions.submitted_at', '>=', $filters['date_from'] . ' 00:00:00');
        }
        if ($filters['date_to']) {
            $query->where('inventory_submissions.submitted_at', '<=', $filters['date_to'] . ' 23:59:59');
        }

        return $query;
    }

    private function normalizeSubscaleName(?string $name): string
    {
        $clean = trim((string) $name);
        if ($clean === '') {
            return 'Overall';
        }

        return match (strtolower($clean)) {
            'depression' => 'Depression',
            'anxiety' => 'Anxiety',
            'stress' => 'Stress',
            'visual' => 'Visual',
            'auditory' => 'Auditory',
            'kinesthetic' => 'Kinesthetic',
            default => ucwords(strtolower(str_replace('_', ' ', $clean))),
        };
    }

    private function normalizeDass21Distribution(Collection $rawRows): Collection
    {
        $merged = [];
        foreach ($rawRows as $row) {
            $subscale = $this->normalizeSubscaleName($row->subscale_name);
            $severity = trim((string) $row->severity_label);
            $key = $subscale . '|' . $severity;
            if (! isset($merged[$key])) {
                $merged[$key] = (object) [
                    'subscale_name' => $subscale,
                    'severity_label' => $severity,
                    'count' => 0,
                ];
            }
            $merged[$key]->count += (int) $row->count;
        }

        return collect(array_values($merged));
    }

    private function computeDominantLearningStyles(Collection $rawRows): Collection
    {
        $bySubmission = $rawRows->groupBy('inventory_submission_id');
        $counts = [
            'Visual' => 0,
            'Auditory' => 0,
            'Kinesthetic' => 0,
            'Multimodal (Tied)' => 0,
        ];

        foreach ($bySubmission as $submissionScores) {
            $styleScores = [];
            foreach ($submissionScores as $score) {
                $style = $this->normalizeSubscaleName($score->subscale_name);
                $styleScores[$style] = ($styleScores[$style] ?? 0) + (float) $score->raw_score;
            }

            if (empty($styleScores)) {
                continue;
            }

            $maxScore = max($styleScores);
            if ($maxScore <= 0) {
                continue;
            }

            $topStyles = array_keys(array_filter($styleScores, fn ($v) => $v === $maxScore));
            if (count($topStyles) > 1) {
                $counts['Multimodal (Tied)']++;
            } else {
                $winner = $topStyles[0];
                $counts[$winner] = ($counts[$winner] ?? 0) + 1;
            }
        }

        $result = [];
        foreach ($counts as $style => $studentCount) {
            if ($studentCount > 0) {
                $result[] = (object) [
                    'subscale_name' => $style,
                    'student_count' => $studentCount,
                    'total_score' => $studentCount,
                ];
            }
        }

        return collect($result);
    }

    private function normalizeComparisonAverages(Collection $rawRows): Collection
    {
        $merged = [];
        foreach ($rawRows as $row) {
            $subscale = $this->normalizeSubscaleName($row->subscale_name);
            $key = $row->group_name . '|' . $subscale;
            if (! isset($merged[$key])) {
                $merged[$key] = [
                    'group_name' => $row->group_name,
                    'subscale_name' => $subscale,
                    'sum_score' => 0.0,
                    'score_count' => 0,
                ];
            }
            $merged[$key]['sum_score'] += (float) $row->sum_score;
            $merged[$key]['score_count'] += (int) $row->score_count;
        }

        return collect(array_values($merged))->map(function ($item) {
            return (object) [
                'group_name' => $item['group_name'],
                'subscale_name' => $item['subscale_name'],
                'avg_score' => $item['score_count'] > 0
                    ? round($item['sum_score'] / $item['score_count'], 2)
                    : 0.0,
            ];
        });
    }
}
