@section('title')Verification - {{ \Illuminate\Support\Str::limit(trim(($submission->user?->first_name ?? 'Unknown') . ' ' . ($submission->user?->last_name ?? '')), 25) }}@endsection
@php
    $assessment = $submission->qualityAssessment;
    $classification = $submission->quality_classification ?? ($assessment?->classification ?? ($submission->flags->isNotEmpty() ? 'FOR REVIEW' : 'ACCEPTABLE'));
    $isForReview = $classification === 'FOR REVIEW';
    $speedMetrics = $assessment?->metrics['speed'] ?? [];
    $straightLineCategories = collect($assessment?->metrics['straight_line']['categories'] ?? [])
        ->filter(fn ($m) => isset($m['percentage'], $m['threshold']) && $m['percentage'] >= $m['threshold'])
        ->all();
    $contradictionPairs = $assessment?->metrics['contradiction']['flagged_pairs'] ?? [];
    $flaggedCategoriesSet = $submission->flags->pluck('category')->filter()->unique()->flip();

    $flagsCount = $submission->flags->count();
    $unreviewedFlagsCount = $submission->flags->where('is_reviewed', false)->count();
    $allFlagsReviewed = $flagsCount > 0 && $unreviewedFlagsCount === 0;
    $existingReviewerNotes = $submission->flags->pluck('reviewer_notes')->filter()->first();
    $latestReviewedFlag = $submission->flags->where('is_reviewed', true)->sortByDesc('reviewed_at')->first();

    $requestedTab = request('tab', 'overview');
    $validTabs = $studentInfoSheet ? ['overview', 'responses', 'sis'] : ['overview', 'responses'];
    $initialMainTab = in_array($requestedTab, $validTabs, true) ? $requestedTab : 'overview';

    $firstCategory = $responsesByCategory->keys()->first();
    $requestedSection = request('section');
    $initialSection = ($requestedSection && $responsesByCategory->has($requestedSection)) ? $requestedSection : $firstCategory;

    $avgSec = $speedMetrics['avg_seconds_per_item'] ?? ($speedMetrics['average_seconds_per_item'] ?? null);
    $totalSec = $speedMetrics['total_duration_seconds'] ?? null;
    $formattedDuration = 'N/A';
    if ($totalSec !== null) {
        $mins = intdiv((int) round($totalSec), 60);
        $secs = (int) round($totalSec) % 60;
        $formattedDuration = $mins > 0 ? "{$mins}m {$secs}s" : "{$secs}s";
    }

    $guidance = $counselingGuidance ?? \App\Support\CounselingGuidanceHelper::summarize($submission);
    $outcome = $guidance['assessment_outcome'] ?? \App\Support\CounselingGuidanceHelper::resolveAssessmentOutcome($submission);
    $verification = $outcome['verification'];

    $outcomeClasses = match ($outcome['tone']) {
        'danger' => [
            'container' => 'bg-destructive-subtle/75 border-destructive/40 border-l-4 border-l-destructive',
            'icon_bg' => 'bg-destructive/15 text-destructive border-destructive/30',
            'eyebrow' => 'text-destructive/85',
            'title' => 'text-destructive',
        ],
        'warning' => [
            'container' => 'bg-warning-subtle/75 border-warning-border border-l-4 border-l-warning',
            'icon_bg' => 'bg-warning/20 text-warning-foreground border-warning-border',
            'eyebrow' => 'text-warning-foreground/85',
            'title' => 'text-warning-foreground',
        ],
        'success' => [
            'container' => 'bg-success-subtle/75 border-success-border border-l-4 border-l-success',
            'icon_bg' => 'bg-success/15 text-success-foreground border-success-border',
            'eyebrow' => 'text-success-foreground/85',
            'title' => 'text-success-foreground',
        ],
        default => [
            'container' => 'bg-surface-subtle border-border border-l-4 border-l-muted-foreground',
            'icon_bg' => 'bg-muted text-foreground border-border',
            'eyebrow' => 'text-muted-foreground',
            'title' => 'text-foreground',
        ],
    };

    $verificationBadgeVariant = match ($verification['tone']) {
        'warning' => 'warning',
        'success' => 'success',
        default => 'neutral',
    };
@endphp

