<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\InventoryFlag;
use App\Models\InventorySubmission;
use App\Models\AcademicYear;
use App\Services\DashboardStatsService;
use App\Http\Controllers\Staff\AnalyticsController;
use Illuminate\Http\Request;

class FlaggedResponseController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $academicYearModel = AcademicYear::where('is_current', true)->first();
        $academicYear = $request->input('academic_year', $academicYearModel?->label);
        $academicYears = AcademicYear::orderByDesc('label')->pluck('label');

        $status = $request->input('status', 'unreviewed'); // 'all', 'unreviewed', 'reviewed'
        $flagType = $request->input('flag_type');
        $search = $request->input('search');

        $baseSubmissions = InventorySubmission::query()
            ->whereNotNull('submitted_at')
            ->when($academicYear, fn ($q) => $q->where('academic_year', $academicYear))
            ->accessibleByStaff($user)
            ->whereHas('flags');

        // Summary KPI counts aligned per submission (1 record per student submission)
        $totalFlagsCount = (clone $baseSubmissions)->count();
        $unreviewedCount = (clone $baseSubmissions)
            ->whereHas('flags', fn ($q) => $q->where('is_reviewed', false))
            ->count();
        $reviewedCount = max(0, $totalFlagsCount - $unreviewedCount);

        $query = (clone $baseSubmissions);

        if ($status === 'unreviewed') {
            $query->whereHas('flags', fn ($q) => $q->where('is_reviewed', false));
        } elseif ($status === 'reviewed') {
            $query->whereDoesntHave('flags', fn ($q) => $q->where('is_reviewed', false));
        }

        if ($flagType && $flagType !== 'all') {
            $query->whereHas('flags', fn ($q) => $q->where('flag_type', $flagType));
        }

        if ($search) {
            $escaped = addcslashes((string) $search, '%_\\');
            $query->whereHas('user', function ($q) use ($escaped) {
                $q->where('first_name', 'like', "%{$escaped}%")
                  ->orWhere('last_name', 'like', "%{$escaped}%")
                  ->orWhere('student_id', 'like', "%{$escaped}%")
                  ->orWhere('email', 'like', "%{$escaped}%");
            });
        }

        $flaggedSubmissions = $query
            ->with(['user.structuredProgram.department', 'qualityAssessment', 'flags.reviewer'])
            ->withCount([
                'flags',
                'flags as unreviewed_flags_count' => fn ($q) => $q->where('is_reviewed', false),
            ])
            ->orderByRaw('CASE WHEN EXISTS (SELECT 1 FROM inventory_flags WHERE inventory_flags.inventory_submission_id = inventory_submissions.id AND inventory_flags.is_reviewed = 0) THEN 0 ELSE 1 END ASC')
            ->latest('submitted_at')
            ->paginate(15)
            ->withQueryString();

        return view('staff.flags.index', compact(
            'flaggedSubmissions',
            'status',
            'flagType',
            'search',
            'academicYear',
            'academicYears',
            'totalFlagsCount',
            'unreviewedCount',
            'reviewedCount'
        ));
    }

    public function reviewSubmission(Request $request, InventorySubmission $submission)
    {
        $user = $request->user();

        if (! $user->canAccessSubmission($submission)) {
            abort(404);
        }

        $submission->load(['flags', 'user']);
        abort_if($submission->flags->isEmpty(), 404);

        $studentName = $submission->user
            ? trim("{$submission->user->first_name} {$submission->user->last_name}")
            : 'a student';

        $allReviewed = $submission->flags->every(fn ($f) => (bool) $f->is_reviewed);
        $shouldUnreview = $request->input('action') === 'unreview'
            || (! $request->has('action') && $allReviewed);

        $subjectFlag = $submission->flags->first();

        if ($shouldUnreview) {
            InventoryFlag::where('inventory_submission_id', $submission->id)->update([
                'is_reviewed' => false,
                'reviewed_by' => null,
                'reviewed_at' => null,
                'reviewer_notes' => null,
                'review_status' => null,
            ]);

            app(\App\Services\ActivityLogService::class)->log(
                action: 'flag.unreviewed',
                module: 'Flagged Responses',
                description: "Unmarked flagged submission as reviewed for {$studentName} (A.Y. {$submission->academic_year}).",
                subject: $subjectFlag,
                oldValues: ['is_reviewed' => true, 'flags_count' => $submission->flags->count()],
                newValues: ['is_reviewed' => false, 'flags_count' => $submission->flags->count()],
            );

            $msg = 'Flagged submission marked as unreviewed.';
        } else {
            $validated = $request->validate([
                'reviewer_notes' => 'nullable|string|max:2000',
                'notes' => 'nullable|string|max:2000',
            ]);
            $notes = $validated['reviewer_notes'] ?? ($validated['notes'] ?? null);

            $updateData = [
                'is_reviewed' => true,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ];
            if ($notes !== null && trim((string) $notes) !== '') {
                $updateData['reviewer_notes'] = trim((string) $notes);
            }

            InventoryFlag::where('inventory_submission_id', $submission->id)->update($updateData);

            app(\App\Services\ActivityLogService::class)->log(
                action: 'flag.reviewed',
                module: 'Flagged Responses',
                description: "Reviewed all flagged responses for {$studentName} (A.Y. {$submission->academic_year}).",
                subject: $subjectFlag,
                oldValues: ['is_reviewed' => false, 'flags_count' => $submission->flags->count()],
                newValues: ['is_reviewed' => true, 'flags_count' => $submission->flags->count()],
            );

            $msg = 'All flags for this submission marked as reviewed.';
        }

        DashboardStatsService::clearCache($submission->academic_year);
        AnalyticsController::clearCache();

        return back()->with('status', $msg);
    }

    public function toggleReview(Request $request, InventoryFlag $flag)
    {
        $user = $request->user();

        if (! $flag->submission || ! $user->canAccessSubmission($flag->submission)) {
            abort(404);
        }

        $flag->loadMissing('submission.user');
        $studentName = $flag->submission?->user
            ? trim("{$flag->submission->user->first_name} {$flag->submission->user->last_name}")
            : 'a student';

        if ($flag->is_reviewed) {
            $flag->update([
                'is_reviewed' => false,
                'reviewed_by' => null,
                'reviewed_at' => null,
                'reviewer_notes' => null,
                'review_status' => null,
            ]);
            app(\App\Services\ActivityLogService::class)->log(
                action: 'flag.unreviewed',
                module: 'Flagged Responses',
                description: "Unmarked flagged response as reviewed for {$studentName}.",
                subject: $flag,
                oldValues: ['is_reviewed' => true],
                newValues: ['is_reviewed' => false, 'flag_type' => $flag->flag_type],
            );
            $msg = 'Flag marked as unreviewed.';
        } else {
            $validated = $request->validate([
                'reviewer_notes' => 'nullable|string|max:2000',
                'notes' => 'nullable|string|max:2000',
            ]);
            $notes = $validated['reviewer_notes'] ?? ($validated['notes'] ?? null);
            $flag->update([
                'is_reviewed' => true,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'reviewer_notes' => $notes,
            ]);
            app(\App\Services\ActivityLogService::class)->log(
                action: 'flag.reviewed',
                module: 'Flagged Responses',
                description: "Reviewed flagged response for {$studentName}.",
                subject: $flag,
                oldValues: ['is_reviewed' => false],
                newValues: ['is_reviewed' => true, 'flag_type' => $flag->flag_type],
            );
            $msg = 'Flag marked as reviewed.';
        }

        DashboardStatsService::clearCache($flag->submission?->academic_year);
        AnalyticsController::clearCache();

        return back()->with('status', $msg);
    }
}
