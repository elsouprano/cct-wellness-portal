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
@endphp

<x-staff-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
                <a href="{{ route('staff.inventory.index') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted-foreground hover:text-primary transition-colors">
                    <x-icon name="arrow-left" class="w-3.5 h-3.5" />
                    <span>Back to Submissions</span>
                </a>
                <h1 class="font-heading font-bold text-xl lg:text-2xl text-foreground leading-tight">
                    Inventory Verification View
                </h1>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if($submission->user)
                    <a href="{{ route('staff.students.show', $submission->user) }}" class="btn-secondary text-xs min-h-[40px] py-2 px-3.5 inline-flex items-center gap-1.5">
                        <x-icon name="user" class="w-4 h-4" />
                        <span>Student Profile</span>
                    </a>
                @endif
                <a href="{{ route('staff.inventory.export', $submission) }}" class="btn-primary text-xs min-h-[40px] py-2 px-3.5 inline-flex items-center gap-1.5" target="_blank">
                    <x-icon name="arrow-down-tray" class="w-4 h-4" />
                    <span>Download PDF</span>
                </a>
            </div>
        </div>
    </x-slot>

    <div class="space-y-6" x-data="{ activeMainTab: @js($initialMainTab) }">

        @if(session('status'))
            <div class="p-4 rounded-token-lg bg-success-subtle border border-success-border text-success-foreground text-sm font-medium flex items-center gap-2.5 shadow-2xs">
                <x-icon name="check-circle" class="w-4 h-4 text-success shrink-0" />
                <span>{{ session('status') }}</span>
            </div>
        @endif

        <!-- Compact Student Identity & Status Strip -->
        <div class="bg-surface rounded-token-lg border border-border p-4 sm:p-5 shadow-2xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="flex items-center gap-3.5 min-w-0">
                <div class="w-12 h-12 rounded-full overflow-hidden shrink-0 border border-border bg-surface-subtle flex items-center justify-center">
                    @if($submission->user)
                        <img src="{{ $submission->user->avatar_url }}" alt="Avatar" width="48" height="48" loading="lazy" decoding="async" class="w-full h-full object-cover" />
                    @else
                        <span class="text-xs font-bold text-muted-foreground">?</span>
                    @endif
                </div>
                <div class="min-w-0">
                    <h2 class="font-heading font-bold text-base sm:text-lg text-foreground truncate">
                        {{ $submission->user ? trim("{$submission->user->last_name}, {$submission->user->first_name} {$submission->user->middle_initial}") : 'Unknown Student' }}
                    </h2>
                    <div class="flex flex-wrap items-center gap-x-2.5 gap-y-0.5 text-xs text-muted-foreground mt-0.5 tabular-nums">
                        <span class="font-mono font-medium">ID: {{ $submission->user?->student_id ?? 'N/A' }}</span>
                        <span>&middot;</span>
                        <span>{{ $submission->user?->structuredProgram?->code ?? $submission->user?->program ?? 'N/A' }}{{ $submission->user?->section ? ' ' . $submission->user->section : '' }}</span>
                        <span>&middot;</span>
                        <span>{{ $submission->user?->year_level ? $submission->user->year_level . ' Year' : 'N/A' }}</span>
                        <span>&middot;</span>
                        <span>A.Y. {{ $submission->academic_year }}</span>
                        <span>&middot;</span>
                        <span>Submitted {{ $submission->submitted_at ? $submission->submitted_at->format('M d, Y h:i A') : 'Incomplete' }}</span>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <x-badge :variant="$isForReview ? 'warning' : 'success'" :icon="$isForReview ? 'exclamation-triangle' : 'check-circle'">
                    {{ $isForReview ? 'FOR REVIEW' : 'ACCEPTABLE' }}
                </x-badge>
                <x-badge :variant="$guidance['badge_variant']">{{ $guidance['badge_label'] }}</x-badge>
            </div>
        </div>

        <!-- Single-Row Scrollable Verification Workspace Tabs -->
        <div class="border-b border-border overflow-x-auto overflow-y-hidden">
            <div role="tablist" aria-label="Verification workspace sections" class="flex items-center gap-6 min-w-max">
                <button type="button"
                        role="tab"
                        id="tab-overview"
                        :aria-selected="(activeMainTab === 'overview').toString()"
                        @click="activeMainTab = 'overview'"
                        :class="activeMainTab === 'overview' ? 'text-primary border-primary' : 'text-muted-foreground border-transparent hover:text-foreground hover:border-border'"
                        class="relative min-h-[44px] py-2.5 px-1 border-b-2 text-sm font-semibold whitespace-nowrap shrink-0 transition-colors cursor-pointer">
                    Overview &amp; Guidance
                </button>
                <button type="button"
                        role="tab"
                        id="tab-responses"
                        :aria-selected="(activeMainTab === 'responses').toString()"
                        @click="activeMainTab = 'responses'"
                        :class="activeMainTab === 'responses' ? 'text-primary border-primary' : 'text-muted-foreground border-transparent hover:text-foreground hover:border-border'"
                        class="relative min-h-[44px] py-2.5 px-1 border-b-2 text-sm font-semibold whitespace-nowrap shrink-0 transition-colors cursor-pointer">
                    Original Student Responses ({{ $submission->responses->count() }})
                </button>
                @if($studentInfoSheet)
                    <button type="button"
                            role="tab"
                            id="tab-sis"
                            :aria-selected="(activeMainTab === 'sis').toString()"
                            @click="activeMainTab = 'sis'"
                            :class="activeMainTab === 'sis' ? 'text-primary border-primary' : 'text-muted-foreground border-transparent hover:text-foreground hover:border-border'"
                            class="relative min-h-[44px] py-2.5 px-1 border-b-2 text-sm font-semibold whitespace-nowrap shrink-0 transition-colors cursor-pointer">
                        Student Information Sheet
                    </button>
                @endif
            </div>
        </div>

        <!-- PANEL 1: OVERVIEW & COUNSELING GUIDANCE -->
        <div role="tabpanel" aria-labelledby="tab-overview" x-show="activeMainTab === 'overview'" x-cloak>
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">

                <!-- LEFT COLUMN (xl:col-span-5): RESPONSE QUALITY ASSESSMENT -->
                <div class="xl:col-span-5 bg-surface rounded-token-lg border {{ $isForReview ? 'border-warning-border' : 'border-border' }} shadow-2xs overflow-hidden">
                    <div class="px-5 py-4 border-b border-border bg-surface-subtle/60 flex items-center justify-between gap-3">
                        <div>
                            <h3 class="font-heading font-bold text-base text-foreground">Response Quality Assessment</h3>
                            <p class="text-xs text-muted-foreground mt-0.5">Automated response pacing, variety &amp; consistency check</p>
                        </div>
                        <x-badge :variant="$isForReview ? 'warning' : 'success'" :icon="$isForReview ? 'exclamation-triangle' : 'check-circle'">
                            {{ $isForReview ? 'FOR REVIEW' : 'ACCEPTABLE' }}
                        </x-badge>
                    </div>

                    <div class="p-5 space-y-5">
                        <!-- Compact 3-Column Metrics Strip -->
                        <div class="grid grid-cols-3 gap-2.5 text-center">
                            <div class="p-2.5 rounded-token-md bg-surface-subtle/70 border border-border">
                                <div class="text-[11px] font-semibold text-muted-foreground uppercase">Pacing</div>
                                <div class="text-xs sm:text-sm font-bold text-foreground mt-0.5 tabular-nums">
                                    {{ $avgSec !== null ? $avgSec . 's/item' : 'Normal' }}
                                </div>
                            </div>
                            <div class="p-2.5 rounded-token-md bg-surface-subtle/70 border border-border">
                                <div class="text-[11px] font-semibold text-muted-foreground uppercase">Variation</div>
                                <div class="text-xs sm:text-sm font-bold {{ !empty($straightLineCategories) ? 'text-warning-foreground' : 'text-foreground' }} mt-0.5">
                                    {{ !empty($straightLineCategories) ? count($straightLineCategories) . ' flagged' : 'Satisfactory' }}
                                </div>
                            </div>
                            <div class="p-2.5 rounded-token-md bg-surface-subtle/70 border border-border">
                                <div class="text-[11px] font-semibold text-muted-foreground uppercase">Consistency</div>
                                <div class="text-xs sm:text-sm font-bold {{ !empty($contradictionPairs) ? 'text-warning-foreground' : 'text-foreground' }} mt-0.5">
                                    {{ !empty($contradictionPairs) ? count($contradictionPairs) . ' ' . \Illuminate\Support\Str::plural('pair', count($contradictionPairs)) : 'Consistent' }}
                                </div>
                            </div>
                        </div>

                        @if($isForReview)
                            <!-- Unified Submission-Level Counselor Verification Action -->
                            @if($flagsCount > 0)
                                <div class="rounded-token-md border {{ $allFlagsReviewed ? 'bg-success-subtle/60 border-success-border' : 'bg-warning-subtle/60 border-warning-border' }} p-4 space-y-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-bold uppercase tracking-wider {{ $allFlagsReviewed ? 'text-success-foreground' : 'text-warning-foreground' }}">
                                            @if($allFlagsReviewed)
                                                Verified by {{ $latestReviewedFlag?->reviewer?->first_name ?? 'Staff' }} on {{ $latestReviewedFlag?->reviewed_at?->format('M d, Y') }}
                                            @else
                                                {{ $unreviewedFlagsCount }} {{ \Illuminate\Support\Str::plural('indicator', $unreviewedFlagsCount) }} awaiting verification
                                            @endif
                                        </span>
                                    </div>

                                    @if($allFlagsReviewed && $existingReviewerNotes)
                                        <p class="text-xs text-foreground/85 bg-surface rounded-token-sm p-2.5 border border-border">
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
                                            <input type="text" name="reviewer_notes" value="{{ $existingReviewerNotes }}" placeholder="Optional verification note..." class="input-field flex-1 text-xs py-2 px-3 min-h-[40px]">
                                            <button type="submit" class="btn-primary text-xs min-h-[40px] py-2 px-3.5 shrink-0 justify-center">
                                                Mark Reviewed
                                            </button>
                                        @else
                                            <button type="submit" class="btn-secondary text-xs min-h-[40px] py-2 px-3 shrink-0 justify-center">
                                                Unmark Review
                                            </button>
                                        @endif
                                    </form>
                                </div>
                            @endif

                            <!-- Grouped Collapsible Flag Evidence (Accordion via <details>) -->
                            <div class="space-y-3">
                                @if($assessment && $assessment->hasSpeedFlag())
                                    <div class="p-4 rounded-token-md border border-warning-border bg-surface space-y-1.5">
                                        <div class="flex items-center justify-between gap-2 text-xs font-bold text-foreground">
                                            <span class="inline-flex items-center gap-1.5">
                                                <x-icon name="bolt" class="w-3.5 h-3.5 text-warning-foreground" />
                                                <span>Fast Completion</span>
                                            </span>
                                            <span class="text-warning-foreground tabular-nums">{{ $avgSec !== null ? $avgSec . 's / item' : 'N/A' }} ({{ $speedMetrics['total_duration_formatted'] ?? $formattedDuration }})</span>
                                        </div>
                                        <p class="text-xs text-muted-foreground leading-relaxed">
                                            Completed faster than typical reading time across items. Verify answers briefly with the student.
                                        </p>
                                    </div>
                                @endif

                                @if(!empty($straightLineCategories))
                                    <details class="rounded-token-md border border-border bg-surface overflow-hidden" {{ count($straightLineCategories) <= 2 ? 'open' : '' }}>
                                        <summary class="px-4 py-3 text-xs font-bold text-foreground cursor-pointer flex items-center justify-between gap-2 hover:bg-surface-subtle/60">
                                            <span class="inline-flex items-center gap-1.5">
                                                <x-icon name="bars-3-bottom-left" class="w-3.5 h-3.5 text-warning-foreground" />
                                                <span>Repetitive Answers ({{ count($straightLineCategories) }} {{ \Illuminate\Support\Str::plural('section', count($straightLineCategories)) }})</span>
                                            </span>
                                            <span class="text-[11px] font-medium text-muted-foreground">Expand / collapse</span>
                                        </summary>
                                        <div class="px-4 pb-4 pt-1 border-t border-border divide-y divide-border/70">
                                            @foreach($straightLineCategories as $catName => $catMetric)
                                                <div class="py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs">
                                                    <div class="min-w-0">
                                                        <div class="font-semibold text-foreground">{{ \App\Support\InstrumentLabel::for($catName) }}</div>
                                                        <div class="text-muted-foreground mt-0.5">
                                                            "{{ $catMetric['repeated_value'] ?? 'N/A' }}" on {{ $catMetric['max_frequency'] ?? 0 }}/{{ $catMetric['total_items'] ?? 0 }} items ({{ number_format($catMetric['percentage'] ?? 0, 1) }}%)
                                                        </div>
                                                    </div>
                                                    <button type="button"
                                                            @click="activeMainTab = 'responses'; $dispatch('select-response-section', @js($catName)); $nextTick(() => document.getElementById('student-responses')?.scrollIntoView({ behavior: 'smooth' }))"
                                                            class="text-xs font-semibold text-primary hover:underline shrink-0 cursor-pointer inline-flex items-center gap-1">
                                                        <span>View answers</span>
                                                        <x-icon name="arrow-right" class="w-3 h-3" />
                                                    </button>
                                                </div>
                                            @endforeach
                                        </div>
                                    </details>
                                @endif

                                @if(!empty($contradictionPairs))
                                    <details class="rounded-token-md border border-border bg-surface overflow-hidden" {{ count($contradictionPairs) <= 2 ? 'open' : '' }}>
                                        <summary class="px-4 py-3 text-xs font-bold text-foreground cursor-pointer flex items-center justify-between gap-2 hover:bg-surface-subtle/60">
                                            <span class="inline-flex items-center gap-1.5">
                                                <x-icon name="arrows-right-left" class="w-3.5 h-3.5 text-warning-foreground" />
                                                <span>Possible Inconsistent Answers ({{ count($contradictionPairs) }} {{ \Illuminate\Support\Str::plural('pair', count($contradictionPairs)) }})</span>
                                            </span>
                                            <span class="text-[11px] font-medium text-muted-foreground">Expand / collapse</span>
                                        </summary>
                                        <div class="px-4 pb-4 pt-2 border-t border-border space-y-3">
                                            @foreach($contradictionPairs as $pair)
                                                <div class="p-3 rounded-token-md bg-surface-subtle/50 border border-border text-xs space-y-2">
                                                    <div class="flex items-center justify-between gap-2">
                                                        <span class="font-semibold text-foreground">{{ \App\Support\InstrumentLabel::for($pair['category'] ?? null) }} &bull; Q{{ $pair['item_a']['item_number'] ?? 'A' }} &amp; Q{{ $pair['item_b']['item_number'] ?? 'B' }}</span>
                                                        @if(!empty($pair['category']))
                                                            <button type="button"
                                                                    @click="activeMainTab = 'responses'; $dispatch('select-response-section', @js($pair['category'])); $nextTick(() => document.getElementById('student-responses')?.scrollIntoView({ behavior: 'smooth' }))"
                                                                    class="text-primary hover:underline font-semibold shrink-0 cursor-pointer inline-flex items-center gap-1">
                                                                <span>Inspect</span>
                                                                <x-icon name="arrow-right" class="w-3 h-3" />
                                                            </button>
                                                        @endif
                                                    </div>
                                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                        <div class="p-2.5 bg-surface rounded-token-sm border border-border">
                                                            <div class="flex justify-between font-bold text-foreground mb-0.5">
                                                                <span>Q{{ $pair['item_a']['item_number'] }}</span>
                                                                <span class="text-primary">{{ $pair['item_a']['response'] }}</span>
                                                            </div>
                                                            <p class="text-muted-foreground leading-snug">"{{ $pair['item_a']['prompt'] }}"</p>
                                                        </div>
                                                        <div class="p-2.5 bg-surface rounded-token-sm border border-border">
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
                            <div class="p-4 bg-success-subtle rounded-token-md border border-success-border flex items-start gap-3 text-success-foreground">
                                <x-icon name="check-circle" class="w-5 h-5 shrink-0 mt-0.5" />
                                <div class="text-xs leading-relaxed">
                                    <div class="font-bold text-sm">No Response Quality Concerns Detected</div>
                                    <p class="mt-0.5">All submitted sections passed automated pacing, diversity, and consistency checks.</p>
                                </div>
                            </div>
                        @endif

                        <!-- Optional System Admin Maintenance Disclosure -->
                        @if(auth()->user()->isAdmin())
                            <details class="pt-3 border-t border-border text-xs text-muted-foreground">
                                <summary class="cursor-pointer font-medium hover:text-foreground select-none inline-flex items-center gap-1.5">
                                    <x-icon name="information-circle" class="w-3.5 h-3.5 shrink-0" />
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
                                        <button type="submit" class="btn-secondary text-xs min-h-[36px] px-3 py-1.5 whitespace-nowrap">
                                            Re-run quality check
                                        </button>
                                    </form>
                                </div>
                            </details>
                        @endif
                    </div>
                </div>

                <!-- RIGHT COLUMN (xl:col-span-7): COUNSELING INTERPRETATION & GROUPED SCORES -->
                <div class="xl:col-span-7 space-y-6">
                    <!-- Card 1: Actionable Counseling Interpretation -->
                    <div class="bg-surface rounded-token-lg border border-border p-5 sm:p-6 shadow-2xs space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-border">
                            <div>
                                <h3 class="font-heading font-bold text-base sm:text-lg text-foreground">Counseling Interpretation &amp; Recommended Next Steps</h3>
                                <p class="text-xs text-muted-foreground mt-0.5">Recommended guidance action based on student responses &amp; scoring</p>
                            </div>
                            <x-badge :variant="$guidance['badge_variant']">{{ $guidance['badge_label'] }}</x-badge>
                        </div>

                        <div class="space-y-1.5">
                            <p class="text-sm font-semibold text-foreground">{{ $guidance['headline'] }}</p>
                            <p class="text-xs sm:text-sm text-foreground/80 leading-relaxed">{{ $guidance['summary'] }}</p>
                        </div>

                        <ul class="space-y-2 text-xs sm:text-sm text-foreground/85 bg-surface-subtle/50 rounded-token-md p-4 border border-border">
                            @foreach($guidance['actions'] as $actionItem)
                                <li class="flex items-start gap-2.5 leading-snug">
                                    <x-icon name="check-circle" class="w-4 h-4 text-primary shrink-0 mt-0.5" />
                                    <span>{{ $actionItem }}</span>
                                </li>
                            @endforeach
                        </ul>

                        <p class="text-[11px] text-muted-foreground italic">
                            Note: Severity labels and guidance recommendations reflect screening indicators—not a clinical diagnosis.
                        </p>
                    </div>

                    <!-- Card 2: Grouped Assessment Scores & Interpretations -->
                    @include('staff.partials._assessment_scores_summary', [
                        'scores' => $sortedScores,
                        'inventoryConfig' => $inventoryConfig,
                        'title' => 'Assessment Scores & Interpretations',
                        'subtitle' => 'Clinical screening interpretations first, followed by grouped instrument totals',
                    ])
                </div>
            </div>
        </div>

        <!-- PANEL 2: ORIGINAL STUDENT RESPONSES (Shared Master-Detail Viewer) -->
        <div role="tabpanel" aria-labelledby="tab-responses" id="student-responses" x-show="activeMainTab === 'responses'" x-cloak class="scroll-mt-6">
            @include('staff.partials._questionnaire_responses_viewer', [
                'submission' => $submission,
                'responsesByCategory' => $responsesByCategory,
                'inventoryConfig' => $inventoryConfig,
                'flaggedCategoriesSet' => $flaggedCategoriesSet,
                'initialSection' => $initialSection,
                'headingTitle' => 'Original Student Responses',
                'headingSubtitle' => 'Direct, unmodified answers submitted by the student for manual verification and counseling inspection.',
                'viewerId' => 'verification-responses',
            ])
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
            <div role="tabpanel" aria-labelledby="tab-sis" x-show="activeMainTab === 'sis'" x-cloak class="grid grid-cols-1 md:grid-cols-2 gap-5">
                @foreach($sisSections as $groupTitle => $fields)
                    <div class="bg-surface rounded-token-lg border border-border p-5 shadow-2xs space-y-3">
                        <h3 class="font-heading font-bold text-base text-foreground pb-2 border-b border-border">{{ $groupTitle }}</h3>
                        <dl class="space-y-2 text-xs sm:text-sm">
                            @foreach($fields as $fieldLabel => $fieldVal)
                                <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5 sm:gap-4 py-1 border-b border-border/50 last:border-b-0">
                                    <dt class="font-medium text-muted-foreground shrink-0">{{ $fieldLabel }}</dt>
                                    <dd class="font-semibold text-foreground sm:text-right break-words">{{ filled($fieldVal) ? $fieldVal : 'N/A' }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                @endforeach
            </div>
        @endif

    </div>
</x-staff-layout>
