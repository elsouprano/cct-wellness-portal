@section('title', "Historical Submission — A.Y. {$academic_year->label}")
<x-staff-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-heading text-xl font-bold text-foreground leading-tight">
                        Historical Submission (A.Y. {{ $academic_year->label }})
                    </h2>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 border border-amber-200">
                        Read-Only Historical Record
                    </span>
                </div>
                <p class="text-xs text-foreground/60 mt-1">
                    Stored snapshot from A.Y. {{ $submission->academic_year }}. Viewing this record does not modify scores, answers, or academic-year state.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <a href="{{ route('institution.academic-years.records', $academic_year->id) }}" class="btn-secondary text-xs min-h-[40px] py-2 px-3.5 inline-flex items-center gap-1.5">
                    Back to A.Y. {{ $academic_year->label }} Records
                </a>
                @if($submission->submitted_at)
                    <a href="{{ route('staff.inventory.export', $submission->id) }}"
                       data-confirm-password
                       data-confirm-action="inventory.export_pdf"
                       data-confirm-title="Export Historical Inventory PDF"
                       data-confirm-message="Enter your current password to download this historical student inventory PDF."
                       target="_blank"
                       class="btn-primary text-xs min-h-[40px] py-2 px-3.5 inline-flex items-center gap-1.5">
                        Export PDF
                    </a>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-6xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <!-- Student & Submission Snapshot -->
            <div class="bg-white rounded-2xl border border-border p-5 shadow-xs grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Student</p>
                    <p class="font-bold text-foreground mt-0.5">
                        {{ $submission->user ? trim("{$submission->user->last_name}, {$submission->user->first_name} {$submission->user->middle_initial}") : 'Unknown Student' }}
                    </p>
                    <p class="text-xs text-muted-foreground font-mono">{{ $submission->user?->student_id ?? 'N/A' }}</p>
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Program &amp; Section</p>
                    <p class="font-bold text-foreground mt-0.5">
                        {{ $submission->user?->structuredProgram?->code ?? $submission->user?->program ?? 'N/A' }}
                        @if($submission->user?->section)
                            {{ $submission->user->section }}
                        @elseif($submission->user?->is_irregular)
                            <span class="text-muted-foreground font-normal">(Irregular)</span>
                        @endif
                    </p>
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Historical Form Year</p>
                    <p class="font-bold text-primary mt-0.5">
                        {{ $submission->year_level ? "{$submission->year_level} Year Form" : 'Not recorded (Legacy)' }}
                    </p>
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Status &amp; Quality</p>
                    <p class="font-bold text-foreground mt-0.5">
                        {{ $submission->submitted_at ? 'Submitted ' . $submission->submitted_at->format('M d, Y h:i A') : 'Unfinished Draft' }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        @php
                            $histQuality = $submission->qualityAssessment?->classification ?? $submission->quality_classification;
                            $histQualityLabel = match ($histQuality) {
                                'FOR REVIEW' => 'Needs Quality Review',
                                'ACCEPTABLE' => 'No Quality Flags Detected',
                                default => 'Not assessed',
                            };
                        @endphp
                        Quality: {{ $histQualityLabel }}
                    </p>
                </div>
            </div>

            <!-- Historical Scores -->
            <div class="bg-white rounded-2xl border border-border p-5 shadow-xs space-y-3">
                <h3 class="font-heading text-base font-bold text-foreground">Stored Inventory Scores</h3>
                @if($submission->scores->isEmpty())
                    <p class="text-sm text-muted-foreground">No stored scores recorded for this submission.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-border text-sm">
                            <thead class="bg-muted/40 text-xs font-semibold uppercase tracking-wider text-foreground/70">
                                <tr>
                                    <th class="px-4 py-2 text-left">Category</th>
                                    <th class="px-4 py-2 text-left">Subscale</th>
                                    <th class="px-4 py-2 text-left">Raw Score</th>
                                    <th class="px-4 py-2 text-left">Scaled Score</th>
                                    <th class="px-4 py-2 text-left">Interpretation</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                @foreach($submission->scores as $score)
                                    <tr>
                                        <td class="px-4 py-2 font-medium">{{ $score->category_name }}</td>
                                        <td class="px-4 py-2">{{ $score->subscale_name ?? 'Overall' }}</td>
                                        <td class="px-4 py-2 tabular-nums">{{ $score->raw_score }}</td>
                                        <td class="px-4 py-2 tabular-nums">{{ $score->scaled_score ?? '—' }}</td>
                                        <td class="px-4 py-2">{{ $score->severity_label ?? $score->interpretation_label ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <!-- Historical Student Information Sheet -->
            <div class="bg-white rounded-2xl border border-border p-5 shadow-xs space-y-3">
                <h3 class="font-heading text-base font-bold text-foreground">Student Information Sheet (A.Y. {{ $submission->academic_year }})</h3>
                @if($studentInfoSheet && is_array($studentInfoSheet->data) && !empty($studentInfoSheet->data))
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 text-xs">
                        @foreach($studentInfoSheet->data as $key => $val)
                            <div class="p-2.5 rounded-lg bg-muted/20 border border-border/60">
                                <span class="block text-muted-foreground font-semibold uppercase">{{ str_replace('_', ' ', $key) }}</span>
                                <span class="block text-foreground font-medium mt-0.5 break-words">
                                    {{ is_array($val) ? implode(', ', $val) : ($val !== '' && $val !== null ? $val : '—') }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-sm text-muted-foreground">No Student Information Sheet recorded for this academic year.</p>
                @endif
            </div>

            <!-- Historical Responses -->
            <div class="bg-white rounded-2xl border border-border p-5 shadow-xs space-y-4">
                <h3 class="font-heading text-base font-bold text-foreground">Stored Inventory Responses</h3>
                @if($responsesByCategory->isEmpty())
                    <p class="text-sm text-muted-foreground">No responses recorded for this submission.</p>
                @else
                    @foreach($responsesByCategory as $categoryName => $items)
                        <div class="border border-border rounded-xl overflow-hidden">
                            <div class="px-4 py-2.5 bg-muted/40 font-semibold text-sm text-foreground">
                                {{ $categoryName }}
                            </div>
                            <div class="divide-y divide-border">
                                @foreach($items as $resp)
                                    @php
                                        $resolvedPrompt = $resp->resolvePrompt($resp->questionItem?->prompt, "Item #{$resp->item_number}");
                                    @endphp
                                    <div class="px-4 py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-sm">
                                        <span class="text-foreground/85">
                                            {{ $resp->item_number }}. {{ $resolvedPrompt['prompt'] }}
                                            @if($resolvedPrompt['is_reconstructed'])
                                                <span class="ml-1.5 inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200" title="Legacy response recorded before question-prompt snapshots; wording shown is reconstructed from the Question Library.">
                                                    Reconstructed from Question Library
                                                </span>
                                            @endif
                                        </span>
                                        <span class="font-semibold text-foreground shrink-0">
                                            {{ $resp->response_value }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>
    </div>
</x-staff-layout>
