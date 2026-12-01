@section('title', 'Flagged Responses')
<x-staff-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="font-heading font-bold text-xl lg:text-2xl text-foreground leading-tight">
                    Flagged Responses
                </h1>
                <p class="text-xs text-muted-foreground mt-0.5">
                    One consolidated record per flagged student submission, showing every flagged instrument section.
                </p>
            </div>
            <div class="text-xs text-muted-foreground bg-surface px-3 py-1.5 rounded-token-md border border-border shadow-2xs shrink-0">
                Academic Year: <span class="font-bold text-foreground">{{ $academicYear ?? 'Current' }}</span>
            </div>
        </div>
    </x-slot>

    <div class="space-y-6">

        @if(session('status'))
            <div class="bg-success-subtle border border-success-border p-4 rounded-token-lg text-success-foreground text-sm font-medium shadow-2xs flex items-center gap-2.5">
                <x-icon name="check-circle" class="w-4 h-4 text-success shrink-0" />
                <span>{{ session('status') }}</span>
            </div>
        @endif

        <!-- Summary Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="bg-surface p-5 rounded-token-lg border border-border shadow-2xs">
                <div class="text-xs font-semibold text-muted-foreground uppercase tracking-wide">Flagged Submissions</div>
                <div class="text-2xl font-heading font-bold text-primary mt-1 tabular-nums">{{ $totalFlagsCount }}</div>
                <div class="text-xs text-muted-foreground mt-1">Under assigned schools</div>
            </div>

            <div class="bg-surface p-5 rounded-token-lg border border-border shadow-2xs">
                <div class="text-xs font-semibold text-destructive uppercase tracking-wide">Awaiting Review</div>
                <div class="text-2xl font-heading font-bold text-destructive mt-1 tabular-nums">{{ $unreviewedCount }}</div>
                <div class="text-xs text-muted-foreground mt-1">Submissions awaiting counselor review</div>
            </div>

            <div class="bg-surface p-5 rounded-token-lg border border-border shadow-2xs">
                <div class="text-xs font-semibold text-success-foreground uppercase tracking-wide">Reviewed</div>
                <div class="text-2xl font-heading font-bold text-success-foreground mt-1 tabular-nums">{{ $reviewedCount }}</div>
                <div class="text-xs text-muted-foreground mt-1">Verified by guidance staff</div>
            </div>
        </div>

        <!-- Filter Controls -->
        <div class="bg-surface p-4 sm:p-5 rounded-token-lg border border-border shadow-2xs">
            <form method="GET" action="{{ route('staff.flags.index') }}" class="space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-border pb-4">
                    <!-- Status Filter Tabs -->
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('staff.flags.index', array_merge(request()->except('page'), ['status' => 'unreviewed'])) }}" 
                           class="min-h-[38px] inline-flex items-center px-3.5 py-1.5 rounded-token-md text-xs font-bold transition-colors {{ $status === 'unreviewed' ? 'bg-destructive text-white shadow-2xs' : 'bg-muted text-muted-foreground hover:bg-muted/80' }}">
                            Unreviewed ({{ $unreviewedCount }})
                        </a>
                        <a href="{{ route('staff.flags.index', array_merge(request()->except('page'), ['status' => 'reviewed'])) }}" 
                           class="min-h-[38px] inline-flex items-center px-3.5 py-1.5 rounded-token-md text-xs font-bold transition-colors {{ $status === 'reviewed' ? 'bg-success text-white shadow-2xs' : 'bg-muted text-muted-foreground hover:bg-muted/80' }}">
                            Reviewed ({{ $reviewedCount }})
                        </a>
                        <a href="{{ route('staff.flags.index', array_merge(request()->except('page'), ['status' => 'all'])) }}" 
                           class="min-h-[38px] inline-flex items-center px-3.5 py-1.5 rounded-token-md text-xs font-bold transition-colors {{ $status === 'all' ? 'bg-primary text-white shadow-2xs' : 'bg-muted text-muted-foreground hover:bg-muted/80' }}">
                            All ({{ $totalFlagsCount }})
                        </a>
                    </div>

                    <input type="hidden" name="status" value="{{ $status }}">

                    <!-- Academic Year Filter -->
                    @if($academicYears->count() > 1)
                        <div class="flex items-center gap-2 text-xs" x-data>
                            <span class="text-muted-foreground font-medium">AY:</span>
                            <select name="academic_year" @change="$el.form.submit()" class="input-field rounded-token-md text-xs py-1.5 pl-3 pr-8">
                                @foreach($academicYears as $ay)
                                    <option value="{{ $ay }}" {{ $academicYear === $ay ? 'selected' : '' }}>{{ $ay }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 pt-1">
                    <div class="sm:col-span-4">
                        <label class="block text-xs font-medium text-muted-foreground mb-1">Search Student</label>
                        <input type="text" name="search" value="{{ $search }}" placeholder="Search name, ID, or email..." class="input-field w-full text-xs py-2 px-3">
                    </div>

                    <div class="sm:col-span-4">
                        <label class="block text-xs font-medium text-muted-foreground mb-1">Flag Type</label>
                        <select name="flag_type" class="input-field w-full text-xs py-2 px-3">
                            <option value="all" {{ $flagType === 'all' || !$flagType ? 'selected' : '' }}>All Flag Types</option>
                            <option value="speed" {{ $flagType === 'speed' ? 'selected' : '' }}>Fast Completion (Speed)</option>
                            <option value="straight_line" {{ $flagType === 'straight_line' ? 'selected' : '' }}>Repetitive Answers (Straightlining)</option>
                            <option value="contradiction" {{ $flagType === 'contradiction' ? 'selected' : '' }}>Contradictory Answers</option>
                            <option value="dass21_severe" {{ $flagType === 'dass21_severe' ? 'selected' : '' }}>DASS-21 Severe / Extreme</option>
                        </select>
                    </div>

                    <div class="sm:col-span-4 flex items-end gap-2">
                        <button type="submit" class="btn-primary text-xs min-h-[40px] py-2 px-4">
                            Filter
                        </button>
                        @if($search || ($flagType && $flagType !== 'all') || $status !== 'unreviewed')
                            <a href="{{ route('staff.flags.index') }}" class="btn-secondary text-xs min-h-[40px] py-2 px-3">
                                Reset
                            </a>
                        @endif
                    </div>
                </div>
            </form>
        </div>

        <!-- Consolidated Flagged Submissions Table (1 Row Per Student Submission) -->
        <x-data-table
            caption="Flagged student inventory submissions"
            :stack-mobile="true"
        >
            <thead class="bg-surface-subtle text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                <tr>
                    <th scope="col" class="px-6 py-3.5">Student</th>
                    <th scope="col" class="px-6 py-3.5">Submitted</th>
                    <th scope="col" class="px-6 py-3.5">Flagged Reasons &amp; Sections</th>
                    <th scope="col" class="px-6 py-3.5">Review Status</th>
                    <th scope="col" class="px-6 py-3.5 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border text-sm bg-surface">
                @forelse($flaggedSubmissions as $sub)
                    @php
                        $student = $sub->user;
                        $flags = $sub->flags;
                        $grouped = $flags->toBase()->groupBy('flag_type');
                        $totalFlags = (int) ($sub->flags_count ?? $flags->count());
                        $unreviewedInSub = (int) ($sub->unreviewed_flags_count ?? $flags->where('is_reviewed', false)->count());
                        $reviewedInSub = max(0, $totalFlags - $unreviewedInSub);
                        $allReviewed = $totalFlags > 0 && $unreviewedInSub === 0;
                        $latestReviewedFlag = $flags->where('is_reviewed', true)->sortByDesc('reviewed_at')->first();
                        $existingNotes = $flags->pluck('reviewer_notes')->filter()->first();
                    @endphp
                    <tr class="hover:bg-muted/25 transition-colors">
                        <td data-label="Student" class="px-6 py-4 lg:whitespace-nowrap align-top">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-9 h-9 rounded-full overflow-hidden shrink-0 border border-border bg-surface">
                                    <img src="{{ $student?->avatar_url }}" alt="Avatar" width="36" height="36" loading="lazy" decoding="async" class="w-full h-full object-cover">
                                </div>
                                <div class="min-w-0">
                                    <a href="{{ $student ? route('staff.students.show', $student) : '#' }}" class="font-bold text-foreground hover:text-primary transition-colors break-words">
                                        {{ $student?->last_name ?? 'Unknown' }}, {{ $student?->first_name ?? 'Student' }}
                                    </a>
                                    <div class="text-xs text-muted-foreground tabular-nums mt-0.5">
                                        {{ $student?->student_id ? 'ID: ' . $student->student_id . ' • ' : '' }}
                                        {{ $student?->structuredProgram?->code ?? $student?->program ?? 'N/A' }}
                                        ({{ $student?->year_level ?? 'N/A' }})
                                    </div>
                                </div>
                            </div>
                        </td>

                        <td data-label="Submitted" class="px-6 py-4 lg:whitespace-nowrap text-xs text-muted-foreground tabular-nums align-top">
                            {{ $sub->submitted_at ? $sub->submitted_at->format('M d, Y h:i A') : 'Incomplete' }}
                        </td>

                        <td data-label="Flagged Sections" class="px-6 py-4 align-top">
                            <div class="space-y-2.5 text-xs">
                                @if($grouped->has('speed'))
                                    @php $speedFlag = $grouped->get('speed')->first(); @endphp
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-token-sm font-semibold bg-destructive-subtle text-destructive-foreground border border-destructive-border">
                                            <x-icon name="bolt" class="w-3.5 h-3.5" />
                                            Fast Completion ({{ $speedFlag?->details['avg_seconds_per_item'] ?? 'N/A' }}s/item)
                                        </span>
                                    </div>
                                @endif

                                @if($grouped->has('straight_line'))
                                    @php
                                        $slFlags = $grouped->get('straight_line')->values();
                                        $slCats = $slFlags->pluck('category')->filter()->unique()->values();
                                        $inlineCats = $slCats->take(4);
                                        $extraCats = $slCats->slice(4);
                                    @endphp
                                    <div class="space-y-1">
                                        <div class="inline-flex items-center gap-1.5 text-warning-foreground font-semibold">
                                            <x-icon name="bars-3-bottom-left" class="w-3.5 h-3.5 shrink-0" />
                                            <span>Repetitive Answers ({{ $slCats->count() ?: $slFlags->count() }} {{ \Illuminate\Support\Str::plural('section', $slCats->count() ?: $slFlags->count()) }})</span>
                                        </div>
                                        @if($slCats->isNotEmpty())
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                @foreach($inlineCats as $catCode)
                                                    <a href="{{ route('staff.inventory.show', ['submission' => $sub, 'tab' => 'responses', 'section' => $catCode]) }}"
                                                       title="Inspect {{ \App\Support\InstrumentLabel::for($catCode) }} responses"
                                                       class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-warning-subtle/70 hover:bg-warning-subtle text-warning-foreground border border-warning-border text-[11px] font-semibold transition-colors">
                                                        {{ \App\Support\InstrumentLabel::short($catCode) }}
                                                    </a>
                                                @endforeach
                                                @if($extraCats->isNotEmpty())
                                                    <details class="inline-block align-middle">
                                                        <summary class="list-none cursor-pointer inline-flex items-center px-2 py-0.5 rounded-md bg-muted hover:bg-muted/80 text-foreground/75 border border-border text-[11px] font-semibold">
                                                            +{{ $extraCats->count() }} more
                                                        </summary>
                                                        <div class="mt-1.5 flex flex-wrap gap-1.5">
                                                            @foreach($extraCats as $catCode)
                                                                <a href="{{ route('staff.inventory.show', ['submission' => $sub, 'tab' => 'responses', 'section' => $catCode]) }}"
                                                                   title="Inspect {{ \App\Support\InstrumentLabel::for($catCode) }} responses"
                                                                   class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-warning-subtle/70 hover:bg-warning-subtle text-warning-foreground border border-warning-border text-[11px] font-semibold transition-colors">
                                                                    {{ \App\Support\InstrumentLabel::short($catCode) }}
                                                                </a>
                                                            @endforeach
                                                        </div>
                                                    </details>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                @endif

                                @if($grouped->has('contradiction'))
                                    @php $cdFlags = $grouped->get('contradiction')->values(); @endphp
                                    <div class="space-y-1">
                                        <div class="inline-flex items-center gap-1.5 text-foreground font-semibold">
                                            <x-icon name="arrows-right-left" class="w-3.5 h-3.5 shrink-0 text-warning-foreground" />
                                            <span>Inconsistent Answers ({{ $cdFlags->count() }} {{ \Illuminate\Support\Str::plural('pair', $cdFlags->count()) }})</span>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            @foreach($cdFlags->take(4) as $cdFlag)
                                                @php
                                                    $catCode = $cdFlag->category;
                                                    $itemA = $cdFlag->details['item_a']['item_number'] ?? null;
                                                    $itemB = $cdFlag->details['item_b']['item_number'] ?? null;
                                                    $pairText = ($itemA && $itemB) ? " Q{$itemA}/Q{$itemB}" : '';
                                                @endphp
                                                <a href="{{ $catCode ? route('staff.inventory.show', ['submission' => $sub, 'tab' => 'responses', 'section' => $catCode]) : route('staff.inventory.show', $sub) }}"
                                                   title="{{ $cdFlag->readable_description }}"
                                                   class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-muted hover:bg-primary/10 hover:text-primary text-foreground border border-border text-[11px] font-semibold transition-colors">
                                                    {{ $catCode ? \App\Support\InstrumentLabel::short($catCode) : 'Pair' }}{{ $pairText }}
                                                </a>
                                            @endforeach
                                            @if($cdFlags->count() > 4)
                                                <details class="inline-block align-middle">
                                                    <summary class="list-none cursor-pointer inline-flex items-center px-2 py-0.5 rounded-md bg-muted hover:bg-muted/80 text-foreground/75 border border-border text-[11px] font-semibold">
                                                        +{{ $cdFlags->count() - 4 }} more
                                                    </summary>
                                                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                                                        @foreach($cdFlags->slice(4) as $cdFlag)
                                                            @php
                                                                $catCode = $cdFlag->category;
                                                                $itemA = $cdFlag->details['item_a']['item_number'] ?? null;
                                                                $itemB = $cdFlag->details['item_b']['item_number'] ?? null;
                                                                $pairText = ($itemA && $itemB) ? " Q{$itemA}/Q{$itemB}" : '';
                                                            @endphp
                                                            <a href="{{ $catCode ? route('staff.inventory.show', ['submission' => $sub, 'tab' => 'responses', 'section' => $catCode]) : route('staff.inventory.show', $sub) }}"
                                                               title="{{ $cdFlag->readable_description }}"
                                                               class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-muted hover:bg-primary/10 hover:text-primary text-foreground border border-border text-[11px] font-semibold transition-colors">
                                                                {{ $catCode ? \App\Support\InstrumentLabel::short($catCode) : 'Pair' }}{{ $pairText }}
                                                            </a>
                                                        @endforeach
                                                    </div>
                                                </details>
                                            @endif
                                        </div>
                                    </div>
                                @endif

                                @foreach($grouped->except(['speed', 'straight_line', 'contradiction']) as $otherType => $otherFlags)
                                    @foreach($otherFlags as $otherFlag)
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-token-sm font-semibold bg-warning-subtle text-warning-foreground border border-warning-border">
                                            {{ $otherFlag->readable_description }}
                                        </span>
                                    @endforeach
                                @endforeach
                            </div>
                        </td>

                        <td data-label="Review Status" class="px-6 py-4 lg:whitespace-nowrap align-top">
                            @if($allReviewed)
                                <div>
                                    <x-badge variant="success" icon="check">Reviewed</x-badge>
                                    @if($latestReviewedFlag)
                                        <div class="text-[11px] text-muted-foreground mt-1">
                                            By {{ $latestReviewedFlag->reviewer?->first_name ?? 'Staff' }} on {{ $latestReviewedFlag->reviewed_at?->format('M d') }}
                                        </div>
                                    @endif
                                    @if($existingNotes)
                                        <div class="text-[11px] text-muted-foreground mt-0.5 max-w-[180px] truncate" title="{{ $existingNotes }}">
                                            Note: {{ $existingNotes }}
                                        </div>
                                    @endif
                                </div>
                            @elseif($reviewedInSub > 0)
                                <div>
                                    <x-badge variant="warning" icon="clock">Partial ({{ $reviewedInSub }}/{{ $totalFlags }})</x-badge>
                                    <div class="text-[11px] text-muted-foreground mt-1">{{ $unreviewedInSub }} remaining</div>
                                </div>
                            @else
                                <div>
                                    <x-badge variant="danger" icon="exclamation-triangle">Unreviewed</x-badge>
                                    <div class="text-[11px] text-muted-foreground mt-1">{{ $totalFlags }} {{ \Illuminate\Support\Str::plural('indicator', $totalFlags) }}</div>
                                </div>
                            @endif
                        </td>

                        <td data-label="Actions" class="px-6 py-4 lg:whitespace-nowrap text-right text-xs align-top">
                            <div class="flex flex-wrap items-center justify-end gap-2" x-data="{ showReviewModal: false }">
                                <a href="{{ route('staff.inventory.show', $sub) }}" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-token-md bg-primary-subtle text-primary hover:bg-primary/15 font-semibold transition-colors">
                                    <span>Inspect</span>
                                    <x-icon name="arrow-right" class="w-3.5 h-3.5" />
                                </a>

                                <button type="button" @click="showReviewModal = true" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-token-md border border-border bg-surface hover:bg-muted font-medium transition-colors text-foreground cursor-pointer">
                                    {{ $allReviewed ? 'Unmark' : 'Review' }}
                                </button>

                                <!-- Consolidated Submission Review Modal -->
                                <div x-show="showReviewModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-foreground/50" @click.self="showReviewModal = false" @keydown.escape.window="showReviewModal = false">
                                    <div class="bg-surface rounded-token-lg p-6 max-w-md w-full shadow-xl border border-border text-left">
                                        <h3 class="font-heading font-bold text-lg text-foreground mb-2">
                                            {{ $allReviewed ? 'Unmark Submission Flags?' : 'Mark Submission Flags Reviewed' }}
                                        </h3>
                                        <p class="text-xs text-muted-foreground mb-4">
                                            Student: <strong class="text-foreground">{{ $student?->first_name }} {{ $student?->last_name }}</strong>
                                            &bull; {{ $totalFlags }} {{ \Illuminate\Support\Str::plural('indicator', $totalFlags) }} flagged in A.Y. {{ $sub->academic_year }}
                                        </p>

                                        <form method="POST" action="{{ route('staff.flags.review-submission', $sub) }}"
                                              data-confirm="save"
                                              data-confirm-title="{{ $allReviewed ? 'Unmark Flagged Submission' : 'Verify Flagged Submission' }}"
                                              data-confirm-message="{{ $allReviewed ? 'Are you sure you want to reset all flags for this submission back to unreviewed?' : 'Mark all flagged indicators for this student submission as reviewed?' }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="action" value="{{ $allReviewed ? 'unreview' : 'review' }}">

                                            @if(!$allReviewed)
                                                <div class="mb-4">
                                                    <label class="block text-xs font-semibold text-muted-foreground mb-1">Counselor Verification Notes (Optional)</label>
                                                    <textarea name="reviewer_notes" rows="3" placeholder="Add counseling observations, verification outcome, or next steps..." class="input-field w-full text-xs p-3">{{ $existingNotes }}</textarea>
                                                </div>
                                            @else
                                                <p class="text-xs text-warning-foreground bg-warning-subtle p-3 rounded-token-md mb-4 border border-warning-border">
                                                    This will reset the review status for all indicators on this submission to unreviewed.
                                                </p>
                                            @endif

                                            <div class="flex items-center justify-end gap-2 pt-3 border-t border-border">
                                                <button type="button" @click="showReviewModal = false" class="btn-secondary min-h-[38px] px-4 py-2 text-xs">
                                                    Cancel
                                                </button>
                                                <button type="submit" class="min-h-[38px] px-4 py-2 {{ $allReviewed ? 'bg-warning hover:opacity-90' : 'bg-primary hover:bg-primary/90' }} text-white text-xs font-bold rounded-token-md shadow-2xs transition-colors cursor-pointer">
                                                    {{ $allReviewed ? 'Confirm Unmark' : 'Confirm Reviewed' }}
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-6 py-12 text-center text-foreground/50">
                            No flagged submissions match your criteria.
                        </td>
                    </tr>
                @endforelse
            </tbody>
            <x-slot name="footer">
                <x-pagination :paginator="$flaggedSubmissions" label="Flagged submissions pagination" />
            </x-slot>
        </x-data-table>

    </div>
</x-staff-layout>
