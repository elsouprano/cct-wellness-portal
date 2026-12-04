@props([
    'scores' => collect(),
    'inventoryConfig' => collect(),
    'title' => 'Assessment Scores & Interpretations',
    'subtitle' => null,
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

    $dassSubscales = $interpretedScores->filter(function ($score) {
        return in_array(strtolower((string) $score->category_name), ['dass21', 'dass_21', 'dass-21'], true)
            && filled($score->subscale_name);
    })->values();

    $otherInterpretedScores = $interpretedScores->reject(function ($score) {
        return in_array(strtolower((string) $score->category_name), ['dass21', 'dass_21', 'dass-21'], true)
            && filled($score->subscale_name);
    })->values();

    $uninterpretedScores = $scores->reject(function ($score) {
        return filled($score->severity_label ?? $score->interpretation_label ?? null);
    });

    $hasInterpretedDassSubscales = $dassSubscales->isNotEmpty();

    $uninterpretedByCategory = $uninterpretedScores
        ->groupBy('category_name')
        ->filter(function ($group, $catName) use ($hasInterpretedDassSubscales) {
            if ($hasInterpretedDassSubscales && in_array(strtolower((string) $catName), ['dass21', 'dass_21', 'dass-21'], true)) {
                return $group->whereNotNull('subscale_name')->isNotEmpty();
            }

            return true;
        });

    $learningStyleCategoryKey = $uninterpretedByCategory->keys()->first(function ($catName) {
        return str_replace(['-', ' '], '_', strtolower((string) $catName)) === 'learning_style';
    });
    $learningStyleScores = $learningStyleCategoryKey ? $uninterpretedByCategory->get($learningStyleCategoryKey) : null;
    $referenceInstruments = $learningStyleCategoryKey
        ? $uninterpretedByCategory->except([$learningStyleCategoryKey])
        : $uninterpretedByCategory;
@endphp

<div class="bg-surface rounded-token-lg border border-border p-5 sm:p-6 shadow-2xs space-y-5">
    <!-- Clean Header -->
    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-border">
        <div class="min-w-0">
            <h3 class="font-heading font-bold text-base sm:text-lg text-foreground">{{ $title }}</h3>
            @if(filled($subtitle))
                <p class="text-xs sm:text-sm text-muted-foreground mt-0.5">{{ $subtitle }}</p>
            @endif
        </div>
        @if($headerActionUrl && $headerActionLabel)
            <a href="{{ $headerActionUrl }}" class="inline-flex items-center gap-1.5 text-xs sm:text-sm font-semibold text-primary hover:underline shrink-0">
                <span>{{ $headerActionLabel }}</span>
                <x-icon name="arrow-right" class="w-4 h-4" />
            </a>
        @endif
    </div>

    @if($scores->isEmpty())
        <div class="py-8 text-center text-sm text-muted-foreground">
            No computed scores available for this submission.
        </div>
    @else
        <!-- Clinical Screening: DASS-21 Subscales Strip -->
        @if($dassSubscales->isNotEmpty())
            <div class="space-y-3">
                <div class="text-sm font-bold text-foreground">
                    {{ \App\Support\InstrumentLabel::for($dassSubscales->first()->category_name) }}
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    @foreach($dassSubscales as $score)
                        @php
                            $interp = $score->severity_label ?? $score->interpretation_label;
                            $lowerInterp = strtolower((string) $interp);
                            $isSevere = str_contains($lowerInterp, 'severe') || str_contains($lowerInterp, 'high');
                            $isModerate = str_contains($lowerInterp, 'moderate');
                            $isMild = str_contains($lowerInterp, 'mild');
                            $isNormal = str_contains($lowerInterp, 'normal') || str_contains($lowerInterp, 'low');

                            $tileTone = $isSevere
                                ? 'bg-destructive-subtle/40 border-destructive-border'
                                : ($isModerate ? 'bg-warning-subtle/35 border-warning-border' : 'bg-surface-subtle/40 border-border');
                        @endphp
                        <div data-category="{{ $score->category_name }}"
                             data-subscale="{{ $score->subscale_name }}"
                             class="rounded-token-md border p-3.5 space-y-2 {{ $tileTone }}">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-semibold text-foreground">
                                    {{ \Illuminate\Support\Str::title(str_replace('_', ' ', (string) $score->subscale_name)) }}
                                </span>
                                @if($isSevere)
                                    <x-badge variant="danger" icon="exclamation-triangle">{{ $interp }}</x-badge>
                                @elseif($isModerate || $isMild)
                                    <x-badge variant="warning" icon="exclamation-triangle">{{ $interp }}</x-badge>
                                @elseif($isNormal)
                                    <x-badge variant="success" icon="check">{{ $interp }}</x-badge>
                                @else
                                    <x-badge variant="info">{{ $interp }}</x-badge>
                                @endif
                            </div>
                            <div class="flex items-baseline gap-2">
                                <span class="text-2xl font-heading font-bold text-foreground tabular-nums">
                                    {{ $score->scaled_score ?? $score->raw_score }}
                                </span>
                                <span class="text-xs text-muted-foreground font-mono tabular-nums">
                                    raw {{ $score->raw_score }}
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Other Interpreted Screening Scales (if custom InterpretationRange exists) -->
        @if($otherInterpretedScores->isNotEmpty())
            <div class="divide-y divide-border border-t border-border">
                @foreach($otherInterpretedScores as $score)
                    @php
                        $interp = $score->severity_label ?? $score->interpretation_label;
                        $lowerInterp = strtolower((string) $interp);
                        $isSevere = str_contains($lowerInterp, 'severe') || str_contains($lowerInterp, 'high');
                        $isModerate = str_contains($lowerInterp, 'moderate');
                        $isMild = str_contains($lowerInterp, 'mild');
                        $isNormal = str_contains($lowerInterp, 'normal') || str_contains($lowerInterp, 'low');
                    @endphp
                    <div data-category="{{ $score->category_name }}"
                         data-subscale="{{ $score->subscale_name }}"
                         class="py-3 flex flex-wrap items-center justify-between gap-3">
                        <div class="min-w-0">
                            <span class="text-sm font-semibold text-foreground">{{ \App\Support\InstrumentLabel::for($score->category_name) }}</span>
                            @if($score->subscale_name)
                                <span class="text-xs sm:text-sm text-muted-foreground ml-1.5">
                                    &middot; {{ \Illuminate\Support\Str::title(str_replace('_', ' ', $score->subscale_name)) }}
                                </span>
                            @endif
                        </div>
                        <div class="flex items-center gap-3 shrink-0">
                            <span class="font-mono text-sm font-bold text-foreground tabular-nums">
                                {{ $score->raw_score ?? $score->score }}
                            </span>
                            @if($isSevere)
                                <x-badge variant="danger" icon="exclamation-triangle">{{ $interp }}</x-badge>
                            @elseif($isModerate || $isMild)
                                <x-badge variant="warning" icon="exclamation-triangle">{{ $interp }}</x-badge>
                            @elseif($isNormal)
                                <x-badge variant="success" icon="check">{{ $interp }}</x-badge>
                            @else
                                <x-badge variant="info">{{ $interp }}</x-badge>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        <!-- Learning Style Preference Inline Row -->
        @if($learningStyleScores && $learningStyleScores->isNotEmpty())
            @php
                $lsSubscales = $learningStyleScores->whereNotNull('subscale_name')->values();
                $maxLs = $lsSubscales->isNotEmpty() ? $lsSubscales->max(fn ($r) => (float) ($r->raw_score ?? 0)) : null;
                $dominantLs = ($lsSubscales->isNotEmpty() && $maxLs !== null)
                    ? $lsSubscales->filter(fn ($r) => (float) ($r->raw_score ?? 0) === (float) $maxLs)
                        ->map(fn ($r) => \Illuminate\Support\Str::title(str_replace('_', ' ', (string) $r->subscale_name)))
                        ->values()
                    : collect();
            @endphp
            <div data-category="{{ $learningStyleCategoryKey }}"
                 class="py-3 border-t border-border flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="text-sm font-semibold text-foreground">
                        {{ \App\Support\InstrumentLabel::for($learningStyleCategoryKey) }}
                    </span>
                    @if($dominantLs->isNotEmpty())
                        <x-badge variant="primary">{{ $dominantLs->implode(' / ') }}</x-badge>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted-foreground">
                    @foreach($lsSubscales as $subRow)
                        <span data-category="{{ $subRow->category_name }}"
                              data-subscale="{{ $subRow->subscale_name }}"
                              class="inline-flex items-baseline gap-1.5">
                            <span>{{ \Illuminate\Support\Str::title(str_replace('_', ' ', (string) $subRow->subscale_name)) }}</span>
                            <span class="font-mono font-bold text-foreground tabular-nums">{{ $subRow->raw_score ?? $subRow->score }}</span>
                        </span>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Reference Instruments: Calm Hairline List with Collapsible Subscale Details -->
        @if($referenceInstruments->isNotEmpty())
            <div class="divide-y divide-border border-t border-border">
                @foreach($referenceInstruments as $catName => $catScores)
                    @php
                        $catSlug = str_replace(['-', ' '], '_', strtolower((string) $catName));
                        $totalRow = $catScores->firstWhere('subscale_name', null);
                        $subscaleRows = $catScores->whereNotNull('subscale_name')->values();
                        $showTotalScore = $totalRow !== null && $catSlug !== 'big_five';
                    @endphp

                    @if($subscaleRows->isNotEmpty())
                        <details data-category="{{ $catName }}" class="group">
                            <summary class="list-none py-3 flex items-center justify-between gap-3 cursor-pointer hover:text-primary transition-colors">
                                <span class="flex items-center gap-2 min-w-0">
                                    <x-icon name="chevron-right" class="w-4 h-4 text-muted-foreground transition-transform duration-150 group-open:rotate-90 shrink-0" />
                                    <span class="text-sm font-medium text-foreground">{{ \App\Support\InstrumentLabel::for($catName) }}</span>
                                </span>
                                @if($showTotalScore)
                                    <span class="text-sm font-mono font-bold text-foreground tabular-nums shrink-0">
                                        {{ $totalRow->raw_score }}
                                    </span>
                                @else
                                    <span class="text-xs text-muted-foreground shrink-0">
                                        {{ $subscaleRows->count() }} {{ \Illuminate\Support\Str::plural('subscale', $subscaleRows->count()) }}
                                    </span>
                                @endif
                            </summary>

                            <div class="pb-3.5 pl-6 pr-1 grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-1">
                                @foreach($subscaleRows as $subRow)
                                    <div data-category="{{ $subRow->category_name }}"
                                         data-subscale="{{ $subRow->subscale_name }}"
                                         class="flex items-baseline justify-between gap-4 py-1.5 border-b border-border/50 text-xs sm:text-sm">
                                        <span class="text-muted-foreground leading-snug">
                                            {{ \Illuminate\Support\Str::title(str_replace('_', ' ', (string) $subRow->subscale_name)) }}
                                        </span>
                                        <span class="font-mono font-bold text-foreground tabular-nums shrink-0">
                                            {{ $subRow->raw_score ?? $subRow->score }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    @else
                        @php $single = $catScores->first(); @endphp
                        <div data-category="{{ $single->category_name }}"
                             data-subscale="{{ $single->subscale_name }}"
                             class="py-3 pl-6 flex items-center justify-between gap-4">
                            <span class="text-sm font-medium text-foreground">
                                {{ \App\Support\InstrumentLabel::for($single->category_name) }}
                            </span>
                            <span class="text-sm font-mono font-bold text-foreground tabular-nums shrink-0">
                                {{ $single->raw_score ?? $single->score }}
                            </span>
                        </div>
                    @endif
                @endforeach
            </div>
        @endif
    @endif
</div>
