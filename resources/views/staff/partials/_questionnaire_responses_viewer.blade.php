@props([
    'submission',
    'responsesByCategory',
    'inventoryConfig' => collect(),
    'flaggedCategoriesSet' => collect(),
    'initialSection' => null,
    'headingTitle' => 'Original Student Responses',
    'headingSubtitle' => 'Direct, unmodified answers submitted by the student for manual verification and counseling inspection.',
    'viewerId' => null,
    'compactHeader' => false,
])

@php
    $viewerId = $viewerId ?? 'staff-responses-' . ($submission->id ?? 'viewer');
    $orderedCategoryKeys = $responsesByCategory->keys()->values()->all();
    $configByName = [];
    foreach ($inventoryConfig as $cfg) {
        if (! isset($configByName[$cfg->name])) {
            $configByName[$cfg->name] = $cfg;
        }
    }

    $totalSections = count($orderedCategoryKeys);
    $firstCategory = ($initialSection && in_array($initialSection, $orderedCategoryKeys, true))
        ? $initialSection
        : ($orderedCategoryKeys[0] ?? null);

    $categoryScaleFallback = function (?string $name, ?\App\Models\QuestionCategory $catConfig): array {
        if (! $catConfig || $catConfig->scale_min === null || $catConfig->scale_max === null) {
            return [];
        }
        $labels = is_array($catConfig->scale_labels) ? $catConfig->scale_labels : [];
        if (! empty($labels)) {
            return $labels;
        }
        return match (strtolower((string) $name)) {
            'dass21', 'dass-21' => [0 => 'Did not apply to me at all', 1 => 'Applied to me to some degree', 2 => 'Applied to me to a considerable degree', 3 => 'Applied to me very much'],
            'erq' => [1 => 'Strongly disagree', 4 => 'Neutral', 7 => 'Strongly agree'],
            'ars30' => [1 => 'Strongly agree', 2 => 'Agree', 3 => 'Neither agree nor disagree', 4 => 'Disagree', 5 => 'Strongly disagree'],
            'cat' => [1 => 'not at all', 4 => 'somewhat', 7 => 'a great deal'],
            'ffmq' => [1 => 'Never / rarely true', 2 => 'Rarely true', 3 => 'Sometimes true', 4 => 'Often true', 5 => 'Very often / always'],
            default => [],
        };
    };

    // Build concise flag context per category from quality metrics & flags
    $qaMetrics = $submission->qualityAssessment?->metrics ?? [];
    $straightLineByCat = $qaMetrics['straight_line']['categories'] ?? [];
    $contradictionsByCat = collect($qaMetrics['contradiction']['flagged_pairs'] ?? [])
        ->filter(fn ($p) => ! empty($p['category']))
        ->groupBy('category');
    $flagsByCat = ($submission->relationLoaded('flags') ? $submission->flags : $submission->flags()->get())
        ->filter(fn ($f) => filled($f->category))
        ->groupBy('category');

    $flagSummaryByCategory = [];
    foreach ($orderedCategoryKeys as $catKey) {
        $reasons = [];
        $slMetric = $straightLineByCat[$catKey] ?? null;
        if (is_array($slMetric) && isset($slMetric['percentage'], $slMetric['threshold']) && $slMetric['percentage'] >= $slMetric['threshold']) {
            $repVal = $slMetric['repeated_value'] ?? 'N/A';
            $maxFreq = $slMetric['max_frequency'] ?? 0;
            $totItems = $slMetric['total_items'] ?? 0;
            $pctStr = number_format((float) $slMetric['percentage'], 0);
            $reasons[] = "Repetitive answers (\"{$repVal}\" on {$maxFreq}/{$totItems} items, {$pctStr}%)";
        }
        if ($contradictionsByCat->has($catKey)) {
            $pairs = $contradictionsByCat->get($catKey);
            $pairLabels = $pairs->take(2)->map(fn ($p) => 'Q' . ($p['item_a']['item_number'] ?? '?') . ' & Q' . ($p['item_b']['item_number'] ?? '?'))->implode(', ');
            $extraCount = $pairs->count() > 2 ? ' +' . ($pairs->count() - 2) . ' more' : '';
            $reasons[] = "Inconsistent responses ({$pairLabels}{$extraCount})";
        }
        if (empty($reasons) && $flagsByCat->has($catKey)) {
            $reasons = $flagsByCat->get($catKey)
                ->map(fn ($f) => $f->readable_description)
                ->filter()
                ->unique()
                ->take(2)
                ->values()
                ->all();
        }
        if (! empty($reasons)) {
            $flagSummaryByCategory[$catKey] = implode(' · ', $reasons);
        }
    }

    $sectionMetaList = [];
    $sectionConfigs = [];

    foreach ($orderedCategoryKeys as $idx => $catKey) {
        $cfg = $configByName[$catKey] ?? null;
        $catResponses = $responsesByCategory[$catKey]->sortBy('item_number')->values();
        $itemCount = $catResponses->count();
        $scaleLabels = $categoryScaleFallback($catKey, $cfg);

        $hasNumericScale = $cfg
            && $cfg->scale_min !== null
            && $cfg->scale_max !== null
            && ! in_array($cfg->scale_type, ['multiple_choice_unscored', 'multiple_choice'], true);

        $categoryDefaultOpts = is_array($cfg?->default_options) ? array_values($cfg->default_options) : [];

        $hasUniformShortMc = false;
        if (! $hasNumericScale && ! empty($categoryDefaultOpts) && count($categoryDefaultOpts) >= 2 && count($categoryDefaultOpts) <= 5) {
            $maxDefLen = max(array_map(static fn ($o) => mb_strlen((string) $o), $categoryDefaultOpts));
            $allShareDefault = true;
            if ($maxDefLen <= 18) {
                foreach ($catResponses as $rItem) {
                    $qItem = $rItem->questionItem ?? $cfg?->questionItems->firstWhere('item_number', $rItem->item_number);
                    $qOpts = $qItem ? $qItem->effectiveOptions($cfg) : $categoryDefaultOpts;
                    $allowsMulti = $qItem ? $qItem->allowsMultiple($cfg) : false;
                    if ($allowsMulti || $qOpts !== $categoryDefaultOpts) {
                        $allShareDefault = false;
                        break;
                    }
                }
                $hasUniformShortMc = $allShareDefault;
            }
        }

        $hasMixedResponseTypes = $catResponses->contains(function ($rItem) use ($cfg) {
            $qItem = $rItem->questionItem ?? $cfg?->questionItems->firstWhere('item_number', $rItem->item_number);
            return $qItem && in_array($qItem->response_type, ['likert_matrix', 'likert_scale', 'text', 'multiple_choice', 'multiple_select'], true);
        });

        $isMatrix = ! $hasMixedResponseTypes && ($hasNumericScale || $hasUniformShortMc);
        $matrixCols = [];

        if ($hasNumericScale) {
            for ($sVal = (int) $cfg->scale_min; $sVal <= (int) $cfg->scale_max; $sVal++) {
                $matrixCols[] = [
                    'value' => (string) $sVal,
                    'badge' => (string) $sVal,
                    'label' => $scaleLabels[$sVal] ?? $scaleLabels[(string) $sVal] ?? null,
                ];
            }
        } elseif ($hasUniformShortMc) {
            foreach ($categoryDefaultOpts as $oIdx => $oText) {
                $matrixCols[] = [
                    'value' => (string) $oText,
                    'badge' => (string) ($oIdx + 1),
                    'label' => (string) $oText,
                ];
            }
        }

        $isFlaggedSection = ($flaggedCategoriesSet instanceof \Illuminate\Support\Collection
            ? $flaggedCategoriesSet->has($catKey)
            : isset($flaggedCategoriesSet[$catKey])) || isset($flagSummaryByCategory[$catKey]);

        // Measure prompt lengths to pick zero-scroll page density
        $maxPromptLen = 0;
        foreach ($catResponses as $rItem) {
            $qItem = $rItem->questionItem ?? $cfg?->questionItems->firstWhere('item_number', $rItem->item_number);
            $resolvedItemPrompt = $rItem->resolvePrompt($qItem?->prompt, '');
            $maxPromptLen = max($maxPromptLen, mb_strlen((string) $resolvedItemPrompt['prompt']));
        }

        if ($isMatrix) {
            $perPage = match (true) {
                $maxPromptLen > 200 => 3,
                $maxPromptLen > 105 || $isFlaggedSection => 6,
                $itemCount <= 7 => 7,
                default => 7,
            };
        } else {
            $perPage = 3;
        }

        $sectionMetaList[] = [
            'key' => $catKey,
            'num' => $idx + 1,
            'label' => \App\Support\InstrumentLabel::for($catKey, $cfg),
            'count' => $itemCount,
            'flagged' => (bool) $isFlaggedSection,
            'perPage' => $perPage,
            'totalPages' => max(1, (int) ceil($itemCount / $perPage)),
        ];

        $sectionConfigs[$catKey] = [
            'cfg' => $cfg,
            'responses' => $catResponses,
            'scaleLabels' => $scaleLabels,
            'hasNumericScale' => $hasNumericScale,
            'hasUniformShortMc' => $hasUniformShortMc,
            'isMatrix' => $isMatrix,
            'matrixCols' => $matrixCols,
            'categoryDefaultOpts' => $categoryDefaultOpts,
            'flagged' => (bool) $isFlaggedSection,
            'flagSummary' => $flagSummaryByCategory[$catKey] ?? null,
            'perPage' => $perPage,
        ];
    }

    $flaggedCount = collect($sectionMetaList)->where('flagged', true)->count();
