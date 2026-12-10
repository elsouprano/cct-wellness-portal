@section('title')Profile - {{ \Illuminate\Support\Str::limit($student->first_name . ' ' . $student->last_name, 25) }}@endsection
<x-staff-layout :full-width="true" :compact-chrome="true">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3 min-w-0">
                <a href="{{ $backUrl }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-token-md bg-surface-subtle hover:bg-muted border border-border text-xs sm:text-sm font-semibold text-foreground transition-colors shrink-0">
                    <x-icon name="arrow-left" class="w-4 h-4" />
                    <span>Back to Student Profiles</span>
                </a>
                <h1 class="font-heading font-bold text-lg sm:text-xl lg:text-2xl text-foreground leading-tight truncate">
                    {{ __('Student Profile') }}
                </h1>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @if($latestSubmission)
                    <a href="{{ route('staff.inventory.export', $latestSubmission) }}"
                       data-confirm-password
                       data-confirm-action="inventory.export_pdf"
                       data-confirm-title="Export Student Inventory PDF"
                       data-confirm-message="Enter your current password to download this student's confidential inventory report."
                       target="_blank" class="btn-primary text-xs sm:text-sm min-h-[40px] py-2 px-4 inline-flex items-center gap-2">
                        <x-icon name="arrow-down-tray" class="w-4 h-4" />
                        <span>Export as PDF</span>
                    </a>
                @endif
                @if(auth()->user()->isAdmin())
                    @if($student->is_active)
                        <form action="{{ route('staff.students.archive', $student) }}" method="POST" class="inline"
                              data-confirm-password
                              data-confirm-action="students.archive"
                              data-confirm="delete"
                              data-confirm-title="Deactivate Account"
                              data-confirm-message="Enter your current password to deactivate this student account. Deactivating this account prevents the student from signing in. Their existing profile and historical inventory records are retained."
                              data-confirm-button="Deactivate Account">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="inline-flex items-center justify-center min-h-[40px] px-4 py-2 bg-destructive text-white text-xs sm:text-sm font-semibold rounded-token-md shadow-2xs hover:bg-destructive/90 transition-colors cursor-pointer">
                                Deactivate Account
                            </button>
                        </form>
                    @else
                        <form action="{{ route('staff.students.unarchive', $student) }}" method="POST" class="inline"
                              data-confirm="save"
                              data-confirm-title="Reactivate Account"
                              data-confirm-message="Are you sure you want to reactivate this student account? They will be able to sign in again and appear in the active student directory."
                              data-confirm-button="Reactivate Account">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="inline-flex items-center justify-center min-h-[40px] px-4 py-2 bg-success text-white text-xs sm:text-sm font-semibold rounded-token-md shadow-2xs hover:opacity-90 transition-colors cursor-pointer">
                                Reactivate Account
                            </button>
                        </form>
                    @endif
                @endif
            </div>
        </div>
    </x-slot>

    @php
        $safeStudentTab = in_array(request('tab', 'overview'), ['overview', 'responses', 'history'], true)
            ? request('tab', 'overview')
            : 'overview';
    @endphp

    <div class="space-y-4" x-data="{ activeTab: @js($safeStudentTab) }">
        @if (session('success'))
            <div class="p-3.5 rounded-token-lg bg-success-subtle border border-success-border text-success-foreground text-sm font-medium flex items-center gap-2.5 shadow-2xs">
                <x-icon name="check-circle" class="w-4 h-4 text-success shrink-0" />
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if (session('error'))
            <div class="p-3.5 rounded-token-lg bg-destructive-subtle border border-destructive-border text-destructive-foreground text-sm font-medium flex items-center gap-2.5 shadow-2xs">
                <x-icon name="x-mark" class="w-4 h-4 text-destructive shrink-0" />
                <span>{{ session('error') }}</span>
            </div>
        @endif

        <!-- Unified Student Identity + Workspace Tabs Card -->
        <div class="bg-surface rounded-token-lg shadow-2xs border border-border overflow-hidden">
            <div class="px-4 sm:px-5 py-3.5 space-y-3.5">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 pb-3 border-b border-border">
                    <div class="flex items-center gap-3.5 min-w-0">
                        <div class="w-12 h-12 rounded-full overflow-hidden shrink-0 border border-border bg-surface-subtle shadow-2xs">
                            <img src="{{ $student->avatar_url }}" alt="Avatar" width="48" height="48" loading="lazy" decoding="async" class="w-full h-full object-cover" />
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h2 class="text-lg sm:text-xl font-heading font-bold text-foreground break-words">{{ $student->first_name }} {{ $student->middle_initial }} {{ $student->last_name }}</h2>

                                <x-badge :variant="$student->is_active ? 'success' : 'danger'" :icon="$student->is_active ? 'check-circle' : 'archive-box'">
                                    {{ $student->is_active ? 'Active' : 'Account Deactivated' }}
                                </x-badge>

                                <x-badge :variant="$student->year_level_confirmed ? 'primary' : 'warning'" :icon="$student->year_level_confirmed ? 'check' : 'clock'">
                                    {{ $student->year_level_confirmed ? 'Confirmed' : 'Awaiting Student Confirmation' }}
                                </x-badge>

                                <x-badge :variant="$student->is_irregular ? 'warning' : 'neutral'">
                                    {{ $student->is_irregular ? 'Irregular' : 'Regular' }}
                                </x-badge>
                            </div>
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs sm:text-sm text-foreground/80 mt-0.5 tabular-nums">
                                <span class="font-mono font-semibold text-foreground">ID: {{ $student->student_id ?? 'N/A' }}</span>
                                <span class="text-border">&middot;</span>
                                <span>{{ $student->structuredProgram->code ?? $student->program ?? 'N/A' }}{{ $student->section ? ' ' . $student->section : '' }}</span>
                                <span class="text-border">&middot;</span>
                                <span>{{ $student->year_level ? (str_contains(strtolower($student->year_level), 'year') ? $student->year_level : $student->year_level . ' Year') : 'N/A' }}</span>
                                <span class="text-border">&middot;</span>
                                @if($latestSubmission)
                                    @if($latestSubmission->submitted_at)
                                        <span class="font-semibold text-success-foreground">Submitted {{ $latestSubmission->submitted_at->format('M d, Y h:i A') }} (A.Y. {{ $latestSubmission->academic_year }})</span>
                                    @else
                                        <span class="font-semibold text-warning-foreground">Incomplete (A.Y. {{ $latestSubmission->academic_year }})</span>
                                    @endif
                                @else
                                    <span class="text-muted-foreground">No submission recorded</span>
                                @endif
                            </div>
                        </div>
                    </div>
                    @if(isset($counselingGuidance) && !empty($counselingGuidance))
                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <x-badge :variant="$counselingGuidance['badge_variant']">{{ $counselingGuidance['badge_label'] }}</x-badge>
                        </div>
                    @endif
                </div>

                <!-- Dense Multi-Column Demographics Strip (Fits in 2 Symmetrical Rows on Wide Screens) -->
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-x-5 gap-y-2.5">
                    <div>
                        <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Age</p>
                        <p class="text-sm font-bold text-foreground">{{ $student->age !== null ? $student->age . ($student->age === 1 ? ' year old' : ' years old') : 'Not set' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Gender</p>
                        <p class="text-sm font-bold text-foreground">{{ $student->gender ?: 'Not set' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider">School</p>
                        <p class="text-sm font-bold text-foreground truncate" title="{{ $student->structuredProgram->department->name ?? 'N/A' }}">{{ $student->structuredProgram->department->name ?? 'N/A' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Program</p>
                        <p class="text-sm font-bold text-foreground truncate" title="{{ $student->structuredProgram->name ?? '' }}">
                            {{ $student->structuredProgram->code ?? $student->program ?? 'N/A' }}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Year Level</p>
                        <p class="text-sm font-bold text-foreground">{{ $student->year_level ? (str_contains(strtolower($student->year_level), 'year') ? $student->year_level : $student->year_level . ' Year') : 'N/A' }}</p>
                    </div>
                    @php $assignedInventoryYear = $student->getAssignedInventoryYearLevel(); @endphp
                    @if($student->is_irregular && $assignedInventoryYear && $assignedInventoryYear !== $student->year_level)
                        <div>
                            <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Assigned Inventory</p>
                            <p class="text-sm font-bold text-primary">{{ $assignedInventoryYear }} Year Form</p>
                        </div>
                    @endif
                    <div>
                        <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Section</p>
                        <p class="text-sm font-bold text-foreground">{{ $student->section ?? ($student->is_irregular ? 'None (Irregular)' : 'N/A') }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Contact Number</p>
                        <p class="text-sm font-bold text-foreground tabular-nums">{{ $student->contact_number ?? 'N/A' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Paying Student</p>
                        <p class="text-sm font-bold text-foreground">{{ $student->is_paying_student ? 'Yes' : 'No' }}</p>
                    </div>
                    <div class="col-span-2 sm:col-span-2 lg:col-span-2">
                        <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Email</p>
                        <p class="text-sm font-bold text-foreground truncate" title="{{ $student->email }}">{{ $student->email }}</p>
                    </div>
                    <div class="col-span-2 sm:col-span-1 lg:col-span-2">
                        <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Address</p>
                        <p class="text-sm font-bold text-foreground truncate" title="{{ $student->address_line1 }}">{{ $student->address_line1 ?? 'N/A' }}</p>
                    </div>
                </div>
            </div>

            <!-- Tabs Navigation Attached Inside Header Card -->
            <div class="px-4 sm:px-5 bg-surface-subtle/50 border-t border-border overflow-x-auto overflow-y-hidden">
                <div role="tablist" aria-label="Student profile sections" class="flex items-center gap-6 min-w-max">
                    <button type="button"
                            role="tab"
                            id="student-tab-overview"
                            :aria-selected="(activeTab === 'overview').toString()"
                            @click="activeTab = 'overview'"
                            :class="activeTab === 'overview' ? 'text-primary border-primary' : 'text-muted-foreground border-transparent hover:text-foreground hover:border-border'"
                            class="relative min-h-[44px] py-2.5 px-1 border-b-2 text-sm font-bold whitespace-nowrap shrink-0 transition-colors cursor-pointer">
                        Overview
                    </button>
                    <button type="button"
                            role="tab"
                            id="student-tab-responses"
                            :aria-selected="(activeTab === 'responses').toString()"
                            @click="activeTab = 'responses'"
                            :class="activeTab === 'responses' ? 'text-primary border-primary' : 'text-muted-foreground border-transparent hover:text-foreground hover:border-border'"
                            class="relative min-h-[44px] py-2.5 px-1 border-b-2 text-sm font-bold whitespace-nowrap shrink-0 transition-colors cursor-pointer inline-flex items-center gap-2">
                        <span>Questionnaire Responses</span>
                        @if(isset($responsesByCategory) && $responsesByCategory->isNotEmpty())
                            <span class="px-2 py-0.5 rounded-token-sm text-xs font-bold bg-muted text-foreground tabular-nums">{{ $responsesByCategory->count() }}</span>
                        @endif
                    </button>
                    <button type="button"
                            role="tab"
                            id="student-tab-history"
                            :aria-selected="(activeTab === 'history').toString()"
                            @click="activeTab = 'history'"
                            :class="activeTab === 'history' ? 'text-primary border-primary' : 'text-muted-foreground border-transparent hover:text-foreground hover:border-border'"
                            class="relative min-h-[44px] py-2.5 px-1 border-b-2 text-sm font-bold whitespace-nowrap shrink-0 transition-colors cursor-pointer inline-flex items-center gap-2">
                        <span>Assessment History</span>
                        <span class="px-2 py-0.5 rounded-token-sm text-xs font-bold bg-muted text-foreground tabular-nums">{{ $student->inventorySubmissions->count() }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Tab 1: Overview (Balanced Two Columns on xl+) -->
        <div role="tabpanel" aria-labelledby="student-tab-overview" x-show="activeTab === 'overview'" x-cloak>
            @if($latestSubmission)
                <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
                    <!-- Left Column (xl:col-span-5): Counseling Guidance + Risk Summary -->
                    <div class="xl:col-span-5 space-y-5">
                        @if(isset($counselingGuidance) && !empty($counselingGuidance))
                            <div class="bg-surface rounded-token-lg shadow-2xs border border-border p-5 sm:p-6 space-y-4">
                                <div class="pb-3 border-b border-border">
                                    <h3 class="font-heading font-bold text-base sm:text-lg text-foreground">Counseling Interpretation &amp; Recommended Next Steps</h3>
                                </div>
                                <div class="space-y-1.5">
                                    <p class="text-sm sm:text-base font-semibold text-foreground">{{ $counselingGuidance['headline'] }}</p>
                                    <p class="text-xs sm:text-sm text-muted-foreground leading-relaxed">{{ $counselingGuidance['summary'] }}</p>
                                </div>
                                <ul class="space-y-2.5 text-xs sm:text-sm text-foreground">
                                    @foreach($counselingGuidance['actions'] as $actionItem)
                                        <li class="flex items-start gap-2.5 leading-snug">
                                            <x-icon name="check-circle" class="w-4 h-4 text-primary shrink-0 mt-0.5" />
                                            <span>{{ $actionItem }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <!-- Risk Summary Card -->
                        <div class="bg-surface rounded-token-lg shadow-2xs border border-border p-5 sm:p-6 space-y-4">
                            <div class="flex items-center justify-between gap-2 pb-3 border-b border-border">
                                <h3 class="font-heading font-bold text-base sm:text-lg text-foreground">Risk Summary</h3>
                                <span class="text-xs sm:text-sm text-muted-foreground font-medium">A.Y. {{ $latestSubmission->academic_year }}</span>
                            </div>

                            <div class="space-y-4">
                                @php
                                    $flagCount = $latestSubmission->flags->count();
                                    $hasFlags = $flagCount > 0;
                                    $overallRisk = $hasFlags ? 'Urgent' : 'Normal';
                                    $flagsGrouped = $latestSubmission->flags->groupBy('flag_type');
                                @endphp

                                <div class="flex items-center justify-between">
                                    <span class="text-xs sm:text-sm font-semibold text-muted-foreground uppercase tracking-wider">Overall Risk Level</span>
                                    <x-badge :variant="$hasFlags ? 'danger' : 'success'" :icon="$hasFlags ? 'exclamation-triangle' : 'check-circle'">
                                        {{ $overallRisk }}
                                    </x-badge>
                                </div>

                                @if($hasFlags)
                                    <div class="bg-warning-subtle/50 border border-warning-border rounded-token-md p-3.5 flex items-center justify-between gap-3">
                                        <div class="flex items-center gap-2 text-warning-foreground text-xs sm:text-sm font-bold">
                                            <x-icon name="exclamation-triangle" class="w-4 h-4 text-warning shrink-0" />
                                            <span>Requires Review</span>
                                        </div>
                                        <a href="{{ route('staff.inventory.show', $latestSubmission->id) }}" class="btn-primary text-xs sm:text-sm min-h-[38px] py-1.5 px-3.5 shrink-0 inline-flex items-center gap-1.5">
                                            <span>Review Submission</span>
                                            <x-icon name="arrow-right" class="w-3.5 h-3.5" />
                                        </a>
                                    </div>

                                    <!-- Clean Grouped Flags List -->
                                    <div x-data="{ expanded: false }" class="pt-1 space-y-2.5 divide-y divide-border/70">
                                        <div class="text-xs font-bold text-muted-foreground uppercase tracking-wider">
                                            Risk Flags Detected ({{ $flagCount }})
                                        </div>
                                        @php $itemIndex = 0; @endphp
                                        @foreach($flagsGrouped as $flagType => $flags)
                                            <div class="pt-2.5 space-y-1.5">
                                                <div class="text-xs sm:text-sm font-bold text-destructive-foreground">
                                                    {{ \Illuminate\Support\Str::title(str_replace('_', ' ', $flagType)) }} Flags ({{ $flags->count() }})
                                                </div>
                                                <ul class="space-y-1 text-xs sm:text-sm text-foreground/85 pl-1">
                                                    @foreach($flags as $flag)
                                                        @php $itemIndex++; @endphp
                                                        <li class="flex items-start gap-2 leading-snug" x-show="expanded || {{ $itemIndex }} <= 5">
                                                            <span class="text-destructive font-bold shrink-0">&bull;</span>
                                                            <span>{{ $flag->readable_description }}</span>
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        @endforeach
                                        @if($flagCount > 5)
                                            <div class="pt-2 text-center">
                                                <button type="button" @click="expanded = !expanded" class="text-xs sm:text-sm font-semibold text-primary hover:underline inline-flex items-center gap-1 cursor-pointer">
                                                    <span x-text="expanded ? 'Show less flags' : 'Show all flags ({{ $flagCount }})'"></span>
                                                </button>
                                            </div>
                                        @endif
                                    </div>
                                @else
                                    <div class="bg-success-subtle border border-success-border rounded-token-md p-3.5 flex items-center gap-2.5 text-xs sm:text-sm text-success-foreground">
                                        <x-icon name="check-circle" class="w-4 h-4 text-success shrink-0" />
                                        <span>No specific risk flags detected in the latest assessment.</span>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Right Column (xl:col-span-7): Latest Scoring Results -->
                    <div class="xl:col-span-7">
                        @include('staff.partials._assessment_scores_summary', [
                            'scores' => $sortedScores,
                            'inventoryConfig' => $inventoryConfig,
                            'title' => 'Latest Scoring Results',
                            'headerActionUrl' => route('staff.inventory.show', $latestSubmission->id),
                            'headerActionLabel' => 'View Full Results',
                        ])
                    </div>
                </div>
            @else
                <div class="bg-surface rounded-token-lg shadow-2xs border border-border p-12 text-center">
                    <div class="w-12 h-12 rounded-token-lg bg-surface-subtle text-muted-foreground flex items-center justify-center mx-auto mb-3 border border-border">
                        <x-icon name="document-text" class="w-6 h-6" />
                    </div>
                    <p class="font-semibold text-foreground text-sm">No assessments submitted</p>
                    <p class="text-xs text-muted-foreground mt-1">This student has not submitted any assessments yet.</p>
                </div>
            @endif
        </div>

        <!-- Tab 2: Questionnaire Responses (Compact Quality Strip + Shared Split-Pane Viewer) -->
        <div role="tabpanel" aria-labelledby="student-tab-responses" x-show="activeTab === 'responses'" x-cloak>
            @if($latestSubmission && isset($responsesByCategory) && $responsesByCategory->isNotEmpty())
                <div class="space-y-4">
                    @php
                        $qa = $latestSubmission->qualityAssessment;
                        $classification = $latestSubmission->quality_classification ?? ($qa?->classification ?? ($latestSubmission->flags->isNotEmpty() ? 'FOR REVIEW' : 'ACCEPTABLE'));
                        $isForReview = $classification === 'FOR REVIEW';
                        $flagReasons = ($qa && !empty($qa->flag_reasons)) ? array_values($qa->flag_reasons) : [];
                        $flaggedStudentCats = $latestSubmission->flags->pluck('category')->filter()->unique()->flip();
                    @endphp

                    <div x-data="{ showAllReasons: false }" class="rounded-token-lg border {{ $isForReview ? 'bg-warning-subtle/70 border-warning-border' : 'bg-success-subtle/70 border-success-border' }} p-3.5 sm:p-4 shadow-2xs space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                            <div class="flex flex-wrap items-center gap-2.5">
                                <x-badge :variant="$isForReview ? 'warning' : 'success'" :icon="$isForReview ? 'exclamation-triangle' : 'check-circle'">
                                    RESPONSE QUALITY: {{ $isForReview ? 'Needs Quality Review' : 'No Quality Flags Detected' }}
                                </x-badge>
                                @if($isForReview)
                                    <span class="text-xs sm:text-sm font-semibold text-warning-foreground">
                                        {{ count($flagReasons) > 0 ? count($flagReasons) . ' ' . \Illuminate\Support\Str::plural('indicator', count($flagReasons)) . ' detected' : 'Review indicators detected' }}
                                    </span>
                                @else
                                    <span class="text-xs sm:text-sm font-medium text-success-foreground">
                                        All responses verified with normal pacing, variety, and question consistency.
                                    </span>
                                @endif
                            </div>
                            <a href="{{ route('staff.inventory.show', $latestSubmission->id) }}" class="btn-primary text-xs sm:text-sm min-h-[38px] px-3.5 py-1.5 inline-flex items-center gap-1.5 shrink-0">
                                <span>Open Verification View</span>
                                <x-icon name="arrow-right" class="w-3.5 h-3.5" />
                            </a>
                        </div>

                        @if($isForReview && !empty($flagReasons))
                            <div class="bg-surface rounded-token-md border border-warning-border p-3 space-y-2">
                                <ul class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-2 text-xs sm:text-sm text-warning-foreground">
                                    @foreach($flagReasons as $rIdx => $reason)
                                        <li x-show="showAllReasons || {{ $rIdx }} < 4" class="flex items-start gap-2 bg-warning-subtle/60 px-2.5 py-1.5 rounded-token-sm border border-warning-border">
                                            <span class="w-1.5 h-1.5 rounded-full bg-warning mt-2 shrink-0"></span>
                                            <span class="leading-snug">{{ $reason }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                                @if(count($flagReasons) > 4)
                                    <button type="button" @click="showAllReasons = !showAllReasons" class="text-xs font-semibold text-warning-foreground hover:underline pt-0.5 cursor-pointer">
                                        <span x-text="showAllReasons ? 'Show fewer indicators' : 'Show all {{ count($flagReasons) }} indicators'"></span>
                                    </button>
                                @endif
                            </div>
                        @endif
                    </div>

                    @include('staff.partials._questionnaire_responses_viewer', [
                        'submission' => $latestSubmission,
                        'responsesByCategory' => $responsesByCategory,
                        'inventoryConfig' => $inventoryConfig,
                        'flaggedCategoriesSet' => $flaggedStudentCats,
                        'initialSection' => $responsesByCategory->keys()->first(),
                        'headingTitle' => 'Student Questionnaire Responses',
                        'headingSubtitle' => 'Academic Year: ' . $latestSubmission->academic_year . ' • Submitted: ' . ($latestSubmission->submitted_at ? $latestSubmission->submitted_at->format('M d, Y h:i A') : 'Incomplete'),
                        'viewerId' => 'profile-responses',
                        'compactHeader' => true,
                    ])
                </div>
            @else
                <div class="bg-surface shadow-2xs rounded-token-lg border border-border p-12 text-center">
                    <div class="w-12 h-12 rounded-token-lg bg-surface-subtle text-muted-foreground flex items-center justify-center mx-auto mb-3 border border-border">
                        <x-icon name="clipboard-document-check" class="w-6 h-6" />
                    </div>
                    <p class="font-semibold text-foreground text-sm">No questionnaire responses recorded</p>
                    <p class="text-xs text-muted-foreground mt-1">Responses will appear here after the student completes their inventory.</p>
                </div>
            @endif
        </div>

        <!-- Tab 3: Assessment History -->
        <div role="tabpanel" aria-labelledby="student-tab-history" x-show="activeTab === 'history'" x-cloak>
            <div class="bg-surface shadow-2xs rounded-token-lg border border-border overflow-hidden">
                <div class="px-5 py-3.5 border-b border-border bg-surface-subtle/60">
                    <h3 class="font-heading text-base font-bold text-foreground">Assessment History</h3>
                </div>
                @if($student->inventorySubmissions->isEmpty())
                    <div class="p-12 text-center">
                        <div class="w-12 h-12 rounded-token-lg bg-surface-subtle text-muted-foreground flex items-center justify-center mx-auto mb-3 border border-border">
                            <x-icon name="clock" class="w-6 h-6" />
                        </div>
                        <p class="font-semibold text-foreground text-sm">No past assessments found</p>
                        <p class="text-xs text-muted-foreground mt-1">Previous academic year submissions will be listed here.</p>
                    </div>
                @else
                    <ul class="divide-y divide-border">
                        @foreach($student->inventorySubmissions as $submission)
                            <li class="hover:bg-surface-subtle/50 transition-colors">
                                <a href="{{ route('staff.inventory.show', $submission->id) }}" class="flex items-center justify-between gap-4 p-5 sm:p-6 group">
                                    <div class="space-y-1.5">
                                        <h4 class="font-heading text-base font-bold text-foreground group-hover:text-primary transition-colors">Academic Year: {{ $submission->academic_year }}</h4>
                                        <p class="text-xs sm:text-sm text-muted-foreground">Submitted on {{ $submission->submitted_at ? $submission->submitted_at->format('F j, Y \a\t g:i A') : 'Incomplete' }}</p>

                                        <div>
                                            @if($submission->flags->count() > 0)
                                                <x-badge variant="danger" icon="exclamation-triangle">{{ $submission->flags->count() }} Flags</x-badge>
                                            @else
                                                <x-badge variant="success" icon="check">Normal</x-badge>
                                            @endif
                                        </div>
                                    </div>
                                    <span class="text-primary group-hover:translate-x-1 transition-transform shrink-0">
                                        <x-icon name="chevron-right" class="w-5 h-5" />
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
</x-staff-layout>
