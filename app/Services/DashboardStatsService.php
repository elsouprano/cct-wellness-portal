<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\InventorySubmission;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardStatsService
{
    /**
     * Clear cached statistics atomically across all academic years and department combinations.
     */
    public static function clearCache(?string $academicYear = null): void
    {
        Cache::forever('dashboard_stats_version', (string) microtime(true));
    }

    /**
     * Determine whether the given academic year label matches the currently active academic year.
     */
    public function isCurrentAcademicYear(?string $academicYear): bool
    {
        if (! $academicYear) {
            return false;
        }

        $currentLabel = AcademicYear::where('is_current', true)->value('label');

        return $currentLabel !== null && $currentLabel === $academicYear;
    }

    /**
     * Get the total count of active registered students within the staff user's scope.
     * Uncached so newly registered student accounts reflect immediately.
     */
    public function getRegisteredStudentsCount(?User $user = null): int
    {
        $user = $user ?? auth()->user();
        if (! $user) {
            return 0;
        }

        return User::where('role', 'student')
            ->where('is_active', true)
            ->whereNull('deactivated_at')
            ->accessibleByStaff($user)
            ->count();
    }

    /**
     * Get the count of distinct students who submitted an assessment in the given academic year under staff scope.
     * For the current academic year, scopes to active students so the numerator matches the active registered denominator.
     * For historical academic years, counts all distinct students who submitted under staff scope (including graduated/deactivated).
     */
    public function getSubmittedStudentsCount(?string $academicYear, ?User $user = null, ?bool $isCurrentYear = null): int
    {
        if (! $academicYear) {
            return 0;
        }

        $user = $user ?? auth()->user();
        if (! $user) {
            return 0;
        }

        $isCurrentYear = $isCurrentYear ?? $this->isCurrentAcademicYear($academicYear);

        $query = InventorySubmission::where('academic_year', $academicYear)
            ->whereNotNull('submitted_at')
            ->accessibleByStaff($user);

        if ($isCurrentYear) {
            $query->whereHas('user', fn ($q) => $q->where('is_active', true)->whereNull('deactivated_at'));
        }

        return $query->distinct()->count('user_id');
    }

    /**
     * Get the count of distinct students with an in-progress draft (submitted_at IS NULL)
     * who have not yet submitted in the given academic year under staff scope.
     */
    public function getInProgressStudentsCount(?string $academicYear, ?User $user = null, ?bool $isCurrentYear = null): int
    {
        if (! $academicYear) {
            return 0;
        }

        $user = $user ?? auth()->user();
        if (! $user) {
            return 0;
        }

        $isCurrentYear = $isCurrentYear ?? $this->isCurrentAcademicYear($academicYear);

        $submittedUserIds = InventorySubmission::where('academic_year', $academicYear)
            ->whereNotNull('submitted_at')
            ->select('user_id');

        $query = InventorySubmission::where('academic_year', $academicYear)
            ->whereNull('submitted_at')
            ->whereNotIn('user_id', $submittedUserIds)
            ->accessibleByStaff($user);

        if ($isCurrentYear) {
            $query->whereHas('user', fn ($q) => $q->where('is_active', true)->whereNull('deactivated_at'));
        }

        return $query->distinct()->count('user_id');
    }

    /**
     * Build a canonical participation & completion summary for the given academic year and staff scope.
     * For historical (non-current) academic years, historical enrollment denominators cannot be reliably
     * reconstructed from existing records, so completionPercentage and notStartedCount are explicitly null.
     *
     * @return array{
     *     isCurrentAcademicYear: bool,
     *     registeredStudentsCount: int,
     *     denominatorStudentsCount: ?int,
     *     submittedCount: int,
     *     inProgressCount: int,
     *     notStartedCount: ?int,
     *     pendingCount: ?int,
     *     completionPercentage: ?float
     * }
     */
    public function getCompletionSummary(?string $academicYear, ?User $user = null): array
    {
        $user = $user ?? auth()->user();
        $isCurrentYear = $this->isCurrentAcademicYear($academicYear);
        $registeredStudentsCount = $this->getRegisteredStudentsCount($user);
        $submittedCount = $this->getSubmittedStudentsCount($academicYear, $user, $isCurrentYear);
        $inProgressCount = $this->getInProgressStudentsCount($academicYear, $user, $isCurrentYear);

        if (! $isCurrentYear) {
            return [
                'isCurrentAcademicYear' => false,
                'registeredStudentsCount' => $registeredStudentsCount,
                'denominatorStudentsCount' => null,
                'submittedCount' => $submittedCount,
                'inProgressCount' => $inProgressCount,
                'notStartedCount' => null,
                'pendingCount' => null,
                'completionPercentage' => null,
            ];
        }

        $pendingCount = max(0, $registeredStudentsCount - $submittedCount);
        $notStartedCount = max(0, $registeredStudentsCount - $submittedCount - $inProgressCount);
        $completionPercentage = $registeredStudentsCount > 0
            ? round(($submittedCount / $registeredStudentsCount) * 100, 1)
            : null;

        return [
            'isCurrentAcademicYear' => true,
            'registeredStudentsCount' => $registeredStudentsCount,
            'denominatorStudentsCount' => $registeredStudentsCount,
            'submittedCount' => $submittedCount,
            'inProgressCount' => $inProgressCount,
            'notStartedCount' => $notStartedCount,
            'pendingCount' => $pendingCount,
            'completionPercentage' => $completionPercentage,
        ];
    }

    /**
     * Get the core dashboard & inventory statistics for a given academic year and staff user scope.
     * Uses canonical distinct-student counts and unified quality-review flag definitions across all views.
     */
    public function getStats(?string $academicYear, ?User $user = null): array
    {
        $emptyStats = [
            'totalSubmissions' => 0,
            'totalFlagged' => 0,
            'totalUnreviewedFlags' => 0,
            'distributionCounts' => [],
        ];

        if (! $academicYear) {
            return $emptyStats;
        }

        $user = $user ?? auth()->user();
        if (! $user) {
            return $emptyStats;
        }

        if ($user->isCounselor()) {
            $allowedDepts = $user->getAllowedDepartmentIds();
            $allowedPrograms = $user->getAllowedProgramIds();
            if (empty($allowedDepts) || empty($allowedPrograms)) {
                return $emptyStats;
            }

            $allowedStrings = $user->getAllowedProgramStrings();
            sort($allowedDepts);
            $deptKey = count($allowedDepts) === 1 ? "dept_{$allowedDepts[0]}" : 'depts_' . implode('_', $allowedDepts);
        } else {
            $deptKey = 'all';
            $allowedPrograms = null;
            $allowedStrings = [];
        }

        $isCurrentYear = $this->isCurrentAcademicYear($academicYear);

        $version = Cache::get('dashboard_stats_version', 'v1');
        $cacheKey = "dashboard_stats_{$version}_{$academicYear}_{$deptKey}";

        $applyUserScope = function ($query) use ($allowedPrograms, $allowedStrings, $isCurrentYear) {
            if ($isCurrentYear) {
                $query->where('users.is_active', true)
                    ->whereNull('users.deactivated_at');
            }

            if ($allowedPrograms === null) {
                return;
            }

            $query->where(function ($q) use ($allowedPrograms, $allowedStrings) {
                $q->whereIn('users.program_id', $allowedPrograms);
                if (! empty($allowedStrings)) {
                    $q->orWhere(function ($fallback) use ($allowedStrings) {
                        $fallback->whereNull('users.program_id')
                            ->whereIn('users.program', $allowedStrings);
                    });
                }
            });
        };

        return Cache::remember($cacheKey, 300, function () use ($academicYear, $applyUserScope) {
            // Canonical latest submitted submission ID per student for the academic year
            $latestPerStudent = DB::table('inventory_submissions')
                ->join('users', 'inventory_submissions.user_id', '=', 'users.id')
                ->where('inventory_submissions.academic_year', $academicYear)
                ->whereNotNull('inventory_submissions.submitted_at');
            $applyUserScope($latestPerStudent);
            $latestSubmissionIds = $latestPerStudent
                ->selectRaw('MAX(inventory_submissions.id) as id')
                ->groupBy('inventory_submissions.user_id');

            $totalSubmissions = DB::table(DB::raw("({$latestSubmissionIds->toSql()}) as latest_subs"))
                ->mergeBindings($latestSubmissionIds)
                ->count();

            // Unified flagged definition: quality_classification = 'FOR REVIEW' OR has any inventory_flags
            $flaggedQuery = DB::table('inventory_submissions')
                ->join('users', 'inventory_submissions.user_id', '=', 'users.id')
                ->where('inventory_submissions.academic_year', $academicYear)
                ->whereNotNull('inventory_submissions.submitted_at')
                ->where(function ($q) {
                    $q->where('inventory_submissions.quality_classification', 'FOR REVIEW')
                        ->orWhereExists(function ($sub) {
                            $sub->select(DB::raw(1))
                                ->from('inventory_flags')
                                ->whereColumn('inventory_flags.inventory_submission_id', 'inventory_submissions.id');
                        });
                });
            $applyUserScope($flaggedQuery);
            $totalFlagged = $flaggedQuery->distinct()->count('inventory_submissions.user_id');

            // Unreviewed flag items belonging to submitted inventories in scope
            $unreviewedQuery = DB::table('inventory_flags')
                ->join('inventory_submissions', 'inventory_flags.inventory_submission_id', '=', 'inventory_submissions.id')
                ->join('users', 'inventory_submissions.user_id', '=', 'users.id')
                ->where('inventory_submissions.academic_year', $academicYear)
                ->whereNotNull('inventory_submissions.submitted_at')
                ->where('inventory_flags.is_reviewed', false);
            $applyUserScope($unreviewedQuery);
            $totalUnreviewedFlags = $unreviewedQuery->count();

            // DASS-21 distribution (deduplicated per student using their latest submitted submission)
            $dass21Distribution = DB::table('inventory_scores')
                ->join('inventory_submissions', 'inventory_scores.inventory_submission_id', '=', 'inventory_submissions.id')
                ->whereIn('inventory_submissions.id', $latestSubmissionIds)
                ->whereIn('inventory_scores.category_name', ['dass21', 'DASS21', 'DASS-21'])
                ->whereNotNull('inventory_scores.severity_label')
                ->selectRaw("
                    inventory_submissions.user_id as student_id,
                    MAX(CASE
                        WHEN severity_label = 'Extremely Severe' THEN 5
                        WHEN severity_label = 'Severe' THEN 4
                        WHEN severity_label = 'Moderate' THEN 3
                        WHEN severity_label = 'Mild' THEN 2
                        WHEN severity_label = 'Normal' THEN 1
                        ELSE 0
                    END) as max_severity
                ")
                ->groupBy('inventory_submissions.user_id');

            $distributionCounts = DB::table(DB::raw("({$dass21Distribution->toSql()}) as sub"))
                ->mergeBindings($dass21Distribution)
                ->selectRaw('max_severity, COUNT(*) as count')
                ->groupBy('max_severity')
                ->pluck('count', 'max_severity')
                ->toArray();

            return [
                'totalSubmissions' => $totalSubmissions,
                'totalFlagged' => $totalFlagged,
                'totalUnreviewedFlags' => $totalUnreviewedFlags,
                'distributionCounts' => $distributionCounts,
            ];
        });
    }
}
