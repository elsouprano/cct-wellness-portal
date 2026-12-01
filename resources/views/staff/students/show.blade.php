@section('title')Profile - {{ \Illuminate\Support\Str::limit($student->first_name . ' ' . $student->last_name, 25) }}@endsection
<x-staff-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
                <a href="{{ $backUrl }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted-foreground hover:text-primary transition-colors">
                    <x-icon name="arrow-left" class="w-3.5 h-3.5" />
                    <span>Back to Student Profiles</span>
                </a>
                <h1 class="font-heading font-bold text-xl lg:text-2xl text-foreground leading-tight">
                    {{ __('Student Profile') }}
                </h1>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if($latestSubmission)
                    <a href="{{ route('staff.inventory.export', $latestSubmission) }}" target="_blank" class="btn-primary text-xs min-h-[40px] py-2 px-3.5 inline-flex items-center gap-1.5">
                        <x-icon name="arrow-down-tray" class="w-4 h-4" />
                        <span>Export as PDF</span>
                    </a>
                @endif
                @if(auth()->user()->isAdmin())
                    @if($student->is_active)
                        <form action="{{ route('staff.students.archive', $student) }}" method="POST" class="inline"
                              data-confirm="delete"
                              data-confirm-title="Archive Student"
                              data-confirm-message="Are you sure you want to archive this student? They will be removed from the active student directory."
                              data-confirm-button="Archive Student">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="inline-flex items-center justify-center min-h-[40px] px-3.5 py-2 bg-destructive text-white text-xs font-semibold rounded-token-md shadow-2xs hover:bg-destructive/90 transition-colors cursor-pointer">
                                Archive Student
                            </button>
                        </form>
                    @else
                        <form action="{{ route('staff.students.unarchive', $student) }}" method="POST" class="inline"
                              data-confirm="save"
                              data-confirm-title="Unarchive Student"
                              data-confirm-message="Are you sure you want to unarchive this student and restore them to the active student directory?"
                              data-confirm-button="Unarchive Student">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="inline-flex items-center justify-center min-h-[40px] px-3.5 py-2 bg-success text-white text-xs font-semibold rounded-token-md shadow-2xs hover:opacity-90 transition-colors cursor-pointer">
                                Unarchive Student
                            </button>
                        </form>
                    @endif
                @endif
            </div>
        </div>
    </x-slot>

    <div class="space-y-6">
        @if (session('success'))
            <div class="p-4 rounded-token-lg bg-success-subtle border border-success-border text-success-foreground text-sm font-medium flex items-center gap-2.5 shadow-2xs">
                <x-icon name="check-circle" class="w-4 h-4 text-success shrink-0" />
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if (session('error'))
            <div class="p-4 rounded-token-lg bg-destructive-subtle border border-destructive-border text-destructive-foreground text-sm font-medium flex items-center gap-2.5 shadow-2xs">
                <x-icon name="x-mark" class="w-4 h-4 text-destructive shrink-0" />
                <span>{{ session('error') }}</span>
            </div>
        @endif

        <!-- Student Identity Header Card (Compact 4-Column Grid) -->
        <div class="bg-surface rounded-token-lg shadow-2xs border border-border p-5 sm:p-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-5 border-b border-border">
                <div class="flex items-center gap-4 min-w-0">
                    <div class="w-16 h-16 rounded-full overflow-hidden shrink-0 border border-border bg-surface-subtle shadow-2xs">
                        <img src="{{ $student->avatar_url }}" alt="Avatar" width="64" height="64" loading="lazy" decoding="async" class="w-full h-full object-cover" />
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="text-xl lg:text-2xl font-heading font-bold text-foreground break-words">{{ $student->first_name }} {{ $student->middle_initial }} {{ $student->last_name }}</h2>

                            <x-badge :variant="$student->is_active ? 'success' : 'danger'" :icon="$student->is_active ? 'check-circle' : 'archive-box'">
                                {{ $student->is_active ? 'Active' : 'Archived' }}
                            </x-badge>

                            <x-badge :variant="$student->year_level_confirmed ? 'primary' : 'warning'" :icon="$student->year_level_confirmed ? 'check' : 'clock'">
                                {{ $student->year_level_confirmed ? 'Confirmed' : 'Pending' }}
                            </x-badge>
                        </div>
                        <p class="text-xs text-muted-foreground mt-1 font-mono tabular-nums">ID: {{ $student->student_id ?? 'N/A' }}</p>
                    </div>
                </div>
            </div>

            <!-- 4-Column Identity Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-y-4 gap-x-6 pt-5">
                <div>
                    <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-0.5">Student ID</p>
                    <p class="text-sm font-bold text-foreground font-mono tabular-nums">{{ $student->student_id ?? 'N/A' }}</p>
                </div>
                <div>
                    <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-0.5">Age</p>
                    <p class="text-sm font-bold text-foreground">{{ $student->age !== null ? $student->age . ($student->age === 1 ? ' year old' : ' years old') : 'Not set' }}</p>
                </div>
                <div>
                    <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-0.5">Gender</p>
                    <p class="text-sm font-bold text-foreground">{{ $student->gender ?: 'Not set' }}</p>
                </div>
                <div>
                    <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-0.5">School</p>
                    <p class="text-sm font-bold text-foreground">{{ $student->structuredProgram->department->name ?? 'N/A' }}</p>
                </div>
                <div>
                    <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-0.5">Program</p>
                    <p class="text-sm font-bold text-foreground" title="{{ $student->structuredProgram->name ?? '' }}">
                        {{ $student->structuredProgram->code ?? $student->program ?? 'N/A' }}
                    </p>
                </div>
                <div>
                    <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-0.5">Year Level</p>
                    <p class="text-sm font-bold text-foreground">{{ $student->year_level ? (str_contains(strtolower($student->year_level), 'year') ? $student->year_level : $student->year_level . ' Year') : 'N/A' }}</p>
                </div>
                <div>
                    <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-0.5">Section</p>
                    <p class="text-sm font-bold text-foreground">{{ $student->section ?? 'N/A' }}</p>
                </div>
                <div>
                    <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-0.5">Contact Number</p>
                    <p class="text-sm font-bold text-foreground tabular-nums">{{ $student->contact_number ?? 'N/A' }}</p>
                </div>
                <div>
                    <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-0.5">Email</p>
                    <p class="text-sm font-bold text-foreground truncate" title="{{ $student->email }}">{{ $student->email }}</p>
                </div>
                <div>
                    <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-0.5">Address</p>
                    <p class="text-sm font-bold text-foreground truncate" title="{{ $student->address_line1 }}">{{ $student->address_line1 ?? 'N/A' }}</p>
                </div>
                <div>
                    <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-0.5">Is Paying Student</p>
                    <p class="text-sm font-bold text-foreground">{{ $student->is_paying_student ? 'Yes' : 'No' }}</p>
                </div>
                <div class="sm:col-span-2 lg:col-span-3">
                    <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-0.5">Submission Status</p>
                    @if($latestSubmission)
                        @if($latestSubmission->submitted_at)
                            <p class="text-sm font-bold text-success-foreground">Submitted on {{ $latestSubmission->submitted_at->format('M d, Y h:i A') }} (A.Y. {{ $latestSubmission->academic_year }})</p>
                        @else
                            <p class="text-sm font-bold text-warning-foreground">Incomplete Submission (A.Y. {{ $latestSubmission->academic_year }})</p>
                        @endif
                    @else
                        <p class="text-sm font-bold text-muted-foreground">No submission recorded</p>
                    @endif
                </div>
            </div>
        </div>

        <!-- Tabs Navigation -->
        @php
            $safeStudentTab = in_array(request('tab', 'overview'), ['overview', 'responses', 'history'], true)
                ? request('tab', 'overview')
                : 'overview';
        @endphp
        <div x-data="{ activeTab: @js($safeStudentTab) }">
            <div class="border-b border-border overflow-x-auto overflow-y-hidden">
                <div role="tablist" aria-label="Student profile sections" class="flex items-center gap-6 min-w-max">
                    <button type="button"
                            role="tab"
                            id="student-tab-overview"
                            :aria-selected="(activeTab === 'overview').toString()"
                            @click="activeTab = 'overview'"
                            :class="activeTab === 'overview' ? 'text-primary border-primary' : 'text-muted-foreground border-transparent hover:text-foreground hover:border-border'"
                            class="relative min-h-[44px] py-2.5 px-1 border-b-2 text-sm font-semibold whitespace-nowrap shrink-0 transition-colors cursor-pointer">
                        Overview
                    </button>
                    <button type="button"
                            role="tab"
                            id="student-tab-responses"
                            :aria-selected="(activeTab === 'responses').toString()"
                            @click="activeTab = 'responses'"
                            :class="activeTab === 'responses' ? 'text-primary border-primary' : 'text-muted-foreground border-transparent hover:text-foreground hover:border-border'"
                            class="relative min-h-[44px] py-2.5 px-1 border-b-2 text-sm font-semibold whitespace-nowrap shrink-0 transition-colors cursor-pointer inline-flex items-center gap-2">
                        <span>Questionnaire Responses</span>
                        @if(isset($responsesByCategory) && $responsesByCategory->isNotEmpty())
                            <span class="px-2 py-0.5 rounded-token-sm text-xs font-semibold bg-muted text-muted-foreground tabular-nums">{{ $responsesByCategory->count() }}</span>
                        @endif
                    </button>
                    <button type="button"
                            role="tab"
                            id="student-tab-history"
                            :aria-selected="(activeTab === 'history').toString()"
                            @click="activeTab = 'history'"
                            :class="activeTab === 'history' ? 'text-primary border-primary' : 'text-muted-foreground border-transparent hover:text-foreground hover:border-border'"
                            class="relative min-h-[44px] py-2.5 px-1 border-b-2 text-sm font-semibold whitespace-nowrap shrink-0 transition-colors cursor-pointer inline-flex items-center gap-2">
                        <span>Assessment History</span>
                        <span class="px-2 py-0.5 rounded-token-sm text-xs font-semibold bg-muted text-muted-foreground tabular-nums">{{ $student->inventorySubmissions->count() }}</span>
                    </button>
                </div>
            </div>

            <!-- Tab 1: Overview (Two Columns on xl) -->
            <div role="tabpanel" aria-labelledby="student-tab-overview" x-show="activeTab === 'overview'" x-cloak class="mt-6">
                @if($latestSubmission)
                    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
                        <!-- Left Column: Risk Summary Card -->
                        <div class="xl:col-span-5 bg-surface rounded-token-lg shadow-2xs border border-border overflow-hidden">
                            <div class="px-5 py-4 border-b border-border bg-surface-subtle/60 flex items-center justify-between gap-2">
                                <h3 class="font-heading font-bold text-base text-foreground">Risk Summary</h3>
                                <span class="text-xs text-muted-foreground font-medium">A.Y. {{ $latestSubmission->academic_year }}</span>
                            </div>

                            <div class="p-5 space-y-5">
                                @php
                                    $flagCount = $latestSubmission->flags->count();
                                    $hasFlags = $flagCount > 0;
                                    $overallRisk = $hasFlags ? 'Urgent' : 'Normal';
                                    $flagsGrouped = $latestSubmission->flags->groupBy('flag_type');
                                @endphp

                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-semibold text-muted-foreground uppercase tracking-wider">Overall Risk Level</span>
                                    <x-badge :variant="$hasFlags ? 'danger' : 'success'" :icon="$hasFlags ? 'exclamation-triangle' : 'check-circle'">
                                        {{ $overallRisk }}
                                    </x-badge>
                                </div>

                                @if($hasFlags)
                                    <div class="bg-warning-subtle border border-warning-border rounded-token-md p-3.5 flex items-center justify-between gap-3">
                                        <div class="flex items-center gap-2 text-warning-foreground text-xs font-bold">
                                            <x-icon name="exclamation-triangle" class="w-4 h-4 text-warning shrink-0" />
                                            <span>Requires Review</span>
                                        </div>
                                        <a href="{{ route('staff.inventory.show', $latestSubmission->id) }}" class="btn-primary text-xs min-h-[36px] py-1.5 px-3 shrink-0 inline-flex items-center gap-1">
                                            <span>Review Submission</span>
                                            <x-icon name="arrow-right" class="w-3.5 h-3.5" />
                                        </a>
                                    </div>

                                    <!-- Grouped Flags List -->
                                    <div x-data="{ expanded: false }" class="pt-1 space-y-2.5">
                                        <div class="text-xs font-bold text-muted-foreground uppercase tracking-wider">
                                            Risk Flags Detected ({{ $flagCount }})
                                        </div>
                                        <div class="space-y-2.5">
                                            @php $itemIndex = 0; @endphp
                                            @foreach($flagsGrouped as $flagType => $flags)
                                                <div class="bg-destructive-subtle/80 rounded-token-md p-3 border border-destructive-border">
                                                    <div class="text-xs font-bold text-destructive-foreground mb-1.5">
                                                        {{ \Illuminate\Support\Str::title(str_replace('_', ' ', $flagType)) }} Flags ({{ $flags->count() }})
                                                    </div>
                                                    <ul class="space-y-1.5 text-xs text-destructive-foreground">
                                                        @foreach($flags as $flag)
                                                            @php $itemIndex++; @endphp
                                                            <li class="flex items-start gap-1.5 leading-snug" x-show="expanded || {{ $itemIndex }} <= 5">
                                                                <span class="text-destructive font-bold shrink-0">&bull;</span>
                                                                <span>{{ $flag->readable_description }}</span>
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                </div>
                                            @endforeach
                                        </div>
                                        @if($flagCount > 5)
                                            <div class="text-center pt-1">
                                                <button type="button" @click="expanded = !expanded" class="text-xs font-semibold text-primary hover:underline inline-flex items-center gap-1 cursor-pointer">
                                                    <span x-text="expanded ? 'Show less flags' : 'Show all flags ({{ $flagCount }})'"></span>
                                                </button>
                                            </div>
                                        @endif
                                    </div>
                                @else
                                    <div class="bg-success-subtle border border-success-border rounded-token-md p-3.5 flex items-center gap-2.5 text-xs text-success-foreground">
                                        <x-icon name="check-circle" class="w-4 h-4 text-success shrink-0" />
                                        <span>No specific risk flags detected in the latest assessment.</span>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <!-- Right Column: Counseling Guidance + Grouped Scoring Results -->
                        <div class="xl:col-span-7 space-y-6">
                            @if(isset($counselingGuidance) && !empty($counselingGuidance))
                                <div class="bg-surface rounded-token-lg shadow-2xs border border-border p-5 sm:p-6 space-y-4">
                                    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-border">
                                        <div>
                                            <h3 class="font-heading font-bold text-base sm:text-lg text-foreground">Counseling Interpretation &amp; Recommended Next Steps</h3>
                                            <p class="text-xs text-muted-foreground mt-0.5">What to do for this student based on submitted scores &amp; screening</p>
                                        </div>
                                        <x-badge :variant="$counselingGuidance['badge_variant']">{{ $counselingGuidance['badge_label'] }}</x-badge>
                                    </div>
                                    <div class="space-y-1.5">
                                        <p class="text-sm font-semibold text-foreground">{{ $counselingGuidance['headline'] }}</p>
                                        <p class="text-xs sm:text-sm text-foreground/80 leading-relaxed">{{ $counselingGuidance['summary'] }}</p>
                                    </div>
                                    <ul class="space-y-2 text-xs sm:text-sm text-foreground/85 bg-surface-subtle/50 rounded-token-md p-4 border border-border">
                                        @foreach($counselingGuidance['actions'] as $actionItem)
                                            <li class="flex items-start gap-2.5 leading-snug">
                                                <x-icon name="check-circle" class="w-4 h-4 text-primary shrink-0 mt-0.5" />
                                                <span>{{ $actionItem }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            @include('staff.partials._assessment_scores_summary', [
                                'scores' => $sortedScores,
                                'inventoryConfig' => $inventoryConfig,
                                'title' => 'Latest Scoring Results',
                                'subtitle' => 'Academic Year: ' . $latestSubmission->academic_year,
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

            <!-- Tab 2: Questionnaire Responses (Shared Master-Detail Viewer) -->
            <div role="tabpanel" aria-labelledby="student-tab-responses" x-show="activeTab === 'responses'" x-cloak class="mt-6">
                @if($latestSubmission && isset($responsesByCategory) && $responsesByCategory->isNotEmpty())
                    <div class="space-y-6">
                        @php
                            $qa = $latestSubmission->qualityAssessment;
                            $classification = $latestSubmission->quality_classification ?? ($qa?->classification ?? ($latestSubmission->flags->isNotEmpty() ? 'FOR REVIEW' : 'ACCEPTABLE'));
                            $isForReview = $classification === 'FOR REVIEW';
                            $flagReasons = ($qa && !empty($qa->flag_reasons)) ? array_values($qa->flag_reasons) : [];
                            $flaggedStudentCats = $latestSubmission->flags->pluck('category')->filter()->unique()->flip();
                        @endphp

                        <div x-data="{ showAllReasons: false }" class="rounded-token-lg border {{ $isForReview ? 'bg-warning-subtle/70 border-warning-border' : 'bg-success-subtle/70 border-success-border' }} p-5 shadow-2xs space-y-4">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div class="flex flex-wrap items-center gap-2.5">
                                    <x-badge :variant="$isForReview ? 'warning' : 'success'" :icon="$isForReview ? 'exclamation-triangle' : 'check-circle'">
                                        RESPONSE QUALITY: {{ $isForReview ? 'FOR REVIEW' : 'ACCEPTABLE' }}
                                    </x-badge>
                                    @if($isForReview)
                                        <span class="text-xs font-semibold text-warning-foreground">
                                            {{ count($flagReasons) > 0 ? count($flagReasons) . ' ' . \Illuminate\Support\Str::plural('indicator', count($flagReasons)) . ' detected' : 'Review indicators detected' }}
                                        </span>
                                    @else
                                        <span class="text-xs font-medium text-success-foreground">
                                            All responses verified with normal pacing, variety, and question consistency.
                                        </span>
                                    @endif
                                </div>
                                <a href="{{ route('staff.inventory.show', $latestSubmission->id) }}" class="btn-primary text-xs min-h-[38px] px-3.5 py-2 inline-flex items-center gap-1.5 shrink-0">
                                    <span>Open Verification View</span>
                                    <x-icon name="arrow-right" class="w-3.5 h-3.5" />
                                </a>
                            </div>

                            @if($isForReview)
                                @if(!empty($flagReasons))
                                    <div class="bg-surface rounded-token-md border border-warning-border p-3.5 space-y-2">
                                        <ul class="grid grid-cols-1 md:grid-cols-2 gap-2 text-xs text-warning-foreground">
                                            @foreach($flagReasons as $rIdx => $reason)
                                                <li x-show="showAllReasons || {{ $rIdx }} < 4" class="flex items-start gap-2 bg-warning-subtle/60 px-3 py-2 rounded-token-sm border border-warning-border">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-warning mt-1.5 shrink-0"></span>
                                                    <span class="leading-snug">{{ $reason }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                        @if(count($flagReasons) > 4)
                                            <button type="button" @click="showAllReasons = !showAllReasons" class="text-xs font-semibold text-warning-foreground hover:underline pt-1 cursor-pointer">
                                                <span x-text="showAllReasons ? 'Show fewer indicators' : 'Show all {{ count($flagReasons) }} indicators'"></span>
                                            </button>
                                        @endif
                                    </div>
                                @else
                                    <p class="text-xs text-warning-foreground">Quality review indicators were detected for this submission. Open Verification View to inspect detailed evidence.</p>
                                @endif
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
            <div role="tabpanel" aria-labelledby="student-tab-history" x-show="activeTab === 'history'" x-cloak class="mt-6">
                <div class="bg-surface shadow-2xs rounded-token-lg border border-border overflow-hidden">
                    <div class="px-6 py-4 border-b border-border bg-surface-subtle/60">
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
    </div>
</x-staff-layout>
