@props([
    'scores' => collect(),
    'inventoryConfig' => collect(),
    'title' => 'Assessment Scores & Interpretations',
    'subtitle' => 'Clinical screening interpretations first, followed by grouped instrument totals',
    'headerActionUrl' => null,
    'headerActionLabel' => null,
])

@php
    $scores = collect($scores);

    $interpretedScores = $scores->filter(function ($score) {
        return filled($score->severity_label ?? $score->interpretation_label ?? null);
    })->sortByDesc(function ($score) {
        $label = strtolower((string) ($score->severity_label ?? $score->interpretation_label ?? ''));
        if (str_contains($label, 'extremely') || str_contains($label, 'severe') || str_contains($label, 'high')) {
            return 4;
        }
        if (str_contains($label, 'moderate')) {
            return 3;
        }
        if (str_contains($label, 'mild')) {
            return 2;
        }

        return 1;
    })->values();

    $uninterpretedScores = $scores->reject(function ($score) {
        return filled($score->severity_label ?? $score->interpretation_label ?? null);
    });

    // Exclude redundant DASS-21 null total when DASS-21 subscales are already interpreted in Tier 1
    $hasInterpretedDassSubscales = $interpretedScores->contains(function ($score) {
        return in_array(strtolower((string) $score->category_name), ['dass21', 'dass_21', 'dass-21'], true)
            && filled($score->subscale_name);
    });

    $uninterpretedByCategory = $uninterpretedScores
        ->groupBy('category_name')
        ->filter(function ($group, $catName) use ($hasInterpretedDassSubscales) {
            if ($hasInterpretedDassSubscales && in_array(strtolower((string) $catName), ['dass21', 'dass_21', 'dass-21'], true)) {
                return $group->whereNotNull('subscale_name')->isNotEmpty();
            }

            return true;
        });

    $singleScoreInstruments = $uninterpretedByCategory->filter(fn ($group) => $group->count() === 1);
    $multiScoreInstruments = $uninterpretedByCategory->filter(fn ($group) => $group->count() > 1);
@endphp