<x-staff-layout :full-width="true" :compact-chrome="true">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3 min-w-0">
                <a href="{{ route('staff.inventory.index') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-token-md bg-surface-subtle hover:bg-muted border border-border text-xs sm:text-sm font-semibold text-foreground transition-colors shrink-0">
                    <x-icon name="arrow-left" class="w-4 h-4" />
                    <span>Back to Submissions</span>
                </a>
                <h1 class="font-heading font-bold text-lg sm:text-xl lg:text-2xl text-foreground leading-tight truncate">
                    Inventory Verification View
                </h1>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @if($submission->user)
                    <a href="{{ route('staff.students.show', $submission->user) }}" class="btn-secondary text-xs sm:text-sm min-h-[40px] py-2 px-4 inline-flex items-center gap-2">
                        <x-icon name="user" class="w-4 h-4" />
                        <span>Student Profile</span>
                    </a>
                @endif
                <a href="{{ route('staff.inventory.export', $submission) }}"
                   data-confirm-password
                   data-confirm-action="inventory.export_pdf"
                   data-confirm-title="Export Student Inventory PDF"
                   data-confirm-message="Enter your current password to download this student's confidential inventory report."
                   class="btn-primary text-xs sm:text-sm min-h-[40px] py-2 px-4 inline-flex items-center gap-2" target="_blank">
                    <x-icon name="arrow-down-tray" class="w-4 h-4" />
                    <span>Download PDF</span>
                </a>
            </div>
        </div>
    </x-slot>

    <div class="space-y-4" x-data="{
            activeMainTab: @js($initialMainTab),
            workspaceTabs: @js($validTabs),
            selectMainTab(tab) {
                if (!tab) return;
                this.activeMainTab = tab;
            },
            handleWorkspaceTabKeydown(e, idx) {
                let targetIdx = null;
                if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
                    targetIdx = (idx + 1) % this.workspaceTabs.length;
                } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
                    targetIdx = (idx - 1 + this.workspaceTabs.length) % this.workspaceTabs.length;
                } else if (e.key === 'Home') {
                    targetIdx = 0;
                } else if (e.key === 'End') {
                    targetIdx = this.workspaceTabs.length - 1;
                }
                if (targetIdx !== null) {
                    e.preventDefault();
                    const nextTab = this.workspaceTabs[targetIdx];
                    if (nextTab) {
                        this.selectMainTab(nextTab);
                        this.$nextTick(() => {
                            const btn = document.getElementById('tab-' + nextTab);
                            if (btn) btn.focus();
                        });
                    }
                }
            }
         }">

        @if(session('status'))
            <div class="p-3.5 rounded-token-lg bg-success-subtle border border-success-border text-success-foreground text-sm font-medium flex items-center gap-2.5 shadow-2xs">
                <x-icon name="check-circle" class="w-4 h-4 text-success shrink-0" />
                <span>{{ session('status') }}</span>
            </div>
        @endif

        <!-- Unified Student Identity & Accessible Workspace Tabs Card -->
        <div class="bg-surface rounded-token-lg border border-border shadow-2xs overflow-hidden">
            <div class="px-4 sm:px-5 py-3 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="flex items-center gap-3.5 min-w-0">
                    <div class="w-11 h-11 rounded-full overflow-hidden shrink-0 ring-2 ring-border/70 border border-border bg-surface-subtle flex items-center justify-center">
                        @if($submission->user)
                            <img src="{{ $submission->user->avatar_url }}" alt="Avatar" width="44" height="44" loading="lazy" decoding="async" class="w-full h-full object-cover" />
                        @else
                            <span class="text-sm font-bold text-muted-foreground">?</span>
                        @endif
                    </div>
                    <div class="min-w-0">
                        <h2 class="font-heading font-bold text-base sm:text-lg text-foreground truncate leading-snug">
                            {{ $submission->user ? trim("{$submission->user->last_name}, {$submission->user->first_name} {$submission->user->middle_initial}") : 'Unknown Student' }}
                        </h2>
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-foreground/80 mt-1 tabular-nums">
                            <span class="font-mono font-semibold text-foreground bg-surface-subtle border border-border px-2 py-0.5 rounded-token-sm">
                                ID: {{ $submission->user?->student_id ?? 'N/A' }}
                            </span>
                            <span class="text-border" aria-hidden="true">&middot;</span>
                            <span class="font-medium">{{ $submission->user?->structuredProgram?->code ?? $submission->user?->program ?? 'N/A' }}{{ $submission->user?->section ? ' ' . $submission->user->section : '' }}</span>
                            <span class="text-border" aria-hidden="true">&middot;</span>
                            @php
                                $submissionFormYearLevel = $submission->year_level ?: $submission->user?->year_level;
                                $actualStudentYearLevel = $submission->user?->year_level;
                            @endphp
                            <span>{{ $submissionFormYearLevel ? (str_contains(strtolower($submissionFormYearLevel), 'year') ? $submissionFormYearLevel : $submissionFormYearLevel . ' Year') : 'N/A' }} Form</span>
                            @if($submission->user?->is_irregular && $actualStudentYearLevel && $submissionFormYearLevel && $actualStudentYearLevel !== $submissionFormYearLevel)
                                <span class="text-muted-foreground">(Actual: {{ $actualStudentYearLevel }} Year, Irregular)</span>
                            @endif
                            <span class="text-border" aria-hidden="true">&middot;</span>
                            <span>A.Y. {{ $submission->academic_year }}</span>
                            <span class="text-border" aria-hidden="true">&middot;</span>
                            <span class="text-muted-foreground">Submitted {{ $submission->submitted_at ? $submission->submitted_at->format('M d, Y h:i A') : 'Incomplete' }}</span>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <x-badge :variant="$isForReview ? 'warning' : 'success'" :icon="$isForReview ? 'exclamation-triangle' : 'check-circle'">
                        {{ $isForReview ? 'Needs Quality Review' : 'No Quality Flags Detected' }}
                    </x-badge>
                    @if($unreviewedFlagsCount > 0)
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-token-md bg-warning-subtle/70 text-warning-foreground border border-warning-border text-xs font-bold tabular-nums">
                            {{ $unreviewedFlagsCount }} unreviewed
                        </span>
                    @endif
                    <x-badge :variant="$guidance['badge_variant']">{{ $guidance['badge_label'] }}</x-badge>
                </div>
            </div>

            <!-- Single-Row Scrollable Workspace Tabs Attached Inside Header Card -->
            <div class="px-4 sm:px-5 bg-surface-subtle/50 border-t border-border overflow-x-auto overflow-y-hidden">
                <div role="tablist" aria-label="Verification workspace sections" class="flex items-center gap-6 min-w-max">
                    <button type="button"
                            role="tab"
                            id="tab-overview"
                            aria-selected="{{ $initialMainTab === 'overview' ? 'true' : 'false' }}"
                            tabindex="{{ $initialMainTab === 'overview' ? '0' : '-1' }}"
                            :aria-selected="(activeMainTab === 'overview').toString()"
                            :tabindex="activeMainTab === 'overview' ? 0 : -1"
                            @click="selectMainTab('overview')"
                            @keydown="handleWorkspaceTabKeydown($event, 0)"
                            :class="activeMainTab === 'overview' ? 'text-primary after:border-primary' : 'text-muted-foreground after:border-transparent hover:text-foreground hover:after:border-border'"
                            class="relative min-h-[42px] py-2 px-1 text-sm font-bold whitespace-nowrap shrink-0 transition-colors cursor-pointer inline-flex items-center gap-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary after:content-[''] after:absolute after:inset-x-0 after:bottom-0 after:border-b-[3px]">
                        <span>Overview &amp; Guidance</span>
                        @if($unreviewedFlagsCount > 0)
                            <span class="px-1.5 py-0.5 rounded-full bg-warning-subtle text-warning-foreground border border-warning-border text-[11px] font-bold tabular-nums">
                                {{ $unreviewedFlagsCount }}
                            </span>
                        @endif
                    </button>
                    <button type="button"
                            role="tab"
                            id="tab-responses"
                            aria-selected="{{ $initialMainTab === 'responses' ? 'true' : 'false' }}"
                            tabindex="{{ $initialMainTab === 'responses' ? '0' : '-1' }}"
                            :aria-selected="(activeMainTab === 'responses').toString()"
                            :tabindex="activeMainTab === 'responses' ? 0 : -1"
                            @click="selectMainTab('responses')"
                            @keydown="handleWorkspaceTabKeydown($event, 1)"
                            :class="activeMainTab === 'responses' ? 'text-primary after:border-primary' : 'text-muted-foreground after:border-transparent hover:text-foreground hover:after:border-border'"
                            class="relative min-h-[42px] py-2 px-1 text-sm font-bold whitespace-nowrap shrink-0 transition-colors cursor-pointer inline-flex items-center gap-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary after:content-[''] after:absolute after:inset-x-0 after:bottom-0 after:border-b-[3px]">
                        <span>Original Student Responses</span>
                        <span class="px-1.5 py-0.5 rounded-full bg-muted text-foreground/80 text-[11px] font-bold tabular-nums">
                            {{ $submission->responses->count() }}
                        </span>
                    </button>
                    @if($studentInfoSheet)
                        <button type="button"
                                role="tab"
                                id="tab-sis"
                                aria-selected="{{ $initialMainTab === 'sis' ? 'true' : 'false' }}"
                                tabindex="{{ $initialMainTab === 'sis' ? '0' : '-1' }}"
                                :aria-selected="(activeMainTab === 'sis').toString()"
                                :tabindex="activeMainTab === 'sis' ? 0 : -1"
                                @click="selectMainTab('sis')"
                                @keydown="handleWorkspaceTabKeydown($event, 2)"
                                :class="activeMainTab === 'sis' ? 'text-primary after:border-primary' : 'text-muted-foreground after:border-transparent hover:text-foreground hover:after:border-border'"
                                class="relative min-h-[42px] py-2 px-1 text-sm font-bold whitespace-nowrap shrink-0 transition-colors cursor-pointer inline-flex items-center gap-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary after:content-[''] after:absolute after:inset-x-0 after:bottom-0 after:border-b-[3px]">
                            <span>Student Information Sheet</span>
                        </button>
                    @endif
                </div>
            </div>
        </div>

        <!-- Prominent Overall Assessment Outcome Banner & Separate Response Verification Status -->
        <section aria-label="Overall Assessment Outcome"
                 data-testid="assessment-outcome-banner"
                 data-outcome-state="{{ $outcome['state'] }}"
                 class="rounded-token-lg border shadow-2xs overflow-hidden {{ $outcomeClasses['container'] }}">
            <div class="p-4 sm:p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <!-- Primary Assessment Outcome -->
                <div class="flex items-start gap-3.5 min-w-0 flex-1">
                    <div class="w-10 h-10 rounded-full border shrink-0 inline-flex items-center justify-center mt-0.5 {{ $outcomeClasses['icon_bg'] }}" aria-hidden="true">
                        <x-icon :name="$outcome['icon']" class="w-5 h-5" />
                    </div>
                    <div class="min-w-0 flex-1 space-y-1">
                        <p class="text-[11px] font-bold uppercase tracking-wider {{ $outcomeClasses['eyebrow'] }}">
                            Overall Assessment Outcome
                        </p>
                        <h2 class="font-heading font-bold text-lg sm:text-xl leading-snug {{ $outcomeClasses['title'] }}">
                            {{ $outcome['label'] }}
                        </h2>
                        <p class="text-xs sm:text-sm text-foreground/90 leading-relaxed">
                            {{ $outcome['explanation'] }}
                        </p>
                        @if($outcome['state'] === 'review_required' && !empty($outcome['review_items']))
                            <div class="flex flex-wrap items-center gap-1.5 pt-1" data-testid="assessment-review-items">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-warning-foreground/85 mr-1">Requires Review:</span>
                                @foreach($outcome['review_items'] as $reviewItem)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-token-sm bg-surface/90 border border-warning-border text-xs font-semibold text-foreground">
                                        {{ $reviewItem }}
                                    </span>
                                @endforeach
                            </div>
                        @endif
                        <p class="text-[11px] text-foreground/70 pt-0.5">
                            {{ $outcome['advisory_note'] }}
                        </p>
                    </div>
                </div>

                <!-- Separate Response-Quality Verification Indicator -->
                <div data-testid="response-verification-status"
                     data-verification-state="{{ $verification['state'] }}"
                     class="lg:w-80 shrink-0 rounded-token-md bg-surface/95 border border-border p-3.5 space-y-1.5 shadow-2xs">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
                            Response Verification
                        </span>
                        <x-badge :variant="$verificationBadgeVariant" :icon="$verification['is_pending'] ? 'exclamation-triangle' : ($verification['tone'] === 'success' ? 'check-circle' : 'information-circle')">
                            {{ $verification['label'] }}
                        </x-badge>
                    </div>
                    <p class="text-xs text-muted-foreground leading-relaxed">
                        {{ $verification['summary'] }}
                    </p>
                    @if($verification['is_pending'])
                        <div class="pt-1">
                            <button type="button"
                                    @click="selectMainTab('overview'); $nextTick(() => document.getElementById('response-quality-section')?.scrollIntoView({ behavior: 'smooth', block: 'center' }))"
                                    class="text-xs font-semibold text-primary hover:underline inline-flex items-center gap-1 cursor-pointer">
                                <span>Review quality indicators</span>
                                <x-icon name="arrow-right" class="w-3.5 h-3.5" />
                            </button>
                        </div>
                    @endif
                </div>
            </div>
        </section>

        <!-- PANEL 1: OVERVIEW & COUNSELING GUIDANCE -->
        <div role="tabpanel"
             aria-labelledby="tab-overview"
             @if($initialMainTab !== 'overview') hidden="until-found" @endif
             :hidden="activeMainTab !== 'overview' ? 'until-found' : false"
             @beforematch="selectMainTab('overview')">
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">

                <!-- PRIMARY SCORES COLUMN (xl:col-span-7): INSTRUMENT SCORES & INTERPRETATIONS -->
                <div class="xl:col-span-7">
                    @include('staff.partials._assessment_scores_summary', [
                        'scores' => $sortedScores,
                        'inventoryConfig' => $inventoryConfig,
                        'title' => 'Assessment Scores & Interpretations',
                    ])
                </div>

                <!-- SECONDARY COLUMN (xl:col-span-5): COUNSELING GUIDANCE + RESPONSE QUALITY VERIFICATION -->
                <div class="xl:col-span-5 space-y-5">
                    <!-- Card 1: Actionable Counseling Interpretation -->
                    <div class="bg-surface rounded-token-lg border border-border p-5 sm:p-6 shadow-2xs space-y-4">
                        <div class="pb-3 border-b border-border">
                            <h3 class="font-heading font-bold text-base sm:text-lg text-foreground">Counseling Interpretation &amp; Recommended Next Steps</h3>
                        </div>

                        <div class="space-y-1.5">
                            <p class="text-sm sm:text-base font-semibold text-foreground">{{ $guidance['headline'] }}</p>
                            <p class="text-xs sm:text-sm text-muted-foreground leading-relaxed">{{ $guidance['summary'] }}</p>
                        </div>

                        <ul class="space-y-2.5 text-xs sm:text-sm text-foreground">
                            @foreach($guidance['actions'] as $actionItem)
                                <li class="flex items-start gap-2.5 leading-snug">
                                    <x-icon name="check-circle" class="w-4 h-4 text-primary shrink-0 mt-0.5" />
                                    <span>{{ $actionItem }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <!-- Card 2: Response Quality Assessment -->
                    <div id="response-quality-section" class="bg-surface rounded-token-lg border border-border p-5 sm:p-6 shadow-2xs space-y-4 scroll-mt-4">
                        <div class="pb-3 border-b border-border">
                            <h3 class="font-heading font-bold text-base sm:text-lg text-foreground">Response Quality Assessment</h3>
                            <p class="text-xs text-muted-foreground mt-0.5">Checks response pacing, variety, and consistency (not a psychological diagnosis).</p>
                        </div>

                        <!-- Clean Horizontal 3-Metric Divider Strip -->
                        <div class="grid grid-cols-3 divide-x divide-border py-2 border-y border-border/70 text-center">
                            <div class="px-2">
                                <div class="text-xs font-medium text-muted-foreground uppercase tracking-wide">Pacing</div>
                                <div class="text-sm sm:text-base font-bold text-foreground mt-0.5 tabular-nums">
                                    {{ $avgSec !== null ? $avgSec . 's/item' : 'Normal' }}
                                </div>
                            </div>
                            <div class="px-2">
                                <div class="text-xs font-medium text-muted-foreground uppercase tracking-wide">Variation</div>
                                <div class="text-sm sm:text-base font-bold {{ !empty($straightLineCategories) ? 'text-warning-foreground' : 'text-foreground' }} mt-0.5">
                                    {{ !empty($straightLineCategories) ? count($straightLineCategories) . ' flagged' : 'Satisfactory' }}
                                </div>
                            </div>
                            <div class="px-2">
                                <div class="text-xs font-medium text-muted-foreground uppercase tracking-wide">Consistency</div>
                                <div class="text-sm sm:text-base font-bold {{ !empty($contradictionPairs) ? 'text-warning-foreground' : 'text-foreground' }} mt-0.5">
                                    {{ !empty($contradictionPairs) ? count($contradictionPairs) . ' ' . \Illuminate\Support\Str::plural('pair', count($contradictionPairs)) : 'Consistent' }}
                                </div>
                            </div>
                        </div>

                        @if($isForReview)
                            <!-- Unified Submission-Level Counselor Verification Action -->
                            @if($flagsCount > 0)
                                <div class="rounded-token-md border {{ $allFlagsReviewed ? 'bg-success-subtle/50 border-success-border' : 'bg-warning-subtle/45 border-warning-border' }} p-3.5 space-y-2.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs sm:text-sm font-bold {{ $allFlagsReviewed ? 'text-success-foreground' : 'text-warning-foreground' }}">
                                            @if($allFlagsReviewed)
                                                Verified by {{ $latestReviewedFlag?->reviewer?->first_name ?? 'Staff' }} on {{ $latestReviewedFlag?->reviewed_at?->format('M d, Y') }}
                                            @else
                                                {{ $unreviewedFlagsCount }} {{ \Illuminate\Support\Str::plural('indicator', $unreviewedFlagsCount) }} awaiting verification
                                            @endif
                                        </span>
                                    </div>

                                    @if($allFlagsReviewed && $existingReviewerNotes)
                                        <p class="text-xs sm:text-sm text-foreground/85 bg-surface rounded-token-sm p-2.5 border border-border">
                                            <span class="font-semibold">Note:</span> {{ $existingReviewerNotes }}
                                        </p>
                                    @endif

                                    <form method="POST" action="{{ route('staff.flags.review-submission', $submission) }}"
                                          class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2"
                                          data-confirm="save"
                                          data-confirm-title="{{ $allFlagsReviewed ? 'Unmark Flagged Submission' : 'Mark Submission Reviewed' }}"
                                          data-confirm-message="{{ $allFlagsReviewed ? 'Reset all flags on this submission back to unreviewed?' : 'Mark all quality indicators for this submission as reviewed?' }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="action" value="{{ $allFlagsReviewed ? 'unreview' : 'review' }}">
                                        @if(!$allFlagsReviewed)
                                            <input type="text" name="reviewer_notes" value="{{ $existingReviewerNotes }}" placeholder="Optional verification note..." class="input-field flex-1 text-xs sm:text-sm py-2 px-3 min-h-[40px]">
                                            <button type="submit" class="btn-primary text-xs sm:text-sm min-h-[40px] py-2 px-4 shrink-0 justify-center">
                                                Mark Reviewed
                                            </button>
                                        @else
                                            <button type="submit" class="btn-secondary text-xs sm:text-sm min-h-[40px] py-2 px-4 shrink-0 justify-center">
                                                Unmark Review
                                            </button>
                                        @endif
                                    </form>
                                </div>
                            @endif

                            <!-- Clean Hairline Accordion Flag Evidence (Closed by Default) -->
                            <div class="divide-y divide-border border-t border-border">
                                @if($assessment && $assessment->hasSpeedFlag())
                                    <div class="py-3 space-y-1">
                                        <div class="flex items-center justify-between gap-2 text-xs sm:text-sm font-semibold text-foreground">
                                            <span class="inline-flex items-center gap-2">
                                                <x-icon name="bolt" class="w-4 h-4 text-warning-foreground shrink-0" />
                                                <span>Fast Completion</span>
                                            </span>
                                            <span class="text-warning-foreground font-bold tabular-nums">{{ $avgSec !== null ? $avgSec . 's / item' : 'N/A' }} ({{ $speedMetrics['total_duration_formatted'] ?? $formattedDuration }})</span>
                                        </div>
                                        <p class="text-xs text-muted-foreground pl-6 leading-relaxed">
                                            Completed faster than typical reading time across items.
                                        </p>
                                    </div>
                                @endif

                                @if(!empty($straightLineCategories))
                                    <details class="group">
                                        <summary class="list-none py-3 text-xs sm:text-sm font-semibold text-foreground cursor-pointer flex items-center gap-2 hover:text-primary transition-colors">
                                            <x-icon name="chevron-right" class="w-4 h-4 text-muted-foreground transition-transform duration-150 group-open:rotate-90 shrink-0" />
                                            <span>Repetitive Answers ({{ count($straightLineCategories) }} {{ \Illuminate\Support\Str::plural('section', count($straightLineCategories)) }})</span>
                                        </summary>
                                        <div class="pb-3 pl-6 divide-y divide-border/60">
                                            @foreach($straightLineCategories as $catName => $catMetric)
                                                <div class="py-2 flex flex-wrap items-center justify-between gap-2 text-xs sm:text-sm">
                                                    <div class="min-w-0">
                                                        <div class="font-semibold text-foreground">{{ \App\Support\InstrumentLabel::for($catName) }}</div>
                                                        <div class="text-muted-foreground mt-0.5">
                                                            "{{ $catMetric['repeated_value'] ?? 'N/A' }}" on {{ $catMetric['max_frequency'] ?? 0 }}/{{ $catMetric['total_items'] ?? 0 }} items ({{ number_format($catMetric['percentage'] ?? 0, 1) }}%)
                                                        </div>
                                                    </div>
                                                    <button type="button"
                                                            @click="activeMainTab = 'responses'; $dispatch('select-response-section', @js($catName)); $nextTick(() => document.getElementById('student-responses')?.scrollIntoView({ behavior: 'smooth' }))"
                                                            class="text-xs sm:text-sm font-semibold text-primary hover:underline shrink-0 cursor-pointer inline-flex items-center gap-1">
                                                        <span>View answers</span>
                                                        <x-icon name="arrow-right" class="w-3.5 h-3.5" />
                                                    </button>
                                                </div>
                                            @endforeach
                                        </div>
                                    </details>
                                @endif

                                @if(!empty($contradictionPairs))
                                    <details class="group">
                                        <summary class="list-none py-3 text-xs sm:text-sm font-semibold text-foreground cursor-pointer flex items-center gap-2 hover:text-primary transition-colors">
                                            <x-icon name="chevron-right" class="w-4 h-4 text-muted-foreground transition-transform duration-150 group-open:rotate-90 shrink-0" />
                                            <span>Possible Inconsistent Answers ({{ count($contradictionPairs) }} {{ \Illuminate\Support\Str::plural('pair', count($contradictionPairs)) }})</span>
                                        </summary>
                                        <div class="pb-3 pl-6 space-y-2.5">
                                            @foreach($contradictionPairs as $pair)
                                                <div class="py-2.5 border-b border-border/60 last:border-b-0 text-xs sm:text-sm space-y-2">
                                                    <div class="flex items-center justify-between gap-2">
                                                        <span class="font-semibold text-foreground">{{ \App\Support\InstrumentLabel::for($pair['category'] ?? null) }} &bull; Q{{ $pair['item_a']['item_number'] ?? 'A' }} &amp; Q{{ $pair['item_b']['item_number'] ?? 'B' }}</span>
                                                        @if(!empty($pair['category']))
                                                            <button type="button"
                                                                    @click="activeMainTab = 'responses'; $dispatch('select-response-section', @js($pair['category'])); $nextTick(() => document.getElementById('student-responses')?.scrollIntoView({ behavior: 'smooth' }))"
                                                                    class="text-primary hover:underline font-semibold shrink-0 cursor-pointer inline-flex items-center gap-1">
                                                                <span>Inspect</span>
                                                                <x-icon name="arrow-right" class="w-3.5 h-3.5" />
                                                            </button>
                                                        @endif
                                                    </div>
                                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-xs">
                                                        <div class="p-2.5 bg-surface-subtle/50 rounded-token-sm border border-border/70">
                                                            <div class="flex justify-between font-bold text-foreground mb-0.5">
                                                                <span>Q{{ $pair['item_a']['item_number'] }}</span>
                                                                <span class="text-primary">{{ $pair['item_a']['response'] }}</span>
                                                            </div>
                                                            <p class="text-muted-foreground leading-snug">"{{ $pair['item_a']['prompt'] }}"</p>
                                                        </div>
                                                        <div class="p-2.5 bg-surface-subtle/50 rounded-token-sm border border-border/70">
                                                            <div class="flex justify-between font-bold text-foreground mb-0.5">
                                                                <span>Q{{ $pair['item_b']['item_number'] }}</span>
                                                                <span class="text-primary">{{ $pair['item_b']['response'] }}</span>
                                                            </div>
                                                            <p class="text-muted-foreground leading-snug">"{{ $pair['item_b']['prompt'] }}"</p>
                                                        </div>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </details>
                                @endif
                            </div>
                        @else
                            <div class="p-3.5 bg-success-subtle rounded-token-md border border-success-border flex items-start gap-3 text-success-foreground">
                                <x-icon name="check-circle" class="w-5 h-5 shrink-0 mt-0.5" />
                                <div class="text-xs sm:text-sm leading-relaxed">
                                    <div class="font-bold">No Response Quality Concerns Detected</div>
                                    <p class="mt-0.5">All submitted sections passed automated pacing, diversity, and consistency checks.</p>
                                </div>
                            </div>
                        @endif

                        <!-- Optional System Admin Maintenance Disclosure -->
                        @if(auth()->user()->isAdmin())
                            <details class="pt-3 border-t border-border text-xs sm:text-sm text-muted-foreground">
                                <summary class="cursor-pointer font-medium hover:text-foreground select-none inline-flex items-center gap-1.5">
                                    <x-icon name="information-circle" class="w-4 h-4 shrink-0" />
                                    <span>Updated Flag Settings thresholds?</span>
                                </summary>
                                <div class="mt-2.5 p-3 rounded-token-md bg-surface-subtle/60 border border-border flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <p class="leading-relaxed">
                                        Recalculates automated quality flags for this submission using your latest Flag Settings thresholds without altering the student's answers.
                                    </p>
                                    <form method="POST" action="{{ route('staff.inventory.reassess', $submission) }}" class="shrink-0"
                                          data-confirm="save"
                                          data-confirm-title="Re-run Quality Check"
                                          data-confirm-message="Recalculate response quality flags using your current Flag Settings thresholds?">
                                        @csrf
                                        <button type="submit" class="btn-secondary text-xs min-h-[38px] px-3 py-1.5 whitespace-nowrap">
                                            Re-run quality check
                                        </button>
                                    </form>
                                </div>
                            </details>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <!-- PANEL 2: ORIGINAL STUDENT RESPONSES (Zero-Scroll Paged Split-Pane Viewer) -->
        <div role="tabpanel"
             aria-labelledby="tab-responses"
             id="student-responses"
             @if($initialMainTab !== 'responses') hidden="until-found" @endif
             :hidden="activeMainTab !== 'responses' ? 'until-found' : false"
             @beforematch="selectMainTab('responses')">
            <div class="scroll-mt-4">
                @include('staff.partials._questionnaire_responses_viewer', [
                    'submission' => $submission,
                    'responsesByCategory' => $responsesByCategory,
                    'inventoryConfig' => $inventoryConfig,
                    'flaggedCategoriesSet' => $flaggedCategoriesSet,
                    'initialSection' => $initialSection,
                    'headingTitle' => 'Original Student Responses',
                    'headingSubtitle' => 'Direct, unmodified answers submitted by the student for manual verification and counseling inspection.',
                    'viewerId' => 'verification-responses',
                    'compactHeader' => true,
                ])
            </div>
        </div>

        <!-- PANEL 3: STUDENT INFORMATION SHEET -->
        @if($studentInfoSheet)
            @php
                $sisData = is_array($studentInfoSheet->data) ? $studentInfoSheet->data : [];
                $sisSections = [
                    'Personal & Academic Details' => [
                        'Full Name' => $sisData['full_name'] ?? null,
                        'Nickname' => $sisData['nickname'] ?? null,
                        'Civil Status' => $sisData['civil_status'] ?? null,
                        'Religion' => $sisData['religion'] ?? null,
                        'Type of Student' => $sisData['type_of_student'] ?? null,
                        'School Year Admitted' => $sisData['school_year_admitted'] ?? null,
                        'Working Student' => isset($sisData['is_working_student']) ? $sisData['is_working_student'] . (!empty($sisData['employment_status']) && $sisData['employment_status'] !== 'N/A' ? ' (' . $sisData['employment_status'] . ')' : '') : null,
                    ],
                    'Educational & Health Background' => [
                        'Elementary School' => ($sisData['elementary_school'] ?? null) ? ($sisData['elementary_school'] . ' (' . ($sisData['elementary_year_graduated'] ?? '—') . ')') : null,
                        'Secondary School' => ($sisData['secondary_school'] ?? null) ? ($sisData['secondary_school'] . ' (' . ($sisData['secondary_year_graduated'] ?? '—') . ')') : null,
                        'Course Choice' => $sisData['course_choice'] ?? null,
                        'Special Category' => $sisData['special_status'] ?? null,
                        'Hospitalized Before' => $sisData['hospitalized_before'] ?? null,
                        'Family Medical History' => is_array($sisData['family_medical_conditions'] ?? null) ? implode(', ', $sisData['family_medical_conditions']) : null,
                        'Psych Consultation Before' => $sisData['psych_consultation_before'] ?? null,
                    ],
                    'Residence & Family Background' => [
                        'Nature of Residence' => ($sisData['residence_nature'] ?? null) ? ($sisData['residence_nature'] . ' (' . ($sisData['residence_ownership'] ?? '—') . ')') : null,
                        'Family Setup' => $sisData['family_setup'] ?? null,
                        'Father' => ($sisData['father_name'] ?? null) ? ($sisData['father_name'] . ' • ' . ($sisData['father_occupation'] ?? '—')) : null,
                        'Mother' => ($sisData['mother_name'] ?? null) ? ($sisData['mother_name'] . ' • ' . ($sisData['mother_occupation'] ?? '—')) : null,
                        'Emergency Contact' => ($sisData['emergency_contact_name'] ?? null) ? ($sisData['emergency_contact_name'] . ' (' . ($sisData['emergency_relationship'] ?? '—') . ') • ' . ($sisData['emergency_contact_number'] ?? '')) : null,
                        'Family Monthly Income' => $sisData['family_monthly_income'] ?? null,
                    ],
                    'Interests & Guidance Concerns' => [
                        'Interests & Skills' => $sisData['interests_hobbies_skills'] ?? null,
                        'Strengths' => $sisData['strengths_traits'] ?? null,
                        'Personal Goals' => $sisData['personal_goals'] ?? null,
                        'Guidance Concerns' => is_array($sisData['guidance_concerns'] ?? null) && !empty($sisData['guidance_concerns']) ? implode(', ', $sisData['guidance_concerns']) : 'None specified',
                        'Concerns Note' => $sisData['guidance_concerns_explanation'] ?? null,
                    ],
                ];
            @endphp
            <div role="tabpanel"
                 aria-labelledby="tab-sis"
                 @if($initialMainTab !== 'sis') hidden="until-found" @endif
                 :hidden="activeMainTab !== 'sis' ? 'until-found' : false"
                 @beforematch="selectMainTab('sis')">
                <div class="grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-4 gap-4">
                    @foreach($sisSections as $groupTitle => $fields)
                        <div class="bg-surface rounded-token-lg border border-border p-4 sm:p-5 shadow-2xs space-y-3">
                            <h3 class="font-heading font-bold text-base text-foreground pb-2 border-b border-border">{{ $groupTitle }}</h3>
                            <dl class="space-y-2 text-xs sm:text-sm">
                                @foreach($fields as $fieldLabel => $fieldVal)
                                    <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5 sm:gap-3 py-1 border-b border-border/50 last:border-b-0">
                                        <dt class="font-medium text-muted-foreground shrink-0">{{ $fieldLabel }}</dt>
                                        <dd class="font-semibold text-foreground sm:text-right break-words">{{ filled($fieldVal) ? $fieldVal : 'N/A' }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

    </div>
</x-staff-layout>
