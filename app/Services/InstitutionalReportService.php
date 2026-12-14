<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Department;
use App\Models\InventorySubmission;
use App\Models\Program;
use App\Models\User;
use App\Support\InstrumentLabel;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class InstitutionalReportService
{
    public const REPORT_ASSESSMENT_SUMMARY = 'assessment_summary';
    public const REPORT_PARTICIPATION_COMPLETION = 'participation_completion';
    public const REPORT_COMPARISON = 'program_year_section_comparison';

    public const NON_DIAGNOSTIC_DISCLAIMER = 'Screening Reference Notice: This aggregate report summarizes submitted Student Individual Inventory responses and scale interpretations for institutional guidance planning only. Screening scores and severity labels do not constitute clinical or psychological diagnoses, and no individual student identities or item-level responses are disclosed.';

    public const HISTORICAL_DENOMINATOR_NOTICE = 'Historical Enrollment Disclosure: Historical student enrollment rosters are not recorded in the database. Completion percentages and not-started counts are therefore unavailable for non-current academic years and are not estimated from current enrollment or submitted counts.';

    public function __construct(private readonly DashboardStatsService $statsService)
    {
    }

    /**
     * @return array<string, array{title: string, subtitle: string, filename_prefix: string}>
     */
    public static function reportCatalog(): array
    {
        return [
            self::REPORT_ASSESSMENT_SUMMARY => [
                'title' => 'Institutional Assessment Summary Report',
                'subtitle' => 'Aggregate DASS-21 severity distribution, dominant Learning Style preferences, scored instruments, and response-quality overview.',
                'filename_prefix' => 'institutional-assessment-summary',
            ],
            self::REPORT_PARTICIPATION_COMPLETION => [
                'title' => 'Student Participation & Completion Summary Report',
                'subtitle' => 'Submitted, in-progress draft, and not-started counts by school, program, and year level.',
                'filename_prefix' => 'student-participation-completion',
            ],
            self::REPORT_COMPARISON => [
                'title' => 'Program, Year-Level & Section Comparison Report',
                'subtitle' => 'Side-by-side DASS-21 subscale averages, Severe+ counts, and participation across programs, year levels, and sections.',
                'filename_prefix' => 'program-year-section-comparison',
            ],
        ];
    }

    public static function isValidReportType(string $type): bool
    {
        return array_key_exists($type, self::reportCatalog());
    }

    public function parseFilters(Request $request, User $user): array
    {
        $currentYear = AcademicYear::where('is_current', true)->first();
        $allowedDeptIds = $user->isCounselor() ? $user->getAllowedDepartmentIds() : [];
        $allowedProgramIds = $user->isCounselor() ? ($user->getAllowedProgramIds() ?? []) : [];

        $requestedDeptId = $request->input('department_id');
        $effectiveDeptId = null;
        $unauthorizedScope = false;

        if ($user->isCounselor()) {
            if ($requestedDeptId !== null && $requestedDeptId !== '') {
                if (in_array((int) $requestedDeptId, $allowedDeptIds, true)) {
                    $effectiveDeptId = (int) $requestedDeptId;
                } else {
                    $unauthorizedScope = true;
                }
            }
        } else {
            $effectiveDeptId = ($requestedDeptId !== null && $requestedDeptId !== '') ? (int) $requestedDeptId : null;
        }

        $programId = $request->filled('program_id') ? (int) $request->input('program_id') : null;
        if ($user->isCounselor() && $programId !== null && ! in_array($programId, $allowedProgramIds, true)) {
            $programId = null;
            $unauthorizedScope = true;
        }

        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $validDate = static fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        $section = is_string($request->input('section')) ? trim($request->input('section')) : null;
        $academicYear = $request->input('academic_year', $currentYear ? $currentYear->label : null);

        return [
            'academic_year' => ($academicYear !== null && $academicYear !== '') ? (string) $academicYear : null,
            'year_level' => $request->filled('year_level') ? (string) $request->input('year_level') : null,
            'department_id' => $effectiveDeptId,
            'program_id' => $programId,
            'section' => $section !== '' ? $section : null,
            'date_from' => $validDate($dateFrom) ? $dateFrom : null,
            'date_to' => $validDate($dateTo) ? $dateTo : null,
            '_unauthorized_scope' => $unauthorizedScope,
        ];
    }

    public function buildReport(string $reportType, User $user, array $filters): array
    {
        $catalog = self::reportCatalog();
        $meta = $this->buildMeta($reportType, $catalog[$reportType]['title'], $user, $filters);
        $isCurrentYear = $meta['is_current_academic_year'];

        $participation = $this->statsService->getCompletionSummary($filters['academic_year'], $user);
        $dedupSubmissionIds = $this->buildDeduplicatedSubmissionIdsQuery($user, $filters, $isCurrentYear);

        return match ($reportType) {
            self::REPORT_ASSESSMENT_SUMMARY => [
                'type' => $reportType,
                'meta' => $meta,
                'participation' => $participation,
                'quality' => $this->buildQualitySummary($dedupSubmissionIds),
                'dass21' => $this->buildDass21Distribution($dedupSubmissionIds),
                'learning_styles' => $this->buildDominantLearningStyles($dedupSubmissionIds),
                'other_instruments' => $this->buildOtherScoredInstruments($dedupSubmissionIds),
            ],
            self::REPORT_PARTICIPATION_COMPLETION => [
                'type' => $reportType,
                'meta' => $meta,
                'participation' => $participation,
                'by_school' => $this->buildParticipationBySchool($user, $filters, $isCurrentYear),
                'by_program' => $this->buildParticipationByProgram($user, $filters, $isCurrentYear),
                'by_year_level' => $this->buildParticipationByYearLevel($user, $filters, $isCurrentYear),
            ],
            self::REPORT_COMPARISON => [
                'type' => $reportType,
                'meta' => $meta,
                'participation' => $participation,
                'by_program' => $this->buildComparisonRows($dedupSubmissionIds, 'program'),
                'by_year_level' => $this->buildComparisonRows($dedupSubmissionIds, 'year_level'),
                'by_section' => $this->buildComparisonRows($dedupSubmissionIds, 'section'),
            ],
        };
    }

    /**
     * Convert a built report array into flat CSV rows (with metadata header block and formula-sanitized cells).
     *
     * @return array<int, array<int, string|int|float>>
     */
    public function toCsvRows(array $report): array
    {
        $meta = $report['meta'];
        $rows = [
            ['Report Title', $meta['title']],
            ['Academic Year', $meta['academic_year_label']],
            ['Authorized Scope', $meta['scope_label']],
            ['Active Filters', $meta['filters_label']],
            ['Generated At', $meta['generated_at']],
            ['Generated By Role', $meta['generated_by_role']],
            ['Disclaimer', $meta['disclaimer']],
        ];

        if (! $meta['is_current_academic_year']) {
            $rows[] = ['Historical Denominator Notice', $meta['historical_notice']];
        }

        $rows[] = [];

        if ($report['type'] === self::REPORT_ASSESSMENT_SUMMARY) {
            $p = $report['participation'];
            $q = $report['quality'];
            $rows[] = ['SECTION: PARTICIPATION & QUALITY OVERVIEW'];
            $rows[] = ['Metric', 'Value'];
            $rows[] = ['Registered Active Students (Current Scope)', $p['isCurrentAcademicYear'] ? $p['registeredStudentsCount'] : 'Unavailable (Historical A.Y.)'];
            $rows[] = ['Submitted Students', $p['submittedCount']];
            $rows[] = ['In-Progress Drafts', $p['inProgressCount']];
            $rows[] = ['Not Started', $p['isCurrentAcademicYear'] ? ($p['notStartedCount'] ?? 0) : 'Unavailable (Historical A.Y.)'];
            $rows[] = ['Completion Rate (%)', $p['completionPercentage'] !== null ? $p['completionPercentage'] . '%' : 'Unavailable (Historical A.Y.)'];
            $rows[] = ['Filtered Submitted Inventories', $q['total_submitted']];
            $rows[] = ['No Quality Flags Detected', $q['acceptable']];
            $rows[] = ['Needs Quality Review / Flagged', $q['flagged']];
            $rows[] = ['Unreviewed Flag Items', $q['unreviewed_flags']];
            $rows[] = [];

            $rows[] = ['SECTION: DASS-21 SEVERITY DISTRIBUTION'];
            $rows[] = ['Subscale', 'Normal', 'Mild', 'Moderate', 'Severe', 'Extremely Severe', 'Total'];
            foreach ($report['dass21'] as $row) {
                $rows[] = [
                    $row['subscale'],
                    $row['Normal'],
                    $row['Mild'],
                    $row['Moderate'],
                    $row['Severe'],
                    $row['Extremely Severe'],
                    $row['total'],
                ];
            }
            $rows[] = [];

            $rows[] = ['SECTION: DOMINANT LEARNING STYLE DISTRIBUTION (STUDENTS)'];
            $rows[] = ['Dominant Style', 'Student Count', 'Percentage'];
            foreach ($report['learning_styles'] as $row) {
                $rows[] = [$row['style'], $row['count'], $row['percentage'] . '%'];
            }
            $rows[] = [];

            $rows[] = ['SECTION: OTHER SCORED INSTRUMENTS'];
            $rows[] = ['Instrument', 'Subscale', 'Students Scored', 'Average Raw Score'];
            foreach ($report['other_instruments'] as $row) {
                $rows[] = [$row['instrument'], $row['subscale'], $row['student_count'], $row['avg_raw_score']];
            }
        } elseif ($report['type'] === self::REPORT_PARTICIPATION_COMPLETION) {
            $isCur = $meta['is_current_academic_year'];
            $hasDateFilter = (bool) ($meta['has_date_filter'] ?? false);

            foreach ([
                'SECTION: PARTICIPATION BY SCHOOL' => ['School', $report['by_school']],
                'SECTION: PARTICIPATION BY PROGRAM' => ['Program', $report['by_program']],
                'SECTION: PARTICIPATION BY YEAR LEVEL' => ['Year Level', $report['by_year_level']],
            ] as $heading => [$labelCol, $dataset]) {
                $rows[] = [$heading];
                if ($hasDateFilter) {
                    $rows[] = [$labelCol, 'Registered (Current)', 'Submitted (In Window)', 'Submitted (Outside Window)', 'In Progress (Draft)', 'Not Started', 'In-Window Completion %'];
                } else {
                    $rows[] = [$labelCol, 'Registered (Current)', 'Submitted', 'In Progress (Draft)', 'Not Started', 'Completion %'];
                }
                foreach ($dataset as $row) {
                    if ($hasDateFilter) {
                        $rows[] = [
                            $row['label'],
                            $isCur ? $row['registered'] : 'Unavailable',
                            $row['submitted'],
                            $row['submitted_outside_window'],
                            $row['in_progress'],
                            $isCur ? $row['not_started'] : 'Unavailable',
                            $row['completion_percentage'] !== null ? $row['completion_percentage'] . '%' : 'Unavailable',
                        ];
                    } else {
                        $rows[] = [
                            $row['label'],
                            $isCur ? $row['registered'] : 'Unavailable',
                            $row['submitted'],
                            $row['in_progress'],
                            $isCur ? $row['not_started'] : 'Unavailable',
                            $row['completion_percentage'] !== null ? $row['completion_percentage'] . '%' : 'Unavailable',
                        ];
                    }
                }
                $rows[] = [];
            }
        } elseif ($report['type'] === self::REPORT_COMPARISON) {
            foreach ([
                'SECTION: COMPARISON BY PROGRAM' => ['Program', $report['by_program']],
                'SECTION: COMPARISON BY YEAR LEVEL' => ['Year Level', $report['by_year_level']],
                'SECTION: COMPARISON BY SECTION' => ['Section', $report['by_section']],
            ] as $heading => [$labelCol, $dataset]) {
                $rows[] = [$heading];
                $rows[] = [$labelCol, 'Submitted Students', 'Avg Depression (Raw)', 'Avg Anxiety (Raw)', 'Avg Stress (Raw)', 'DASS-21 Severe+ Students'];
                foreach ($dataset as $row) {
                    $rows[] = [
                        $row['group'],
                        $row['submitted_students'],
                        $row['avg_depression'] !== null ? $row['avg_depression'] : 'N/A',
                        $row['avg_anxiety'] !== null ? $row['avg_anxiety'] : 'N/A',
                        $row['avg_stress'] !== null ? $row['avg_stress'] : 'N/A',
                        $row['severe_plus_students'],
                    ];
                }
                $rows[] = [];
            }
        }

        return array_map(
            fn (array $row) => array_map(fn ($cell) => self::sanitizeCsvCell($cell), $row),
            $rows
        );
    }

    public static function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && preg_match('/^[\s]*[=+\-@\t\r]/', $str)) {
            return "'" . $str;
        }

        return $str;
    }

    private function buildMeta(string $reportType, string $title, User $user, array $filters): array
    {
        $isCurrentYear = $this->statsService->isCurrentAcademicYear($filters['academic_year']);

        if ($user->isCounselor()) {
            $deptNames = Department::whereIn('id', $user->getAllowedDepartmentIds())
                ->orderBy('name')
                ->pluck('name')
                ->all();
            $scopeLabel = ! empty($deptNames)
                ? 'Assigned School(s): ' . implode(', ', $deptNames)
                : 'Unassigned Counselor Scope';
            $roleLabel = 'Guidance Counselor';
        } else {
            $scopeLabel = 'All Schools (Institutional Scope)';
            $roleLabel = 'Guidance Director';
        }

        $activeFilters = [];
        if ($filters['year_level']) {
            $activeFilters[] = 'Year Level: ' . $filters['year_level'];
        }
        if ($filters['department_id']) {
            $deptName = Department::where('id', $filters['department_id'])->value('name');
            $activeFilters[] = 'School: ' . ($deptName ?? '#' . $filters['department_id']);
        }
        if ($filters['program_id']) {
            $progName = Program::where('id', $filters['program_id'])->value('name');
            $activeFilters[] = 'Program: ' . ($progName ?? '#' . $filters['program_id']);
        }
        if ($filters['section']) {
            $activeFilters[] = 'Section: ' . $filters['section'];
        }
        if ($filters['date_from'] || $filters['date_to']) {
            $activeFilters[] = 'Submitted Dates: ' . ($filters['date_from'] ?? 'Any') . ' to ' . ($filters['date_to'] ?? 'Any');
        }

        return [
            'report_type' => $reportType,
            'title' => $title,
            'academic_year' => $filters['academic_year'],
            'academic_year_label' => $filters['academic_year'] ?? 'All Academic Years',
            'is_current_academic_year' => $isCurrentYear,
            'has_date_filter' => ! empty($filters['date_from']) || ! empty($filters['date_to']),
            'scope_label' => $scopeLabel,
            'filters_label' => ! empty($activeFilters) ? implode(' | ', $activeFilters) : 'None (Full Academic-Year Scope)',
            'generated_at' => now()->format('F d, Y h:i A'),
            'generated_by_role' => $roleLabel,
            'disclaimer' => self::NON_DIAGNOSTIC_DISCLAIMER,
            'historical_notice' => self::HISTORICAL_DENOMINATOR_NOTICE,
        ];
    }

    private function buildDeduplicatedSubmissionIdsQuery(User $user, array $filters, bool $isCurrentYear)
    {
        return $this->buildFilteredSubmissionsQuery($user, $filters, $isCurrentYear)
            ->selectRaw('MAX(inventory_submissions.id) as id')
            ->groupBy('inventory_submissions.user_id', 'inventory_submissions.academic_year');
    }

    private function buildFilteredSubmissionsQuery(User $user, array $filters, bool $isCurrentYear)
    {
        $query = InventorySubmission::query()
            ->join('users', 'inventory_submissions.user_id', '=', 'users.id')
            ->leftJoin('programs', 'users.program_id', '=', 'programs.id')
            ->whereNotNull('inventory_submissions.submitted_at');

        if (! empty($filters['_unauthorized_scope'])) {
            return $query->whereRaw('1 = 0');
        }

        if ($isCurrentYear) {
            $query->where('users.is_active', true)
                ->whereNull('users.deactivated_at');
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

    private function buildQualitySummary($dedupSubmissionIds): array
    {
        $totalSubmitted = DB::table('inventory_submissions')
            ->whereIn('id', $dedupSubmissionIds)
            ->count();

        $flagged = DB::table('inventory_submissions')
            ->whereIn('id', $dedupSubmissionIds)
            ->where(function ($q) {
                $q->where('quality_classification', 'FOR REVIEW')
                    ->orWhereExists(function ($sub) {
                        $sub->select(DB::raw(1))
                            ->from('inventory_flags')
                            ->whereColumn('inventory_flags.inventory_submission_id', 'inventory_submissions.id');
                    });
            })
            ->count();

        $unreviewedFlags = DB::table('inventory_flags')
            ->whereIn('inventory_submission_id', $dedupSubmissionIds)
            ->where('is_reviewed', false)
            ->count();

        return [
            'total_submitted' => $totalSubmitted,
            'flagged' => $flagged,
            'acceptable' => max(0, $totalSubmitted - $flagged),
            'unreviewed_flags' => $unreviewedFlags,
        ];
    }

    private function buildDass21Distribution($dedupSubmissionIds): array
    {
        $raw = DB::table('inventory_scores')
            ->whereIn('inventory_submission_id', $dedupSubmissionIds)
            ->whereIn('category_name', ['dass21', 'DASS21', 'DASS-21'])
            ->whereNotNull('subscale_name')
            ->whereNotNull('severity_label')
            ->select('subscale_name', 'severity_label', DB::raw('count(*) as count'))
            ->groupBy('subscale_name', 'severity_label')
            ->get();

        $matrix = [];
        foreach (['Depression', 'Anxiety', 'Stress'] as $sub) {
            $matrix[$sub] = [
                'subscale' => $sub,
                'Normal' => 0,
                'Mild' => 0,
                'Moderate' => 0,
                'Severe' => 0,
                'Extremely Severe' => 0,
                'total' => 0,
            ];
        }

        foreach ($raw as $row) {
            $sub = $this->normalizeSubscaleName($row->subscale_name);
            $sev = trim((string) $row->severity_label);
            if (! isset($matrix[$sub])) {
                $matrix[$sub] = [
                    'subscale' => $sub,
                    'Normal' => 0,
                    'Mild' => 0,
                    'Moderate' => 0,
                    'Severe' => 0,
                    'Extremely Severe' => 0,
                    'total' => 0,
                ];
            }
            if (array_key_exists($sev, $matrix[$sub])) {
                $matrix[$sub][$sev] += (int) $row->count;
                $matrix[$sub]['total'] += (int) $row->count;
            }
        }

        return array_values($matrix);
    }

    private function buildDominantLearningStyles($dedupSubmissionIds): array
    {
        $raw = DB::table('inventory_scores')
            ->whereIn('inventory_submission_id', $dedupSubmissionIds)
            ->whereIn('category_name', ['learning_style', 'Learning Style', 'learning style'])
            ->whereNotNull('subscale_name')
            ->select('inventory_submission_id', 'subscale_name', 'raw_score')
            ->get();

        $counts = [
            'Visual' => 0,
            'Auditory' => 0,
            'Kinesthetic' => 0,
            'Multimodal (Tied)' => 0,
        ];

        foreach ($raw->groupBy('inventory_submission_id') as $subScores) {
            $styleScores = [];
            foreach ($subScores as $score) {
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

        $total = array_sum($counts);
        $rows = [];
        foreach ($counts as $style => $count) {
            $rows[] = [
                'style' => $style,
                'count' => $count,
                'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0,
            ];
        }

        return $rows;
    }

    private function buildOtherScoredInstruments($dedupSubmissionIds): array
    {
        $raw = DB::table('inventory_scores')
            ->whereIn('inventory_submission_id', $dedupSubmissionIds)
            ->whereNotIn('category_name', ['dass21', 'DASS21', 'DASS-21', 'learning_style', 'Learning Style', 'learning style'])
            ->select(
                'category_name',
                'subscale_name',
                DB::raw('COUNT(*) as student_count'),
                DB::raw('AVG(raw_score) as avg_raw_score')
            )
            ->groupBy('category_name', 'subscale_name')
            ->orderBy('category_name')
            ->orderBy('subscale_name')
            ->get();

        return $raw->map(fn ($row) => [
            'instrument' => InstrumentLabel::for((string) $row->category_name),
            'subscale' => $row->subscale_name ? $this->normalizeSubscaleName($row->subscale_name) : 'Overall Total',
            'student_count' => (int) $row->student_count,
            'avg_raw_score' => round((float) $row->avg_raw_score, 2),
        ])->all();
    }

    private function buildParticipationBySchool(User $user, array $filters, bool $isCurrentYear): array
    {
        return $this->buildParticipationBreakdown(
            $user,
            $filters,
            $isCurrentYear,
            "COALESCE(departments.name, 'Unassigned School')",
            "COALESCE(departments.name, 'Unassigned School')"
        );
    }

    private function buildParticipationByProgram(User $user, array $filters, bool $isCurrentYear): array
    {
        return $this->buildParticipationBreakdown(
            $user,
            $filters,
            $isCurrentYear,
            "COALESCE(programs.name, NULLIF(TRIM(users.program), ''), 'Unassigned Program')",
            "COALESCE(programs.name, NULLIF(TRIM(users.program), ''), 'Unassigned Program')"
        );
    }

    private function buildParticipationByYearLevel(User $user, array $filters, bool $isCurrentYear): array
    {
        return $this->buildParticipationBreakdown(
            $user,
            $filters,
            $isCurrentYear,
            "COALESCE(NULLIF(TRIM(users.year_level), ''), 'Unassigned')",
            "COALESCE(NULLIF(TRIM(inventory_submissions.year_level), ''), NULLIF(TRIM(users.year_level), ''), 'Unassigned')"
        );
    }

    private function buildParticipationBreakdown(
        User $user,
        array $filters,
        bool $isCurrentYear,
        string $registeredGroupExpr,
        string $submissionGroupExpr
    ): array {
        if (! empty($filters['_unauthorized_scope'])) {
            return [];
        }

        // 1. Registered active students (only meaningful as denominator for the current academic year)
        $registeredMap = [];
        if ($isCurrentYear) {
            $regQuery = User::query()
                ->leftJoin('programs', 'users.program_id', '=', 'programs.id')
                ->leftJoin('departments', 'programs.department_id', '=', 'departments.id')
                ->where('users.role', 'student')
                ->where('users.is_active', true)
                ->whereNull('users.deactivated_at');

            $this->applyStaffUserFilter($regQuery, $user, $filters);

            if ($filters['year_level']) {
                $regQuery->where('users.year_level', $filters['year_level']);
            }

            $registeredMap = $regQuery
                ->selectRaw("{$registeredGroupExpr} as group_label, COUNT(DISTINCT users.id) as cnt")
                ->groupBy('group_label')
                ->pluck('cnt', 'group_label')
                ->map(fn ($v) => (int) $v)
                ->all();
        }

        // 2. Submitted students within active filters (including date_from / date_to if set)
        $subQuery = $this->buildFilteredSubmissionsQuery($user, $filters, $isCurrentYear)
            ->leftJoin('departments', 'programs.department_id', '=', 'departments.id');

        $submittedMap = $subQuery
            ->selectRaw("{$submissionGroupExpr} as group_label, COUNT(DISTINCT inventory_submissions.user_id) as cnt")
            ->groupBy('group_label')
            ->pluck('cnt', 'group_label')
            ->map(fn ($v) => (int) $v)
            ->all();

        // 2b. Total submitted students across the full academic year (ignoring date_from/date_to)
        // so students who submitted outside the selected date window are never misclassified as Not Started.
        $hasDateFilter = ! empty($filters['date_from']) || ! empty($filters['date_to']);
        if ($hasDateFilter) {
            $filtersWithoutDates = array_merge($filters, ['date_from' => null, 'date_to' => null]);
            $allSubQuery = $this->buildFilteredSubmissionsQuery($user, $filtersWithoutDates, $isCurrentYear)
                ->leftJoin('departments', 'programs.department_id', '=', 'departments.id');

            $allSubmittedMap = $allSubQuery
                ->selectRaw("{$submissionGroupExpr} as group_label, COUNT(DISTINCT inventory_submissions.user_id) as cnt")
                ->groupBy('group_label')
                ->pluck('cnt', 'group_label')
                ->map(fn ($v) => (int) $v)
                ->all();
        } else {
            $allSubmittedMap = $submittedMap;
        }

        // 3. In-progress draft students (submitted_at IS NULL and no submitted record for the selected AY)
        $draftQuery = InventorySubmission::query()
            ->join('users', 'inventory_submissions.user_id', '=', 'users.id')
            ->leftJoin('programs', 'users.program_id', '=', 'programs.id')
            ->leftJoin('departments', 'programs.department_id', '=', 'departments.id')
            ->whereNull('inventory_submissions.submitted_at');

        if ($isCurrentYear) {
            $draftQuery->where('users.is_active', true)
                ->whereNull('users.deactivated_at');
        }
        $this->applyStaffUserFilter($draftQuery, $user, $filters);

        if ($filters['academic_year']) {
            $draftQuery->where('inventory_submissions.academic_year', $filters['academic_year']);
            $submittedIds = InventorySubmission::where('academic_year', $filters['academic_year'])
                ->whereNotNull('submitted_at')
                ->select('user_id');
            $draftQuery->whereNotIn('inventory_submissions.user_id', $submittedIds);
        }
        if ($filters['year_level']) {
            $yl = $filters['year_level'];
            $draftQuery->where(function ($q) use ($yl) {
                $q->where('inventory_submissions.year_level', $yl)
                    ->orWhere(function ($legacy) use ($yl) {
                        $legacy->whereNull('inventory_submissions.year_level')
                            ->where('users.year_level', $yl);
                    });
            });
        }

        $draftMap = $draftQuery
            ->selectRaw("{$submissionGroupExpr} as group_label, COUNT(DISTINCT inventory_submissions.user_id) as cnt")
            ->groupBy('group_label')
            ->pluck('cnt', 'group_label')
            ->map(fn ($v) => (int) $v)
            ->all();

        $allLabels = array_unique(array_merge(
            array_keys($registeredMap),
            array_keys($submittedMap),
            array_keys($allSubmittedMap),
            array_keys($draftMap)
        ));
        sort($allLabels);

        $rows = [];
        foreach ($allLabels as $label) {
            $reg = $isCurrentYear ? ($registeredMap[$label] ?? 0) : null;
            $subInWindow = $submittedMap[$label] ?? 0;
            $allSub = $allSubmittedMap[$label] ?? $subInWindow;
            $submittedOutsideWindow = max(0, $allSub - $subInWindow);
            $draft = $draftMap[$label] ?? 0;
            // Not Started strictly counts students with no submission and no draft in the academic year
            $notStarted = $isCurrentYear ? max(0, $reg - $allSub - $draft) : null;
            $pct = ($isCurrentYear && $reg > 0) ? round(($subInWindow / $reg) * 100, 1) : null;

            $rows[] = [
                'label' => $label,
                'registered' => $reg,
                'submitted' => $subInWindow,
                'submitted_outside_window' => $submittedOutsideWindow,
                'in_progress' => $draft,
                'not_started' => $notStarted,
                'completion_percentage' => $pct,
            ];
        }

        return $rows;
    }

    private function applyStaffUserFilter($query, User $user, array $filters): void
    {
        if ($user->isCounselor()) {
            $allowedPrograms = $user->getAllowedProgramIds();
            if (empty($allowedPrograms)) {
                $query->whereRaw('1 = 0');

                return;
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

        if ($filters['program_id']) {
            $query->where('users.program_id', $filters['program_id']);
        } elseif ($filters['department_id']) {
            $query->where('programs.department_id', $filters['department_id']);
        }

        if ($filters['section']) {
            $query->where('users.section', $filters['section']);
        }
    }

    private function buildComparisonRows($dedupSubmissionIds, string $dimension): array
    {
        $groupExpr = match ($dimension) {
            'program' => "COALESCE(programs.name, NULLIF(TRIM(users.program), ''), 'Unassigned Program')",
            'year_level' => "COALESCE(NULLIF(TRIM(inventory_submissions.year_level), ''), NULLIF(TRIM(users.year_level), ''), 'Unassigned')",
            'section' => "COALESCE(NULLIF(TRIM(users.section), ''), CASE WHEN users.is_irregular = 1 THEN 'Irregular' ELSE 'Unassigned Section' END)",
        };

        // Submitted student counts per group
        $submittedCounts = DB::table('inventory_submissions')
            ->join('users', 'inventory_submissions.user_id', '=', 'users.id')
            ->leftJoin('programs', 'users.program_id', '=', 'programs.id')
            ->whereIn('inventory_submissions.id', $dedupSubmissionIds)
            ->selectRaw("{$groupExpr} as group_name, COUNT(DISTINCT inventory_submissions.user_id) as student_count")
            ->groupBy('group_name')
            ->pluck('student_count', 'group_name')
            ->map(fn ($v) => (int) $v)
            ->all();

        // DASS-21 subscale sums & counts per group (normalized in PHP)
        $scoreRows = DB::table('inventory_scores')
            ->join('inventory_submissions', 'inventory_scores.inventory_submission_id', '=', 'inventory_submissions.id')
            ->join('users', 'inventory_submissions.user_id', '=', 'users.id')
            ->leftJoin('programs', 'users.program_id', '=', 'programs.id')
            ->whereIn('inventory_submissions.id', $dedupSubmissionIds)
            ->whereIn('inventory_scores.category_name', ['dass21', 'DASS21', 'DASS-21'])
            ->whereNotNull('inventory_scores.subscale_name')
            ->selectRaw("{$groupExpr} as group_name, inventory_scores.subscale_name, SUM(inventory_scores.raw_score) as sum_score, COUNT(*) as cnt")
            ->groupBy('group_name', 'inventory_scores.subscale_name')
            ->get();

        // DASS-21 Severe+ distinct students per group
        $severePlusCounts = DB::table('inventory_scores')
            ->join('inventory_submissions', 'inventory_scores.inventory_submission_id', '=', 'inventory_submissions.id')
            ->join('users', 'inventory_submissions.user_id', '=', 'users.id')
            ->leftJoin('programs', 'users.program_id', '=', 'programs.id')
            ->whereIn('inventory_submissions.id', $dedupSubmissionIds)
            ->whereIn('inventory_scores.category_name', ['dass21', 'DASS21', 'DASS-21'])
            ->whereIn('inventory_scores.severity_label', ['Severe', 'Extremely Severe'])
            ->selectRaw("{$groupExpr} as group_name, COUNT(DISTINCT inventory_submissions.user_id) as cnt")
            ->groupBy('group_name')
            ->pluck('cnt', 'group_name')
            ->map(fn ($v) => (int) $v)
            ->all();

        $subscaleStats = [];
        foreach ($scoreRows as $row) {
            $sub = $this->normalizeSubscaleName($row->subscale_name);
            if (! isset($subscaleStats[$row->group_name][$sub])) {
                $subscaleStats[$row->group_name][$sub] = ['sum' => 0.0, 'cnt' => 0];
            }
            $subscaleStats[$row->group_name][$sub]['sum'] += (float) $row->sum_score;
            $subscaleStats[$row->group_name][$sub]['cnt'] += (int) $row->cnt;
        }

        $groups = array_keys($submittedCounts);
        sort($groups);

        $avg = static function (?array $stat): ?float {
            if (! $stat || $stat['cnt'] <= 0) {
                return null;
            }

            return round($stat['sum'] / $stat['cnt'], 2);
        };

        $rows = [];
        foreach ($groups as $group) {
            $rows[] = [
                'group' => $group,
                'submitted_students' => $submittedCounts[$group] ?? 0,
                'avg_depression' => $avg($subscaleStats[$group]['Depression'] ?? null),
                'avg_anxiety' => $avg($subscaleStats[$group]['Anxiety'] ?? null),
                'avg_stress' => $avg($subscaleStats[$group]['Stress'] ?? null),
                'severe_plus_students' => $severePlusCounts[$group] ?? 0,
            ];
        }

        return $rows;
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
}
