@section('title', 'Year Level Management')
<x-staff-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
            <h2 class="font-heading font-semibold text-xl text-foreground leading-tight">
                {{ __('Year Level Management') }}
            </h2>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('year-levels.audit') }}" class="btn-secondary text-sm px-4 py-2">View Audit Logs</a>
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if ($errors->any())
                <div class="bg-destructive/10 border-l-4 border-destructive p-4 rounded-r-lg">
                    <p class="text-sm text-destructive font-medium">{{ $errors->first() }}</p>
                </div>
            @endif

            <!-- Adjust Student Academic Information Section -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-3xl border border-border">
                <div class="p-4 sm:p-lg border-b border-border bg-muted/30 flex justify-between items-center flex-wrap gap-4">
                    <div>
                        <h3 class="text-lg font-heading font-semibold text-foreground">Adjust Student Academic Information</h3>
                        <p class="text-xs text-foreground/70 mt-1">
                            <strong>Actual Year Level</strong> is the student's current academic year standing. <strong>Inventory Form Year</strong> is the year-level inventory form assigned to the student—advancing an inventory form does not automatically promote a student's actual academic year level.
                        </p>
                    </div>
                    
                    <form method="GET" action="{{ route('year-levels.index') }}" class="flex flex-col sm:flex-row flex-wrap gap-2 w-full lg:w-auto" x-data>
                        <select name="year_level" class="input-field py-1.5 w-full sm:w-auto" @change="$el.form.submit()">
                            <option value="">All Year Levels</option>
                            <option value="1st" {{ request('year_level') === '1st' ? 'selected' : '' }}>1st Year</option>
                            <option value="2nd" {{ request('year_level') === '2nd' ? 'selected' : '' }}>2nd Year</option>
                            <option value="3rd" {{ request('year_level') === '3rd' ? 'selected' : '' }}>3rd Year</option>
                            <option value="4th" {{ request('year_level') === '4th' ? 'selected' : '' }}>4th Year</option>
                            <option value="unconfirmed" {{ request('year_level') === 'unconfirmed' ? 'selected' : '' }}>Unconfirmed Only</option>
                        </select>
                        <input type="text" name="search" placeholder="Search name or section..." value="{{ request('search') }}" class="input-field py-1.5 w-full sm:w-auto">
                        <button type="submit" class="btn-secondary py-1.5 px-3 w-full sm:w-auto justify-center">Filter</button>
                    </form>
                </div>
                
                <div tabindex="0" role="region" aria-label="Student directory" class="data-table-wrapper" data-stack-mobile="true">
                    <table class="min-w-full divide-y divide-border">
                        <caption class="sr-only">Student directory for year level overrides</caption>
                        <thead class="bg-muted/50">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-foreground/70 uppercase">Student Name</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-foreground/70 uppercase">Program/Section</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-foreground/70 uppercase">Actual Year Level</th>
                                <th class="px-6 py-4 text-left text-xs font-semibold text-foreground/70 uppercase">Status</th>
                                @if(auth()->user()->isAdmin())
                                    <th class="px-6 py-4 text-right text-xs font-semibold text-foreground/70 uppercase">Manual Adjustment</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-border">
                            @forelse($students as $student)
                                <tr class="hover:bg-muted/30 transition-colors"
                                    x-data="{
                                        currentLevel: @js($student->year_level ?? 'None'),
                                        selectedLevel: @js($student->year_level ?? '1st'),
                                        section: @js($student->section ?? ''),
                                        sectionMatches: {{ $student->sectionMatchesYearLevel() ? 'true' : 'false' }},
                                        saving: false,
                                        errorMessage: '',
                                        async submitOverride(e) {
                                            if (this.selectedLevel === this.currentLevel) {
                                                return;
                                            }
                                            const form = e.target;
                                            if (form.dataset.confirmed !== 'true') {
                                                window.dispatchEvent(new CustomEvent('open-confirm-modal', {
                                                    detail: {
                                                        form: form,
                                                        type: 'save',
                                                        title: 'Adjust Student Academic Information',
                                                        message: `Are you sure you want to update this student's actual year level to ${this.selectedLevel}?`,
                                                        confirmText: 'Confirm'
                                                    }
                                                }));
                                                return;
                                            }
                                            form.dataset.confirmed = 'false';
                                            window.dispatchEvent(new CustomEvent('close-confirm-modal'));
                                            this.saving = true;
                                            this.errorMessage = '';
                                            try {
                                                const form = e.target;
                                                const metaToken = document.querySelector('meta[name=\'csrf-token\']');
                                                const token = metaToken ? metaToken.getAttribute('content') : '{{ csrf_token() }}';
                                                const res = await fetch(form.action, {
                                                    method: 'POST',
                                                    headers: {
                                                        'Content-Type': 'application/json',
                                                        'Accept': 'application/json',
                                                        'X-CSRF-TOKEN': token
                                                    },
                                                    body: JSON.stringify({ year_level: this.selectedLevel })
                                                });
                                                const data = await res.json();
                                                if (!res.ok) {
                                                    throw new Error(data.message || (data.errors ? Object.values(data.errors).flat().join(', ') : 'Failed to update year level.'));
                                                }
                                                this.currentLevel = data.year_level;
                                                this.selectedLevel = data.year_level;
                                                this.section = data.section;
                                                this.sectionMatches = data.section_matches;
                                                if (window.dispatchEvent) {
                                                    window.dispatchEvent(new CustomEvent('notify', { detail: { type: data.warning ? 'warning' : 'success', message: data.message } }));
                                                }
                                            } catch (err) {
                                                this.errorMessage = err.message || 'Failed to update year level.';
                                                if (window.dispatchEvent) {
                                                    window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: this.errorMessage } }));
                                                }
                                            } finally {
                                                this.saving = false;
                                            }
                                        }
                                    }">
                                    <td data-label="Student Name" class="px-6 py-4 lg:whitespace-nowrap text-sm font-semibold text-foreground">
                                        {{ $student->last_name }}, {{ $student->first_name }} {{ $student->middle_initial }}
                                    </td>
                                    <td data-label="Program / Section" class="px-6 py-4 lg:whitespace-nowrap text-sm text-foreground/80">
                                        <div>
                                            {{ $student->program }}@if($student->section) - <span x-text="section">{{ $student->section }}</span>@elseif($student->is_irregular) <span class="text-muted-foreground">(Irregular)</span>@endif
                                        </div>
                                        <div x-show="!sectionMatches" style="{{ $student->sectionMatchesYearLevel() ? 'display: none;' : '' }}" class="mt-1">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-amber-100 text-amber-800 border border-amber-200">
                                                Section doesn't match year level
                                            </span>
                                        </div>
                                    </td>
                                    <td data-label="Actual Year Level" class="px-6 py-4 lg:whitespace-nowrap text-sm text-foreground font-medium">
                                        <span x-text="currentLevel">{{ $student->year_level ?? 'None' }}</span>
                                        @if($student->inventory_year_level && $student->inventory_year_level !== $student->year_level)
                                            <span class="block text-xs font-normal text-foreground/60">Inventory Form: {{ $student->inventory_year_level }} Year</span>
                                        @endif
                                    </td>
                                    <td data-label="Status" class="px-6 py-4 lg:whitespace-nowrap">
                                        @if($student->year_level_confirmed)
                                            <span class="px-3 py-1 inline-flex text-xs font-semibold rounded-full bg-primary/10 text-primary border border-primary/20">Confirmed</span>
                                        @else
                                            <span class="px-3 py-1 inline-flex text-xs font-semibold rounded-full bg-secondary/10 text-secondary border border-secondary/20">Unconfirmed</span>
                                        @endif
                                    </td>
                                    @if(auth()->user()->isAdmin())
                                    <td data-label="Manual Adjustment" class="px-6 py-4 lg:whitespace-nowrap text-right text-sm">
                                        <form method="POST" action="{{ route('year-levels.override', $student) }}" 
                                              @submit.prevent="submitOverride($event)" 
                                              class="flex flex-wrap items-center justify-end gap-2">
                                            @csrf
                                            <select name="year_level" x-model="selectedLevel" class="input-field py-1.5 text-xs" required :disabled="saving">
                                                <option value="1st">1st</option>
                                                <option value="2nd">2nd</option>
                                                <option value="3rd">3rd</option>
                                                <option value="4th">4th</option>
                                            </select>
                                            <button type="submit" :disabled="saving" class="btn-secondary text-xs px-3 py-1.5 flex items-center gap-1.5 disabled:opacity-50 disabled:cursor-not-allowed">
                                                <svg x-show="saving" style="display: none;" class="animate-spin h-3 w-3 text-foreground" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                                </svg>
                                                <span x-text="saving ? 'Saving...' : 'Set'">Set</span>
                                            </button>
                                        </form>
                                        <div x-show="errorMessage" x-text="errorMessage" class="text-destructive text-[11px] mt-1 text-right" style="display: none;"></div>
                                    </td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ auth()->user()->isAdmin() ? 5 : 4 }}" class="px-6 py-8 text-center text-foreground/50">No students found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-border bg-muted/20">
                    <x-pagination :paginator="$students" label="Year level students pagination" />
                </div>
            </div>
        </div>
    </div>
</x-staff-layout>