@endphp

<div class="bg-surface rounded-token-lg border border-border shadow-2xs overflow-hidden"
     x-data="{
        sections: @js($sectionMetaList),
        activeCategory: @js($firstCategory),
        mobileSectionsOpen: false,
        sectionsFilter: 'all',
        viewAll: false,
        pageByCategory: {},
        init() {
            this.sections.forEach(s => {
                this.pageByCategory[s.key] = 1;
            });
        },
        get filteredSections() {
            if (this.sectionsFilter === 'flagged') {
                const flaggedOnly = this.sections.filter(s => s.flagged);
                return flaggedOnly.length > 0 ? flaggedOnly : this.sections;
            }
            return this.sections;
        },
        get activeIndex() {
            const idx = this.sections.findIndex(s => s.key === this.activeCategory);
            return idx >= 0 ? idx : 0;
        },
        get activeFilteredIndex() {
            const idx = this.filteredSections.findIndex(s => s.key === this.activeCategory);
            return idx >= 0 ? idx : 0;
        },
        get activeSection() {
            return this.sections[this.activeIndex] || this.sections[0] || { num: 0, label: '', count: 0, flagged: false, perPage: 7, totalPages: 1 };
        },
        canPrevSection() {
            return this.activeFilteredIndex > 0;
        },
        canNextSection() {
            return this.activeFilteredIndex < this.filteredSections.length - 1;
        },
        currentPage(key = null) {
            const target = key || this.activeCategory;
            return this.pageByCategory[target] || 1;
        },
        setPage(page, key = null) {
            const target = key || this.activeCategory;
            const sec = this.sections.find(s => s.key === target);
            if (!sec) return;
            const clamped = Math.max(1, Math.min(page, sec.totalPages));
            this.pageByCategory[target] = clamped;
            this.resetScroll();
        },
        prevPage() {
            this.setPage(this.currentPage() - 1);
        },
        nextPage() {
            this.setPage(this.currentPage() + 1);
        },
        isItemVisible(key, itemIdx) {
            if (this.viewAll) return true;
            const sec = this.sections.find(s => s.key === key);
            if (!sec || sec.totalPages <= 1) return true;
            const p = this.currentPage(key);
            const start = (p - 1) * sec.perPage;
            return itemIdx >= start && itemIdx < start + sec.perPage;
        },
        rangeLabel() {
            const sec = this.activeSection;
            if (!sec || sec.count === 0) return '0 items';
            if (this.viewAll || sec.totalPages <= 1) {
                return 'Showing all ' + sec.count + ' items';
            }
            const p = this.currentPage(sec.key);
            const start = ((p - 1) * sec.perPage) + 1;
            const end = Math.min(sec.count, p * sec.perPage);
            return 'Showing ' + start + '–' + end + ' of ' + sec.count;
        },
        setFilter(mode) {
            this.sectionsFilter = mode;
            const visible = this.filteredSections;
            if (visible.length > 0 && !visible.some(s => s.key === this.activeCategory)) {
                this.selectCategory(visible[0].key);
            }
        },
        selectCategory(key, fromMobile = false) {
            if (!key) return;
            const exists = this.sections.some(s => s.key === key);
            if (!exists) return;
            if (this.sectionsFilter === 'flagged') {
                const target = this.sections.find(s => s.key === key);
                if (target && !target.flagged) {
                    this.sectionsFilter = 'all';
                }
            }
            this.activeCategory = key;
            if (fromMobile) {
                this.mobileSectionsOpen = false;
            }
            this.resetScroll();
        },
        revealItem(key, itemIdx) {
            const sec = this.sections.find(s => s.key === key);
            if (sec && sec.perPage > 0) {
                this.pageByCategory[key] = Math.floor(itemIdx / sec.perPage) + 1;
            }
            this.selectCategory(key);
        },
        resetScroll() {
            this.$nextTick(() => {
                const panels = this.$el.querySelectorAll('[data-scroll-area]');
                panels.forEach(p => { p.scrollTop = 0; });
            });
        },
        prevSection() {
            const list = this.filteredSections;
            const idx = list.findIndex(s => s.key === this.activeCategory);
            if (idx > 0) {
                this.selectCategory(list[idx - 1].key);
            } else if (this.activeIndex > 0 && this.sectionsFilter === 'all') {
                this.selectCategory(this.sections[this.activeIndex - 1].key);
            }
        },
        nextSection() {
            const list = this.filteredSections;
            const idx = list.findIndex(s => s.key === this.activeCategory);
            if (idx >= 0 && idx < list.length - 1) {
                this.selectCategory(list[idx + 1].key);
            } else if (this.activeIndex < this.sections.length - 1 && this.sectionsFilter === 'all') {
                this.selectCategory(this.sections[this.activeIndex + 1].key);
            }
        },
        handleTabKeydown(e, key) {
            const list = this.filteredSections;
            const idx = list.findIndex(s => s.key === key);
            if (idx < 0) return;
            let targetIdx = null;
            if (e.key === 'ArrowDown' || e.key === 'ArrowRight') {
                targetIdx = (idx + 1) % list.length;
            } else if (e.key === 'ArrowUp' || e.key === 'ArrowLeft') {
                targetIdx = (idx - 1 + list.length) % list.length;
            } else if (e.key === 'Home') {
                targetIdx = 0;
            } else if (e.key === 'End') {
                targetIdx = list.length - 1;
            }
            if (targetIdx !== null) {
                e.preventDefault();
                const target = list[targetIdx];
                if (target) {
                    this.selectCategory(target.key);
                    const globalIdx = this.sections.findIndex(s => s.key === target.key);
                    this.$nextTick(() => {
                        const btn = document.getElementById('{{ $viewerId }}-tab-' + globalIdx);
                        if (btn) btn.focus();
                    });
                }
            }
        }
     }"
     @select-response-section.window="selectCategory($event.detail)">

    @if($compactHeader)
        <h3 class="sr-only">{{ $headingTitle }}</h3>
    @else
        <!-- Full Card Header -->
        <div class="px-5 sm:px-6 py-4 border-b border-border bg-surface-subtle/60 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="min-w-0">
                <h3 class="text-base sm:text-lg font-heading font-bold text-foreground">{{ $headingTitle }}</h3>
                <p class="text-xs sm:text-sm text-muted-foreground mt-0.5">{{ $headingSubtitle }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @if($flaggedCount > 0)
                    <x-badge variant="warning" icon="exclamation-triangle">
                        {{ $flaggedCount }} {{ \Illuminate\Support\Str::plural('flagged section', $flaggedCount) }}
                    </x-badge>
                @endif
                <x-badge variant="neutral">
                    {{ $totalSections }} {{ \Illuminate\Support\Str::plural('section', $totalSections) }} &middot; {{ $submission->responses->count() }} items
                </x-badge>
            </div>
        </div>
    @endif

    @if($totalSections === 0)
        <div class="p-10 text-center text-sm text-muted-foreground">
            No responses recorded for this submission.
        </div>
    @else
        <!-- Mobile & Tablet Section Navigator (< lg) -->
        <div class="lg:hidden border-b border-border bg-surface-subtle/30 p-3 relative">
            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-primary">
                        <span>Section <span x-text="activeSection.num">1</span> of {{ $totalSections }}</span>
                        <span class="text-muted-foreground font-semibold tabular-nums">&middot; <span x-text="activeSection.count">0</span> items</span>
                        <span x-show="activeSection.flagged" x-cloak class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-token-sm bg-warning-subtle text-warning-foreground border border-warning-border normal-case tracking-normal text-[11px] font-bold">
                            Flagged
                        </span>
                    </div>
                    <p class="text-sm font-bold text-foreground leading-snug truncate mt-0.5" x-text="activeSection.label"></p>
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                    <button type="button"
                            @click="prevSection()"
                            :disabled="!canPrevSection()"
                            aria-label="Previous section"
                            class="min-w-[40px] min-h-[40px] inline-flex items-center justify-center rounded-token-md border border-border bg-surface hover:bg-muted text-foreground disabled:opacity-40 cursor-pointer transition-colors">
                        <x-icon name="chevron-left" class="w-4 h-4" />
                    </button>
                    <button type="button"
                            @click="nextSection()"
                            :disabled="!canNextSection()"
                            aria-label="Next section"
                            class="min-w-[40px] min-h-[40px] inline-flex items-center justify-center rounded-token-md border border-border bg-surface hover:bg-muted text-foreground disabled:opacity-40 cursor-pointer transition-colors">
                        <x-icon name="chevron-right" class="w-4 h-4" />
                    </button>
                    <button type="button"
                            @click="mobileSectionsOpen = !mobileSectionsOpen"
                            :aria-expanded="mobileSectionsOpen.toString()"
                            aria-controls="{{ $viewerId }}-mobile-sections"
                            class="min-h-[40px] px-3 py-1.5 rounded-token-md border border-border bg-primary-subtle text-xs font-semibold text-primary inline-flex items-center gap-1.5 cursor-pointer transition-colors">
                        <span>Sections</span>
                        <x-icon name="chevron-down" class="w-4 h-4 transition-transform duration-150" x-bind:class="mobileSectionsOpen ? 'rotate-180' : ''" />
                    </button>
                </div>
            </div>

            <!-- Expandable Mobile Section Drawer -->
            <div id="{{ $viewerId }}-mobile-sections"
                 x-show="mobileSectionsOpen"
                 x-cloak
                 x-transition.opacity.duration.150ms
                 @click.outside="mobileSectionsOpen = false"
                 class="mt-2.5 bg-surface rounded-token-md border border-border shadow-md overflow-hidden">
                <div class="px-3.5 py-2 border-b border-border bg-surface-subtle flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-muted-foreground">All Sections ({{ $totalSections }})</span>
                    @if($flaggedCount > 0)
                        <div class="inline-flex items-center p-0.5 rounded-token-sm bg-surface border border-border gap-0.5">
                            <button type="button" @click="setFilter('all')" :class="sectionsFilter === 'all' ? 'bg-primary text-on-primary' : 'text-foreground'" class="px-2 py-0.5 rounded-token-sm text-xs font-semibold cursor-pointer">All</button>
                            <button type="button" @click="setFilter('flagged')" :class="sectionsFilter === 'flagged' ? 'bg-warning text-white' : 'text-warning-foreground'" class="px-2 py-0.5 rounded-token-sm text-xs font-semibold cursor-pointer">Flagged ({{ $flaggedCount }})</button>
                        </div>
                    @endif
                    <button type="button" @click="mobileSectionsOpen = false" class="text-xs font-semibold text-primary hover:underline px-2 py-1 cursor-pointer">Close</button>
                </div>
                <div class="max-h-72 overflow-y-auto overscroll-contain [scrollbar-gutter:stable] p-2 space-y-1">
                    @foreach($sectionMetaList as $sec)
                        <button type="button"
                                x-show="sectionsFilter === 'all' || @js($sec['flagged'])"
                                @click="selectCategory(@js($sec['key']), true)"
                                :class="activeCategory === @js($sec['key']) ? 'bg-primary text-on-primary shadow-2xs' : 'bg-surface hover:bg-muted text-foreground border border-border/60'"
                                class="w-full min-h-[40px] flex items-center justify-between gap-2 px-3 py-1.5 rounded-token-md text-left transition-colors cursor-pointer">
                            <div class="flex items-center gap-2 min-w-0">
                                <span :class="activeCategory === @js($sec['key']) ? 'bg-white/20 text-white' : 'bg-muted text-foreground'"
                                      class="w-6 h-6 rounded-full inline-flex items-center justify-center text-xs font-bold tabular-nums shrink-0">
                                    {{ $sec['num'] }}
                                </span>
                                <span class="text-xs sm:text-sm font-semibold leading-snug break-words">{{ $sec['label'] }}</span>
                            </div>
                            <span class="inline-flex items-center gap-1.5 shrink-0">
                                @if($sec['flagged'])
                                    <span :class="activeCategory === @js($sec['key']) ? 'text-white' : 'text-warning'" class="inline-flex items-center">
                                        <x-icon name="exclamation-triangle" class="w-3.5 h-3.5 shrink-0" />
                                    </span>
                                @endif
                                <span :class="activeCategory === @js($sec['key']) ? 'text-white/90' : 'text-muted-foreground'" class="text-xs font-bold tabular-nums">
                                    {{ $sec['count'] }}
                                </span>
                            </span>
                        </button>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- Unified Viewport-Fitted Desktop Master-Detail Split Pane -->
        <div class="flex flex-col lg:flex-row lg:h-[calc(100dvh-14.25rem)] lg:min-h-[500px] lg:max-h-[760px]">
            <!-- Left Vertical Rail (compact so all 16 sections fit visible on desktop without scrolling) -->
            <aside aria-label="Assessment Sections" class="hidden lg:flex lg:flex-col lg:w-[250px] xl:w-[270px] shrink-0 border-r border-border bg-surface-subtle/40 h-full overflow-hidden">
                <div class="px-3 py-2 border-b border-border bg-surface shrink-0 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold text-muted-foreground uppercase tracking-wider">Instrument Sections</span>
                        <span class="text-xs font-bold text-primary tabular-nums">
                            <span x-text="activeSection.num">1</span> / {{ $totalSections }}
                        </span>
                    </div>
                    @if($flaggedCount > 0)
                        <div class="p-0.5 rounded-token-md bg-surface-subtle border border-border flex items-center gap-0.5">
                            <button type="button"
                                    @click="setFilter('all')"
                                    :class="sectionsFilter === 'all' ? 'bg-primary text-on-primary shadow-2xs' : 'text-foreground hover:bg-muted/60'"
                                    class="flex-1 min-h-[30px] px-2 py-1 rounded-token-sm text-xs font-bold transition-colors cursor-pointer">
                                All ({{ $totalSections }})
                            </button>
                            <button type="button"
                                    @click="setFilter('flagged')"
                                    :class="sectionsFilter === 'flagged' ? 'bg-warning text-white shadow-2xs' : 'text-warning-foreground hover:bg-warning-subtle/60'"
                                    class="flex-1 min-h-[30px] px-2 py-1 rounded-token-sm text-xs font-bold transition-colors cursor-pointer inline-flex items-center justify-center gap-1">
                                <x-icon name="exclamation-triangle" class="w-3.5 h-3.5 shrink-0" />
                                <span>Flagged ({{ $flaggedCount }})</span>
                            </button>
                        </div>
                    @endif
                </div>

                <div role="tablist"
                     aria-orientation="vertical"
                     aria-label="Assessment sections"
                     class="flex-1 min-h-0 overflow-y-auto overscroll-contain [scrollbar-gutter:stable] p-1.5 space-y-0.5 focus:outline-none">
                    @foreach($sectionMetaList as $idx => $sec)
                        @php $isInitialSec = $sec['key'] === $firstCategory; @endphp
                        <button type="button"
                                id="{{ $viewerId }}-tab-{{ $idx }}"
                                role="tab"
                                x-show="sectionsFilter === 'all' || @js($sec['flagged'])"
                                aria-selected="{{ $isInitialSec ? 'true' : 'false' }}"
                                tabindex="{{ $isInitialSec ? '0' : '-1' }}"
                                title="{{ $sec['label'] }} ({{ $sec['count'] }} items){{ $sec['flagged'] ? ' — Flagged' : '' }}"
                                :aria-selected="(activeCategory === @js($sec['key'])).toString()"
                                :tabindex="activeCategory === @js($sec['key']) ? 0 : -1"
                                @click="selectCategory(@js($sec['key']))"
                                @keydown="handleTabKeydown($event, @js($sec['key']))"
                                :class="activeCategory === @js($sec['key'])
                                    ? 'bg-primary text-on-primary shadow-2xs border-primary'
                                    : 'bg-surface hover:bg-muted/70 text-foreground border-transparent'"
                                class="w-full min-h-[32px] flex items-center justify-between gap-2 px-2 py-1 rounded-token-md border text-left transition-colors cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                            <span class="flex items-center gap-2 min-w-0 flex-1">
                                <span :class="activeCategory === @js($sec['key']) ? 'bg-white/20 text-white' : 'bg-muted text-foreground/80'"
                                      class="w-5 h-5 rounded-full inline-flex items-center justify-center text-[11px] font-bold tabular-nums shrink-0 transition-colors">
                                    {{ $sec['num'] }}
                                </span>
                                <span class="text-xs font-semibold truncate leading-tight">{{ $sec['label'] }}</span>
                            </span>
                            <span class="inline-flex items-center gap-1 shrink-0">
                                @if($sec['flagged'])
                                    <span title="Flagged section" :class="activeCategory === @js($sec['key']) ? 'text-white' : 'text-warning'" class="inline-flex items-center">
                                        <x-icon name="exclamation-triangle" class="w-3.5 h-3.5 shrink-0" />
                                        <span class="sr-only">Flagged</span>
                                    </span>
                                @endif
                                <span :class="activeCategory === @js($sec['key']) ? 'bg-white/20 text-white' : 'bg-surface-subtle text-muted-foreground border border-border/70'"
                                      class="text-[10px] font-bold px-1.5 py-0.5 rounded-full tabular-nums">
                                    {{ $sec['count'] }}
                                </span>
                            </span>
                        </button>
                    @endforeach
                </div>
            </aside>

            <!-- Right Detail Pane -->
            <div class="flex-1 min-w-0 min-h-0 flex flex-col bg-surface lg:h-full">
                @foreach($sectionMetaList as $idx => $sec)
                    @php
                        $category = $sec['key'];
                        $conf = $sectionConfigs[$category];
                        $categoryConfig = $conf['cfg'];
                        $responses = $conf['responses'];
                        $scaleLabels = $conf['scaleLabels'];
                        $hasNumericScale = $conf['hasNumericScale'];
                        $hasUniformShortMc = $conf['hasUniformShortMc'];
                        $isMatrix = $conf['isMatrix'];
                        $matrixCols = $conf['matrixCols'];
                        $categoryDefaultOpts = $conf['categoryDefaultOpts'];
                        $isFlaggedSec = $conf['flagged'];
                        $flagSummary = $conf['flagSummary'];
                        $colCount = count($matrixCols);
                        $isInitialPanel = $category === $firstCategory;

                        $matrixWidthClass = match ($colCount) {
                            2 => 'md:grid-cols-2 md:w-[200px] xl:w-[240px]',
                            3 => 'md:grid-cols-3 md:w-[252px] xl:w-[300px]',
                            4 => 'md:grid-cols-4 md:w-[320px] xl:w-[420px]',
                            5 => 'md:grid-cols-5 md:w-[340px] xl:w-[435px]',
                            6 => 'md:grid-cols-6 md:w-[354px] xl:w-[450px]',
                            7 => 'md:grid-cols-7 md:w-[364px] xl:w-[462px]',
                            default => 'md:grid-cols-5 md:w-[340px] xl:w-[435px]',
                        };
                    @endphp

                    <div role="tabpanel"
                         aria-labelledby="{{ $viewerId }}-tab-{{ $idx }}"
                         @if(! $isInitialPanel) hidden="until-found" @endif
                         :hidden="activeCategory !== @js($category) ? 'until-found' : false"
                         @beforematch="selectCategory(@js($category))"
                         :class="activeCategory === @js($category) ? 'flex-1 min-h-0 flex flex-col' : ''">
                        <div class="flex-1 min-h-0 flex flex-col bg-surface">
                            <!-- Compact Section Banner (lg+: desktop rail shows summary; < lg uses mobile bar above) -->
                            <div class="hidden lg:flex shrink-0 px-5 py-2.5 border-b border-border bg-surface items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-token-sm bg-primary-subtle text-primary border border-primary/20 text-[11px] font-bold tabular-nums">
                                            Section {{ $sec['num'] }} of {{ $totalSections }}
                                        </span>
                                        <span class="text-xs font-medium text-muted-foreground tabular-nums">
                                            {{ $sec['count'] }} {{ \Illuminate\Support\Str::plural('question', $sec['count']) }}
                                        </span>
                                        @if($hasNumericScale)
                                            <span class="text-xs font-medium text-muted-foreground">
                                                &middot; Scale {{ $categoryConfig->scale_min }}&ndash;{{ $categoryConfig->scale_max }}
                                            </span>
                                        @elseif($hasUniformShortMc)
                                            <span class="text-xs font-medium text-muted-foreground">
                                                &middot; {{ $colCount }} choices
                                            </span>
                                        @endif
                                    </div>
                                    <h4 class="text-base sm:text-[17px] font-heading font-bold text-foreground mt-0.5 truncate" title="{{ $sec['label'] }}">
                                        {{ $sec['label'] }}
                                    </h4>
                                </div>

                                <!-- Desktop Prev/Next Section Controls (filter-aware) -->
                                <div class="hidden lg:flex items-center gap-1.5 shrink-0">
                                    <button type="button"
                                            @click="prevSection()"
                                            :disabled="!canPrevSection()"
                                            class="btn-secondary min-h-[34px] px-3 py-1 text-xs font-semibold inline-flex items-center gap-1 disabled:opacity-40 cursor-pointer">
                                        <x-icon name="arrow-left" class="w-3.5 h-3.5" />
                                        <span>Prev</span>
                                    </button>
                                    <button type="button"
                                            @click="nextSection()"
                                            :disabled="!canNextSection()"
                                            class="btn-secondary min-h-[34px] px-3 py-1 text-xs font-semibold inline-flex items-center gap-1 disabled:opacity-40 cursor-pointer">
                                        <span>Next</span>
                                        <x-icon name="arrow-right" class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            </div>

                            @if($isFlaggedSec)
                                <!-- Inline Flag Context Banner -->
                                <div class="shrink-0 bg-warning-subtle/55 border-b border-warning-border px-4 sm:px-5 py-1.5 flex items-center gap-2 text-xs text-warning-foreground">
                                    <x-icon name="exclamation-triangle" class="w-3.5 h-3.5 text-warning shrink-0" />
                                    <span class="font-bold shrink-0">Flagged Section:</span>
                                    <span class="truncate" title="{{ $flagSummary ?? 'Quality indicator triggered in this section.' }}">
                                        {{ $flagSummary ?? 'Quality indicator triggered in this section.' }}
                                    </span>
                                </div>
                            @endif

                            @if($isMatrix)
                                <!-- Pinned Matrix Scale Header (zero label truncation) -->
                                <div class="shrink-0 bg-surface-subtle/90 border-b border-border px-4 sm:px-5 py-2">
                                    <div class="hidden md:flex items-center gap-4">
                                        <div class="flex-1 min-w-0">
                                            <span class="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
                                                Item &amp; Question Prompt
                                            </span>
                                        </div>
                                        <div class="grid {{ $matrixWidthClass }} shrink-0 gap-1.5 text-center">
                                            @foreach($matrixCols as $mCol)
                                                <div class="flex flex-col items-center justify-start px-0.5" title="{{ $mCol['badge'] }}{{ $mCol['label'] ? ': ' . $mCol['label'] : '' }}">
                                                    @if($hasNumericScale)
                                                        <span class="w-6 h-6 rounded-full bg-surface border border-primary/35 text-primary font-bold text-xs inline-flex items-center justify-center tabular-nums shadow-2xs">
                                                            {{ $mCol['badge'] }}
                                                        </span>
                                                        @if($mCol['label'])
                                                            <span class="text-[11px] leading-[1.2] text-foreground/85 font-semibold mt-1 break-words">
                                                                {{ $mCol['label'] }}
                                                            </span>
                                                        @endif
                                                    @else
                                                        <span class="text-[11px] leading-[1.2] text-foreground font-bold break-words">
                                                            {{ $mCol['label'] }}
                                                        </span>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>

                                    <!-- Compact Mobile Legend Strip -->
                                    <div class="md:hidden">
                                        <p class="text-[10px] font-bold uppercase tracking-wider text-muted-foreground mb-1">
                                            {{ $hasNumericScale ? "Scale ({$categoryConfig->scale_min}–{$categoryConfig->scale_max})" : 'Choices' }}
                                        </p>
                                        <div class="flex flex-wrap gap-1">
                                            @foreach($matrixCols as $mCol)
                                                @if(! $hasNumericScale || $mCol['label'])
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-token-sm bg-surface border border-border text-[11px] font-medium">
                                                        <span class="font-bold text-primary tabular-nums">{{ $mCol['badge'] }}</span>
                                                        @if($mCol['label'])
                                                            <span class="text-foreground">{{ $mCol['label'] }}</span>
                                                        @endif
                                                    </span>
                                                @endif
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            @endif

                            <!-- Zero-Scroll Paged Responses Area (with View All fallback) -->
                            <div data-scroll-area
                                 class="flex-1 min-h-0 max-h-[540px] lg:max-h-none overflow-y-auto overscroll-contain [scrollbar-gutter:stable] {{ $isMatrix ? 'divide-y divide-border/70 bg-surface' : 'p-3 sm:p-4 space-y-2.5 bg-surface-subtle/35' }}">
                                @foreach($responses as $itemIdx => $response)
                                    @php
                                        $questionItem = $response->questionItem ?? $categoryConfig?->questionItems->firstWhere('item_number', $response->item_number);
                                        $resolvedPrompt = $response->resolvePrompt($questionItem?->prompt, 'Question prompt not found');
                                        $questionPrompt = $resolvedPrompt['prompt'];
                                        $promptIsReconstructed = $resolvedPrompt['is_reconstructed'];
                                        $rawSubcatName = $questionItem?->subcategory?->name;
                                        $subcatName = $rawSubcatName
                                            ? ((str_contains($rawSubcatName, '_') || strtolower($rawSubcatName) === $rawSubcatName)
                                                ? \Illuminate\Support\Str::headline($rawSubcatName)
                                                : $rawSubcatName)
                                            : null;

                                        $itemOptions = $questionItem ? $questionItem->effectiveOptions($categoryConfig) : $categoryDefaultOpts;
                                        $itemOptions = is_array($itemOptions) ? array_values($itemOptions) : [];
                                        $isMultiSelect = $questionItem ? $questionItem->allowsMultiple($categoryConfig) : false;
                                        $isMc = $isMultiSelect
                                            || in_array($categoryConfig?->scale_type, ['multiple_choice_unscored', 'multiple_choice'], true)
                                            || (! $hasNumericScale && ! empty($itemOptions));

                                        $isLikertMatrix = $questionItem ? $questionItem->isLikertMatrix() : false;
                                        $isLikertScale = $questionItem ? $questionItem->isLikertScale() : false;
                                        $matrixDisplayRows = [];
                                        $rawAnswer = trim((string) ($response->response_value ?? ''));

                                        $selectedMultiTokens = [];
                                        $otherSpecs = [];
                                        $answerSummaryLabel = $rawAnswer !== '' ? $rawAnswer : 'No response';

                                        if ($isLikertMatrix) {
                                            $decodedMatrix = $rawAnswer !== '' ? json_decode($rawAnswer, true) : null;
                                            $itemScale = $questionItem->effectiveScaleConfig($categoryConfig);
                                            $itemScaleLabels = $itemScale['scale_labels'] ?? [];
                                            $configuredRows = $questionItem->matrixRows();
                                            $rowLabelMap = [];
                                            foreach ($configuredRows as $cRow) {
                                                $rowLabelMap[$cRow['key']] = $cRow['label'];
                                            }
                                            if (is_array($decodedMatrix)) {
                                                foreach ($decodedMatrix as $rKey => $rVal) {
                                                    $valStr = (string) $rVal;
                                                    $valLbl = $itemScaleLabels[$valStr] ?? $itemScaleLabels[(int) $rVal] ?? null;
                                                    $matrixDisplayRows[] = [
                                                        'label' => $rowLabelMap[(string) $rKey] ?? (string) $rKey,
                                                        'value' => $valStr,
                                                        'scale_label' => ($valLbl !== null && $valLbl !== '') ? $valLbl : null,
                                                    ];
                                                }
                                            }
                                            $answerSummaryLabel = ! empty($matrixDisplayRows)
                                                ? count($matrixDisplayRows) . ' statements answered'
                                                : 'No response';
                                        } elseif ($isLikertScale && $rawAnswer !== '') {
                                            $itemScale = $questionItem->effectiveScaleConfig($categoryConfig);
                                            $itemScaleLabels = $itemScale['scale_labels'] ?? [];
                                            $matchedLbl = $itemScaleLabels[$rawAnswer] ?? $itemScaleLabels[(int) $rawAnswer] ?? null;
                                            $answerSummaryLabel = ($matchedLbl !== null && $matchedLbl !== '')
                                                ? "{$rawAnswer} — {$matchedLbl}"
                                                : "{$rawAnswer} (Scale " . ($itemScale['scale_min'] ?? 1) . '–' . ($itemScale['scale_max'] ?? 5) . ')';
                                        } elseif ($isMc && ! empty($itemOptions)) {
                                            $otherOpts = array_values(array_filter(
                                                array_map('strval', $itemOptions),
                                                static fn (string $opt): bool => preg_match('/^others?\b/i', trim($opt)) === 1
                                            ));

                                            $rawTokens = [];
                                            if ($isMultiSelect && $rawAnswer !== '') {
                                                if (str_starts_with($rawAnswer, '[')) {
                                                    $decoded = json_decode($rawAnswer, true);
                                                    $rawTokens = is_array($decoded) ? array_map('strval', $decoded) : [$rawAnswer];
                                                } else {
                                                    $rawTokens = array_map('trim', explode(',', $rawAnswer));
                                                }
                                            } elseif ($rawAnswer !== '') {
                                                $rawTokens = [$rawAnswer];
                                            }

                                            foreach ($rawTokens as $tok) {
                                                $tokStr = trim((string) $tok);
                                                if ($tokStr === '') {
                                                    continue;
                                                }
                                                $matchedOther = null;
                                                foreach ($otherOpts as $oOpt) {
                                                    $prefix = $oOpt . ':';
                                                    if (str_starts_with($tokStr, $prefix)) {
                                                        $matchedOther = $oOpt;
                                                        $otherSpecs[$oOpt] = trim(substr($tokStr, strlen($prefix)));
                                                        break;
                                                    }
                                                }
                                                $selectedMultiTokens[] = $matchedOther ?? $tokStr;
                                            }
                                            $selectedMultiTokens = array_values(array_unique($selectedMultiTokens));
                                            if ($isMultiSelect && count($selectedMultiTokens) > 1) {
                                                $answerSummaryLabel = count($selectedMultiTokens) . ' selected';
                                            } elseif (! empty($otherSpecs)) {
                                                $firstOtherKey = array_key_first($otherSpecs);
                                                $specTxt = $otherSpecs[$firstOtherKey];
                                                $answerSummaryLabel = $specTxt !== '' ? "{$firstOtherKey}: {$specTxt}" : $firstOtherKey;
                                            } elseif (! empty($selectedMultiTokens)) {
                                                $answerSummaryLabel = $selectedMultiTokens[0];
                                            }
                                        } elseif ($hasNumericScale && $rawAnswer !== '') {
                                            $numKey = is_numeric($rawAnswer) ? (int) $rawAnswer : $rawAnswer;
                                            $matchedScaleLabel = $scaleLabels[$numKey] ?? $scaleLabels[(string) $rawAnswer] ?? null;
                                            $answerSummaryLabel = $matchedScaleLabel
                                                ? "{$rawAnswer} — {$matchedScaleLabel}"
                                                : "{$rawAnswer} (out of {$categoryConfig->scale_max})";
                                        }

                                        $isMutedAnswer = in_array(strtolower($rawAnswer), ['n/a', 'na', 'none', ''], true);
                                    @endphp

                                    @if($isMatrix)
                                        <div x-show="isItemVisible(@js($category), {{ $itemIdx }})"
                                             @beforematch="revealItem(@js($category), {{ $itemIdx }})"
                                             class="px-4 sm:px-5 py-2 flex flex-col md:flex-row md:items-center gap-2 md:gap-4 transition-colors {{ $itemIdx % 2 === 1 ? 'bg-surface-subtle/35' : 'bg-surface' }}">
                                            <div class="flex-1 min-w-0 flex items-start md:items-center justify-between gap-2">
                                                <div class="flex items-start gap-2.5 min-w-0 flex-1">
                                                    <span class="shrink-0 min-w-[2rem] py-0.5 px-1.5 rounded-token-sm bg-primary-subtle text-primary border border-primary/20 inline-flex items-center justify-center text-[11px] font-bold font-mono tabular-nums mt-0.5 md:mt-0 whitespace-nowrap">
                                                        Q{{ $response->item_number }}
                                                    </span>
                                                    <div class="min-w-0 flex-1">
                                                        <p class="text-[13px] font-medium text-foreground leading-snug break-words">
                                                            {{ $questionPrompt }}
                                                        </p>
                                                        @if($promptIsReconstructed)
                                                            <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200" title="Legacy response recorded before question-prompt snapshots; wording shown is reconstructed from the Question Library.">
                                                                Reconstructed from Question Library
                                                            </span>
                                                        @endif
                                                        @if($subcatName)
                                                            <span class="inline-block mt-0.5 px-1.5 py-0 rounded-token-sm bg-surface-subtle border border-border/70 text-[10px] font-semibold text-muted-foreground">
                                                                {{ $subcatName }}
                                                            </span>
                                                        @endif
                                                        <span class="sr-only">Student answer: {{ $answerSummaryLabel }} ({{ $rawAnswer }})</span>
                                                    </div>
                                                </div>

                                                <!-- Mobile Chosen Summary Pill -->
                                                <span class="md:hidden shrink-0 inline-flex items-center gap-1 px-2 py-0.5 rounded-token-sm bg-primary-subtle text-primary border border-primary/25 text-[11px] font-bold max-w-[140px]">
                                                    <span class="truncate">{{ $answerSummaryLabel }}</span>
                                                </span>
                                            </div>

                                            <!-- Desktop Matrix Scale Columns -->
                                            <div class="hidden md:grid {{ $matrixWidthClass }} shrink-0 gap-1.5 items-center" role="list" aria-label="Question {{ $response->item_number }} options">
                                                @foreach($matrixCols as $mCol)
                                                    @php
                                                        $isChosen = ($rawAnswer !== '' && (string) $rawAnswer === (string) $mCol['value']);
                                                        $colTitle = $mCol['label'] ? "{$mCol['badge']} — {$mCol['label']}" : $mCol['badge'];
                                                    @endphp
                                                    <div role="listitem"
                                                         title="{{ $isChosen ? 'Student answer: ' : '' }}{{ $colTitle }}"
                                                         class="flex items-center justify-center">
                                                        @if($hasNumericScale)
                                                            @if($isChosen)
                                                                <span class="w-7 h-7 rounded-full bg-primary text-on-primary text-xs font-bold tabular-nums inline-flex items-center justify-center shadow-xs ring-4 ring-primary/15">
                                                                    {{ $mCol['badge'] }}
                                                                </span>
                                                            @else
                                                                <span class="w-6 h-6 rounded-full bg-surface border border-border text-muted-foreground text-[11px] font-medium tabular-nums inline-flex items-center justify-center">
                                                                    {{ $mCol['badge'] }}
                                                                </span>
                                                            @endif
                                                        @else
                                                            @if($isChosen)
                                                                <span class="w-7 h-7 rounded-full bg-primary text-on-primary inline-flex items-center justify-center shadow-xs ring-4 ring-primary/15" aria-label="Selected: {{ $mCol['label'] }}">
                                                                    <x-icon name="check" class="w-3.5 h-3.5 shrink-0" />
                                                                </span>
                                                            @else
                                                                <span class="w-5 h-5 rounded-full bg-surface-subtle border border-border/80 inline-flex items-center justify-center">
                                                                    <span class="w-1.5 h-1.5 rounded-full bg-border"></span>
                                                                </span>
                                                            @endif
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>

                                            <!-- Mobile Option Strip -->
                                            <div class="md:hidden flex flex-wrap gap-1.5 pl-9">
                                                @foreach($matrixCols as $mCol)
                                                    @php
                                                        $isChosen = ($rawAnswer !== '' && (string) $rawAnswer === (string) $mCol['value']);
                                                    @endphp
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-token-sm border text-[11px] {{ $isChosen ? 'bg-primary text-on-primary border-primary font-bold shadow-2xs' : 'bg-surface-subtle text-foreground/75 border-border font-medium' }}">
                                                        {{ $hasNumericScale ? $mCol['badge'] : $mCol['label'] }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        </div>
                                    @else
                                        <!-- Structured Choice / Written Card -->
                                        <article x-show="isItemVisible(@js($category), {{ $itemIdx }})"
                                                 @beforematch="revealItem(@js($category), {{ $itemIdx }})"
                                                 class="rounded-token-md border border-border bg-surface p-3 shadow-2xs space-y-2">
                                            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2">
                                                <div class="flex items-start gap-2.5 min-w-0 flex-1">
                                                    <span class="shrink-0 min-w-[2rem] py-0.5 px-1.5 rounded-token-sm bg-primary-subtle text-primary border border-primary/20 inline-flex items-center justify-center text-[11px] font-bold font-mono tabular-nums mt-0.5 whitespace-nowrap">
                                                        Q{{ $response->item_number }}
                                                    </span>
                                                    <div class="min-w-0 flex-1">
                                                        <p class="text-[13px] sm:text-sm font-semibold text-foreground leading-snug break-words">
                                                            {{ $questionPrompt }}
                                                        </p>
                                                        @if($promptIsReconstructed)
                                                            <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200" title="Legacy response recorded before question-prompt snapshots; wording shown is reconstructed from the Question Library.">
                                                                Reconstructed from Question Library
                                                            </span>
                                                        @endif
                                                        @if($subcatName)
                                                            <span class="inline-block mt-0.5 px-1.5 py-0 rounded-token-sm bg-surface-subtle border border-border/70 text-[10px] font-semibold text-muted-foreground">
                                                                {{ $subcatName }}
                                                            </span>
                                                        @endif
                                                    </div>
                                                </div>

                                                <div class="pl-9 sm:pl-0 shrink-0">
                                                    @if($isMutedAnswer)
                                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-token-sm bg-muted text-muted-foreground border border-border text-[11px] font-semibold">
                                                            {{ $answerSummaryLabel }}
                                                        </span>
                                                    @else
                                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-token-sm bg-primary-subtle text-primary border border-primary/25 text-[11px] font-bold break-words max-w-full sm:max-w-[260px]">
                                                            <x-icon name="check" class="w-3.5 h-3.5 shrink-0" />
                                                            <span class="truncate" title="{{ $answerSummaryLabel }}">{{ $answerSummaryLabel }}</span>
                                                        </span>
                                                    @endif
                                                </div>
                                            </div>

                                            <div class="pl-0 sm:pl-9">
                                                @if($isLikertMatrix && ! empty($matrixDisplayRows))
                                                    <div class="rounded-token-md border border-border overflow-hidden divide-y divide-border/70 bg-surface-subtle/30">
                                                        @foreach($matrixDisplayRows as $mRow)
                                                            <div class="px-3 py-2 flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 text-xs">
                                                                <span class="text-foreground font-medium">{{ $mRow['label'] }}</span>
                                                                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-token-sm bg-primary-subtle text-primary border border-primary/20 font-semibold shrink-0">
                                                                    <span class="tabular-nums">{{ $mRow['value'] }}</span>
                                                                    @if($mRow['scale_label'])
                                                                        <span class="text-foreground/80 font-medium">— {{ $mRow['scale_label'] }}</span>
                                                                    @endif
                                                                </span>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                @elseif($isMc && ! empty($itemOptions))
                                                    <div class="flex flex-wrap gap-1.5" role="list" aria-label="Question {{ $response->item_number }} choices">
                                                        @foreach($itemOptions as $optIdx => $optText)
                                                            @php
                                                                $optStr = (string) $optText;
                                                                $isChosen = in_array($optStr, $selectedMultiTokens, true);
                                                                $otherSpecText = $otherSpecs[$optStr] ?? null;
                                                            @endphp
                                                            <div role="listitem"
                                                                 class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-token-md border text-xs transition-colors {{ $isChosen ? 'bg-primary-subtle border-primary ring-1 ring-primary text-foreground font-semibold' : 'bg-surface-subtle/60 border-border text-muted-foreground' }}">
                                                                <span class="w-4 h-4 rounded-full inline-flex items-center justify-center text-[10px] font-bold tabular-nums shrink-0 {{ $isChosen ? 'bg-primary text-on-primary' : 'bg-muted text-foreground/70' }}">
                                                                    {{ $optIdx + 1 }}
                                                                </span>
                                                                <span class="break-words leading-snug">
                                                                    {{ $optStr }}@if($isChosen && $otherSpecText !== null && $otherSpecText !== ''): <span class="text-primary underline decoration-primary/40">{{ $otherSpecText }}</span>@endif
                                                                </span>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                @else
                                                    <div class="rounded-token-md bg-surface-subtle/70 border border-border px-3 py-1.5 text-xs text-foreground">
                                                        <span class="font-bold text-muted-foreground mr-1">Submitted answer:</span>
                                                        <span class="break-words">{{ $rawAnswer !== '' ? $rawAnswer : 'No response provided.' }}</span>
                                                    </div>
                                                @endif
                                            </div>
                                        </article>
                                    @endif
                                @endforeach
                            </div>

                            <!-- Zero-Scroll Pagination & View Mode Footer -->
                            <div class="shrink-0 px-4 sm:px-5 py-2 border-t border-border bg-surface flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-3">
                                    <span class="text-xs font-medium text-muted-foreground tabular-nums" x-text="rangeLabel()">
                                        {{ $sec['count'] }} items
                                    </span>
                                    @if($sec['totalPages'] > 1)
                                        <button type="button"
                                                @click="viewAll = !viewAll; resetScroll()"
                                                class="text-[11px] font-semibold text-primary hover:underline cursor-pointer"
                                                x-text="viewAll ? 'Fit to screen (paged)' : 'View all'">
                                        </button>
                                    @endif
                                </div>

                                @if($sec['totalPages'] > 1)
                                    <div x-show="!viewAll" class="flex items-center gap-1">
                                        <button type="button"
                                                @click="prevPage()"
                                                :disabled="currentPage(@js($category)) <= 1"
                                                aria-label="Previous questions page"
                                                class="min-w-[30px] h-[30px] px-2 rounded-token-sm border border-border bg-surface-subtle hover:bg-muted text-xs font-semibold text-foreground disabled:opacity-40 cursor-pointer transition-colors">
                                            &lsaquo;
                                        </button>
                                        @for($pNum = 1; $pNum <= $sec['totalPages']; $pNum++)
                                            <button type="button"
                                                    @click="setPage({{ $pNum }}, @js($category))"
                                                    :class="currentPage(@js($category)) === {{ $pNum }}
                                                        ? 'bg-primary text-on-primary border-primary font-bold shadow-2xs'
                                                        : 'bg-surface hover:bg-surface-subtle text-foreground border-border font-medium'"
                                                    class="min-w-[30px] h-[30px] px-2 rounded-token-sm border text-xs tabular-nums cursor-pointer transition-colors">
                                                {{ $pNum }}
                                            </button>
                                        @endfor
                                        <button type="button"
                                                @click="nextPage()"
                                                :disabled="currentPage(@js($category)) >= {{ $sec['totalPages'] }}"
                                                aria-label="Next questions page"
                                                class="min-w-[30px] h-[30px] px-2 rounded-token-sm border border-border bg-surface-subtle hover:bg-muted text-xs font-semibold text-foreground disabled:opacity-40 cursor-pointer transition-colors">
                                            &rsaquo;
                                        </button>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
