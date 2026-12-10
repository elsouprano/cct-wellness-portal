@section('title', "Historical Records — {$academic_year->label}")
<x-staff-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-heading text-xl font-bold text-foreground leading-tight">
                        Historical Records: A.Y. {{ $academic_year->label }}
                    </h2>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 border border-amber-200">
                        Read-Only Archive View
                    </span>
                    @if($academic_year->isArchived())
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-muted text-foreground/70 border border-border">
                            Archived
                        </span>
                    @endif
                </div>
                <p class="text-xs text-foreground/60 mt-1">
                    Inspecting historical student submissions, scores, and Student Information Sheets without restoring or altering A.Y. {{ $academic_year->label }}.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <a href="{{ route('analytics.index', ['academic_year' => $academic_year->label]) }}" class="btn-secondary text-xs min-h-[40px] py-2 px-3.5 inline-flex items-center gap-1.5">
                    View Historical Analytics
                </a>
                @if(auth()->user()->isAdmin())
                    <a href="{{ route('institution.index', ['archived' => $academic_year->isArchived() ? 1 : 0]) }}" class="btn-secondary text-xs min-h-[40px] py-2 px-3.5 inline-flex items-center gap-1.5">
                        Back to Institution Data
                    </a>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <!-- Summary Banner -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-white rounded-2xl border border-border p-4 shadow-xs">
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Total Records (A.Y. {{ $academic_year->label }})</p>
                    <p class="text-2xl font-bold text-foreground mt-1">{{ (int) ($summaryCounts->total_records ?? 0) }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-border p-4 shadow-xs">
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Completed Submissions</p>
                    <p class="text-2xl font-bold text-primary mt-1">{{ (int) ($summaryCounts->submitted_records ?? 0) }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-border p-4 shadow-xs">
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Unfinished Drafts</p>
                    <p class="text-2xl font-bold text-amber-700 mt-1">{{ (int) ($summaryCounts->draft_records ?? 0) }}</p>
                </div>
            </div>

            <!-- Filters -->
            <div class="bg-white rounded-2xl border border-border p-4 sm:p-5 shadow-xs">
                <form method="GET" action="{{ route('institution.academic-years.records', $academic_year->id) }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div>
                        <label for="hist_search" class="block text-xs font-semibold text-foreground/70 mb-1">Student Name / ID</label>
                        <input id="hist_search" type="text" name="search" value="{{ request('search') }}" placeholder="Search student..." class="input-field w-full text-sm py-2">
                    </div>

                    <div>
                        <label for="hist_department" class="block text-xs font-semibold text-foreground/70 mb-1">School / Department</label>
                        <select id="hist_department" name="department_id" class="input-field w-full text-sm py-2">
                            <option value="">All Schools</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}" @selected((string) request('department_id') === (string) $dept->id)>{{ $dept->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="hist_program" class="block text-xs font-semibold text-foreground/70 mb-1">Program</label>
                        <select id="hist_program" name="program" class="input-field w-full text-sm py-2">
                            <option value="">All Programs</option>
                            @foreach($programs as $prog)
                                <option value="{{ $prog->id }}" @selected((string) request('program') === (string) $prog->id)>{{ $prog->code ? "{$prog->code} — {$prog->name}" : $prog->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="hist_form_year" class="block text-xs font-semibold text-foreground/70 mb-1">Inventory Form Year</label>
                        <select id="hist_form_year" name="form_year_level" class="input-field w-full text-sm py-2">
                            <option value="">All Form Years</option>
                            @foreach(['1st', '2nd', '3rd', '4th'] as $yl)
                                <option value="{{ $yl }}" @selected(request('form_year_level') === $yl)>{{ $yl }} Year Form</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="hist_actual_year" class="block text-xs font-semibold text-foreground/70 mb-1">Student Year Level (Current)</label>
                        <select id="hist_actual_year" name="actual_year_level" class="input-field w-full text-sm py-2">
                            <option value="">All Year Levels</option>
                            @foreach(['1st', '2nd', '3rd', '4th'] as $yl)
                                <option value="{{ $yl }}" @selected(request('actual_year_level') === $yl)>{{ $yl }} Year</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="hist_classification" class="block text-xs font-semibold text-foreground/70 mb-1">Classification</label>
                        <select id="hist_classification" name="classification" class="input-field w-full text-sm py-2">
                            <option value="">All Classifications</option>
                            <option value="regular" @selected(request('classification') === 'regular')>Regular</option>
                            <option value="irregular" @selected(request('classification') === 'irregular')>Irregular</option>
                        </select>
                    </div>

                    <div>
                        <label for="hist_status" class="block text-xs font-semibold text-foreground/70 mb-1">Submission Status</label>
                        <select id="hist_status" name="status" class="input-field w-full text-sm py-2">
                            <option value="">All Statuses</option>
                            <option value="submitted" @selected(request('status') === 'submitted')>Submitted</option>
                            <option value="draft" @selected(request('status') === 'draft')>Draft / Incomplete</option>
                        </select>
                    </div>

                    <div>
                        <label for="hist_category" class="block text-xs font-semibold text-foreground/70 mb-1">Inventory Category</label>
                        <select id="hist_category" name="category" class="input-field w-full text-sm py-2">
                            <option value="">All Categories</option>
                            @foreach($categories as $catName)
                                <option value="{{ $catName }}" @selected(request('category') === $catName)>{{ $catName }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="sm:col-span-2 lg:col-span-4 flex flex-wrap items-center justify-end gap-2 pt-1">
                        <a href="{{ route('institution.academic-years.records', $academic_year->id) }}" class="btn-secondary text-xs px-3.5 py-2">Reset</a>
                        <button type="submit" class="btn-primary text-xs px-4 py-2">Filter Historical Records</button>
                    </div>
                </form>
            </div>

            <!-- Submissions Table -->
            <div class="bg-white rounded-2xl border border-border shadow-xs overflow-hidden">
                @if($submissions->isEmpty())
                    <div class="p-10 text-center text-sm text-foreground/60">
                        No historical inventory records found for A.Y. {{ $academic_year->label }} matching your filters.
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-border text-sm">
                            <thead class="bg-muted/40 text-xs font-semibold uppercase tracking-wider text-foreground/70">
                                <tr>
                                    <th class="px-4 py-3 text-left">Student</th>
                                    <th class="px-4 py-3 text-left">Program</th>
                                    <th class="px-4 py-3 text-left">Form Year</th>
                                    <th class="px-4 py-3 text-left">Classification</th>
                                    <th class="px-4 py-3 text-left">Status</th>
                                    <th class="px-4 py-3 text-left">Quality</th>
                                    <th class="px-4 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                @foreach($submissions as $sub)
                                    <tr class="hover:bg-muted/20">
                                        <td class="px-4 py-3">
                                            <div class="font-semibold text-foreground">
                                                {{ $sub->user ? trim("{$sub->user->last_name}, {$sub->user->first_name}") : 'Unknown Student' }}
                                            </div>
                                            <div class="text-xs text-muted-foreground font-mono">
                                                {{ $sub->user?->student_id ?? 'N/A' }}
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 text-foreground/80">
                                            {{ $sub->user?->structuredProgram?->code ?? $sub->user?->program ?? 'N/A' }}
                                        </td>
                                        <td class="px-4 py-3">
                                            {{ $sub->year_level ? "{$sub->year_level} Year" : 'Not recorded (Legacy)' }}
                                        </td>
                                        <td class="px-4 py-3">
                                            @if($sub->user && $sub->user->is_irregular !== null)
                                                {{ $sub->user->is_irregular ? 'Irregular' : 'Regular' }}
                                            @else
                                                <span class="text-muted-foreground">Not recorded</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3">
                                            @if($sub->submitted_at)
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                    Submitted {{ $sub->submitted_at->format('M d, Y') }}
                                                </span>
                                            @else
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                                                    Draft
                                                </span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-xs">
                                            {{ $sub->qualityAssessment?->classification ?? $sub->quality_classification ?? '—' }}
                                        </td>
                                        <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                                            <a href="{{ route('institution.academic-years.records.show', [$academic_year->id, $sub->id]) }}"
                                               class="text-xs font-semibold text-primary hover:underline">
                                                View Record
                                            </a>
                                            @if($sub->submitted_at)
                                                <a href="{{ route('staff.inventory.export', $sub->id) }}"
                                                   data-confirm-password
                                                   data-confirm-action="inventory.export_pdf"
                                                   data-confirm-title="Export Historical Inventory PDF"
                                                   data-confirm-message="Enter your current password to download this historical student inventory PDF."
                                                   target="_blank"
                                                   class="text-xs font-semibold text-foreground/70 hover:text-primary hover:underline">
                                                    PDF
                                                </a>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="p-4 border-t border-border">
                        {{ $submissions->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-staff-layout>