<div class="bg-surface rounded-token-lg border border-border p-5 sm:p-6 shadow-2xs space-y-5">
    <!-- Section Header -->
    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-border">
        <div class="min-w-0">
            <h3 class="font-heading font-bold text-base sm:text-lg text-foreground">{{ $title }}</h3>
            @if($subtitle)
                <p class="text-xs text-muted-foreground mt-0.5">{{ $subtitle }}</p>
            @endif
        </div>
        @if($headerActionUrl && $headerActionLabel)
            <a href="{{ $headerActionUrl }}" class="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline shrink-0">
                <span>{{ $headerActionLabel }}</span>
                <x-icon name="arrow-right" class="w-3.5 h-3.5" />
            </a>
        @else
            <x-badge variant="neutral">
                {{ $scores->groupBy('category_name')->count() }} {{ \Illuminate\Support\Str::plural('instrument', $scores->groupBy('category_name')->count()) }}
            </x-badge>
        @endif
    </div>

    @if($scores->isEmpty())
        <div class="py-8 text-center text-xs text-muted-foreground">
            No computed scores available for this submission.
        </div>
    @else
        <!-- Tier 1: Clinical / Interpreted Scales -->
        @if($interpretedScores->isNotEmpty())
            <div class="space-y-2.5">
                <div class="flex items-center justify-between gap-2">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-muted-foreground">
                        Interpreted Clinical &amp; Screening Scales
                    </h4>
                </div>

                <div class="rounded-token-md border border-border overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead class="bg-surface-subtle text-[11px] font-semibold text-muted-foreground uppercase tracking-wider border-b border-border">
                            <tr>
                                <th scope="col" class="px-4 py-2.5">Instrument &amp; Subscale</th>
                                <th scope="col" class="px-3 py-2.5 text-center whitespace-nowrap">Score</th>
                                <th scope="col" class="px-4 py-2.5 text-right whitespace-nowrap">Interpretation</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border bg-surface text-sm">
                            @foreach($interpretedScores as $score)
                                @php
                                    $interp = $score->severity_label ?? $score->interpretation_label;
                                    $lowerInterp = strtolower((string) $interp);
                                    $isSevere = str_contains($lowerInterp, 'severe') || str_contains($lowerInterp, 'high');
                                    $isModerate = str_contains($lowerInterp, 'moderate');
                                    $isMild = str_contains($lowerInterp, 'mild');
                                    $isNormal = str_contains($lowerInterp, 'normal') || str_contains($lowerInterp, 'low');
                                    $isDass = in_array(strtolower((string) $score->category_name), ['dass21', 'dass_21', 'dass-21'], true);
                                @endphp
                                <tr data-category="{{ $score->category_name }}"
                                    data-subscale="{{ $score->subscale_name }}"
                                    class="transition-colors {{ $isSevere ? 'bg-destructive-subtle/45' : ($isModerate ? 'bg-warning-subtle/30' : 'hover:bg-surface-subtle/50') }}">
                                    <td class="px-4 py-3 align-middle">
                                        <div class="font-semibold text-foreground text-xs sm:text-sm leading-snug">
                                            {{ \App\Support\InstrumentLabel::for($score->category_name) }}
                                        </div>
                                        @if($score->subscale_name)
                                            <div class="text-xs text-muted-foreground mt-0.5">
                                                {{ \Illuminate\Support\Str::title(str_replace('_', ' ', $score->subscale_name)) }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-center font-mono text-xs sm:text-sm font-bold text-foreground tabular-nums whitespace-nowrap align-middle">
                                        @if($isDass && $score->subscale_name)
                                            <span>{{ $score->scaled_score ?? $score->raw_score }}</span>
                                            <span class="block text-[10px] font-normal text-muted-foreground">(raw {{ $score->raw_score }})</span>
                                        @else
                                            {{ $score->raw_score ?? $score->score }}
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap align-middle">
                                        @if($isSevere)
                                            <x-badge variant="danger" icon="exclamation-triangle">{{ $interp }}</x-badge>
                                        @elseif($isModerate || $isMild)
                                            <x-badge variant="warning" icon="exclamation-triangle">{{ $interp }}</x-badge>
                                        @elseif($isNormal)
                                            <x-badge variant="success" icon="check">{{ $interp }}</x-badge>
                                        @else
                                            <x-badge variant="info">{{ $interp }}</x-badge>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Tier 2: Grouped Instrument & Subscale Totals (No Repetitive "Recorded" Noise) -->
        @if($uninterpretedByCategory->isNotEmpty())
            <div class="space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-muted-foreground">
                        Instrument &amp; Subscale Totals
                    </h4>
                    <span class="text-[11px] font-medium text-muted-foreground">Raw reference totals</span>
                </div>

                <div class="space-y-3">
                    <!-- Multi-Subscale & Preference Instruments (Grouped 1 Card per Instrument) -->
                    @foreach($multiScoreInstruments as $catName => $catScores)
                        @php
                            $catSlug = str_replace(['-', ' '], '_', strtolower((string) $catName));
                            $totalRow = $catScores->firstWhere('subscale_name', null);
                            $subscaleRows = $catScores->whereNotNull('subscale_name')->values();
                            $isLearningStyle = $catSlug === 'learning_style';
                            $showTotalPill = $totalRow !== null && $catSlug !== 'big_five' && ! $isLearningStyle;
                            $maxLearningScore = $isLearningStyle && $subscaleRows->isNotEmpty()
                                ? $subscaleRows->max(fn ($r) => (float) ($r->raw_score ?? 0))
                                : null;
                            $dominantModalities = $isLearningStyle && $maxLearningScore !== null
                                ? $subscaleRows->filter(fn ($r) => (float) ($r->raw_score ?? 0) === (float) $maxLearningScore)
                                    ->map(fn ($r) => \Illuminate\Support\Str::title(str_replace('_', ' ', (string) $r->subscale_name)))
                                    ->values()
                                : collect();
                        @endphp

                        <div data-category="{{ $catName }}" class="rounded-token-md border border-border bg-surface-subtle/40 p-3.5 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h5 class="text-xs sm:text-sm font-semibold text-foreground leading-snug">
                                    {{ \App\Support\InstrumentLabel::for($catName) }}
                                </h5>
                                @if($isLearningStyle && $dominantModalities->isNotEmpty())
                                    <x-badge variant="primary">
                                        Primary: {{ $dominantModalities->implode(' / ') }}
                                    </x-badge>
                                @elseif($showTotalPill)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-token-sm bg-surface border border-border text-xs font-bold text-foreground font-mono tabular-nums">
                                        <span class="font-sans font-medium text-muted-foreground">Total</span>
                                        {{ $totalRow->raw_score }}
                                    </span>
                                @endif
                            </div>

                            @if($subscaleRows->isNotEmpty())
                                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                                    @foreach($subscaleRows as $subRow)
                                        @php
                                            $isDominant = $isLearningStyle && $maxLearningScore !== null && (float) ($subRow->raw_score ?? 0) === (float) $maxLearningScore;
                                        @endphp
                                        <div data-category="{{ $subRow->category_name }}"
                                             data-subscale="{{ $subRow->subscale_name }}"
                                             class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-token-sm border text-xs {{ $isDominant ? 'bg-primary-subtle border-primary/25 text-primary font-semibold' : 'bg-surface border-border text-foreground' }}">
                                            <span class="truncate">
                                                {{ \Illuminate\Support\Str::title(str_replace('_', ' ', (string) $subRow->subscale_name)) }}
                                            </span>
                                            <span class="font-mono font-bold tabular-nums shrink-0">
                                                {{ $subRow->raw_score ?? $subRow->score }}
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach

                    <!-- Single-Score Instruments (Clean Compact 2-Column Grid) -->
                    @if($singleScoreInstruments->isNotEmpty())
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            @foreach($singleScoreInstruments as $catName => $catScores)
                                @php $single = $catScores->first(); @endphp
                                <div data-category="{{ $single->category_name }}"
                                     data-subscale="{{ $single->subscale_name }}"
                                     class="rounded-token-md border border-border bg-surface-subtle/40 px-3.5 py-2.5 flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="text-xs font-semibold text-foreground leading-snug break-words">
                                            {{ \App\Support\InstrumentLabel::for($single->category_name) }}
                                        </div>
                                        @if($single->subscale_name)
                                            <div class="text-[11px] text-muted-foreground mt-0.5">
                                                {{ \Illuminate\Support\Str::title(str_replace('_', ' ', $single->subscale_name)) }}
                                            </div>
                                        @endif
                                    </div>
                                    <span class="shrink-0 inline-flex items-center px-2.5 py-1 rounded-token-sm bg-surface border border-border font-mono text-xs font-bold text-foreground tabular-nums">
                                        {{ $single->raw_score ?? $single->score }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        @endif
    @endif
</div>
