@section('title', 'Student Individual Inventory')
<x-app-layout :fit-viewport="true">
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h1 class="font-heading font-semibold text-base text-foreground leading-tight truncate">
                {{ __('Student Individual Inventory') }}
            </h1>
            @php
                $assignedFormYear = $submission->year_level ?: auth()->user()->getAssignedInventoryYearLevel();
            @endphp
            <p class="text-xs font-medium text-muted-foreground shrink-0">
                {{ __('A.Y. :ay · :year Year', ['ay' => $submission->academic_year, 'year' => $assignedFormYear ?: '']) }}
            </p>
        </div>
    </x-slot>

    @php
        $totalCategories = count($inventoryConfig);
        $totalDisplaySections = $totalCategories + 1;
        $sectionTitles = [0 => 'Consent'];
        $sectionMeta = [];
        $initialAnswers = [];
        $initialChoices = [];
        $initialOtherText = [];
        $initialMulti = [];
        $initialMatrix = [];
        $sectionInstructions = [];
        $pageSize = 3;
        $sIdx = 1;
        $conditionEvaluator = app(\App\Services\QuestionConditionEvaluator::class);
        foreach ($inventoryConfig as $catItem) {
            $sectionTitles[$sIdx] = $catItem->label();
            $catResponses = $existingResponses[$catItem->name] ?? [];
            $initialEval = $conditionEvaluator->evaluateCategory($catItem, $catResponses);
            $initialVisibleSet = array_flip($initialEval['visible_items']);

            $itemNums = [];
            $multiItemNums = [];
            $conditionsMap = [];
            $requiredMap = [];
            $allowedOptionsMap = [];
            $matrixRowsMap = [];
            $partByItem = [];
            $firstUnansweredVisibleIdx = 0;
            $foundUnanswered = false;
            $visiblePos = 0;

            foreach ($catItem->questionItems->values() as $qPos => $qObj) {
                $itemNum = (int) $qObj->item_number;
                $itemNums[] = $itemNum;
                $isReq = (bool) ($qObj->is_required ?? true);
                $requiredMap[$itemNum] = $isReq;

                if ($qObj->question_part_id && $qObj->relationLoaded('part') && $qObj->part) {
                    $partByItem[$itemNum] = [
                        'id' => (int) $qObj->part->id,
                        'title' => (string) $qObj->part->title,
                        'description' => $qObj->part->description ? (string) $qObj->part->description : null,
                    ];
                }

                if ($qObj->relationLoaded('conditions') && $qObj->conditions->isNotEmpty()) {
                    $rulesList = [];
                    foreach ($qObj->conditions as $cond) {
                        $pNum = $cond->parentItem ? (int) $cond->parentItem->item_number : null;
                        if ($pNum !== null) {
                            $rulesList[] = [
                                'group_index' => (int) ($cond->group_index ?? 0),
                                'parent_item_number' => $pNum,
                                'operator' => (string) ($cond->operator ?: 'in'),
                                'trigger_values' => array_values((array) $cond->trigger_values),
                            ];
                        }
                    }
                    if (! empty($rulesList)) {
                        $conditionsMap[$itemNum] = $rulesList;
                    }
                }

                $isInitiallyVisible = isset($initialVisibleSet[$itemNum]);
                $rawOldOrSaved = $isInitiallyVisible
                    ? old('responses.'.$catItem->name.'.'.$qObj->item_number, $catResponses[$qObj->item_number] ?? '')
                    : '';
                $savedVal = is_array($rawOldOrSaved)
                    ? (json_encode($rawOldOrSaved, JSON_UNESCAPED_UNICODE) ?: '')
                    : (string) $rawOldOrSaved;
                $qKey = $catItem->name.'|'.$qObj->item_number;

                if ($qObj->isLikertMatrix()) {
                    $mRows = $qObj->matrixRows();
                    $mRowKeys = array_map(static fn (array $r): string => $r['key'], $mRows);
                    $matrixRowsMap[$itemNum] = $mRowKeys;
                    $decodedM = is_array($rawOldOrSaved)
                        ? $rawOldOrSaved
                        : ($savedVal !== '' ? json_decode($savedVal, true) : null);
                    $cleanM = [];
                    if (is_array($decodedM)) {
                        foreach ($mRowKeys as $rk) {
                            if (isset($decodedM[$rk]) && trim((string) $decodedM[$rk]) !== '') {
                                $cleanM[$rk] = trim((string) $decodedM[$rk]);
                            }
                        }
                    }
                    $initialMatrix[$qKey] = (object) $cleanM;
                    $initialAnswers[$qKey] = ! empty($cleanM) ? (json_encode($cleanM, JSON_UNESCAPED_UNICODE) ?: '') : '';
                    $initialChoices[$qKey] = '';
                    $initialOtherText[$qKey] = '';
                    $initialMulti[$qKey] = [];

                    if ($isInitiallyVisible) {
                        $hasAllRows = ! empty($mRowKeys) && count($cleanM) === count($mRowKeys);
                        if (! $foundUnanswered && $isReq && ! $hasAllRows) {
                            $firstUnansweredVisibleIdx = $visiblePos;
                            $foundUnanswered = true;
                        }
                        $visiblePos++;
                    }
                    continue;
                }

                $qAllowed = $qObj->effectiveOptions($catItem);
                $qAllowMulti = $qObj->allowsMultiple($catItem);
                if ($qAllowMulti) {
                    $multiItemNums[] = $itemNum;
                    $allowedOptionsMap[$itemNum] = $qAllowed;
                }
                $qOtherOpts = array_values(array_filter(
                    $qAllowed,
                    static fn (string $opt): bool => preg_match('/^others?\b/i', trim($opt)) === 1
                ));
                $chosenRadio = $savedVal;
                $otherSpec = '';
                $selectedMulti = [];

                if ($qAllowMulti) {
                    if ($savedVal !== '') {
                        $trimmedSaved = trim($savedVal);
                        if (str_starts_with($trimmedSaved, '[')) {
                            $tokens = json_decode($trimmedSaved, true) ?: [];
                        } elseif (in_array($trimmedSaved, $qAllowed, true)) {
                            $tokens = [$trimmedSaved];
                        } else {
                            $tokens = [];
                            $remaining = $trimmedSaved;
                            $commaOpts = array_values(array_filter($qAllowed, static fn (string $opt): bool => str_contains($opt, ',')));
                            usort($commaOpts, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
                            foreach ($commaOpts as $opt) {
                                if ($remaining === '') {
                                    break;
                                }
                                $pattern = '/(?:^|,\s*)' . preg_quote($opt, '/') . '(?=,|$)/';
                                if (preg_match($pattern, $remaining) === 1) {
                                    $tokens[] = $opt;
                                    $remaining = trim((string) preg_replace($pattern, '', $remaining, 1), " \t\n\r\0\x0B,");
                                }
                            }
                            if ($remaining !== '') {
                                foreach (explode(',', $remaining) as $part) {
                                    $trimmedPart = trim($part);
                                    if ($trimmedPart !== '' && ! in_array($trimmedPart, $tokens, true)) {
                                        $tokens[] = $trimmedPart;
                                    }
                                }
                            }
                        }
                        foreach ((array) $tokens as $tok) {
                            $tokStr = trim((string) $tok);
                            if ($tokStr === '') {
                                continue;
                            }
                            $matchedOtherOpt = null;
                            foreach ($qOtherOpts as $otherOpt) {
                                $prefix = $otherOpt . ':';
                                if (str_starts_with($tokStr, $prefix)) {
                                    $matchedOtherOpt = $otherOpt;
                                    $otherSpec = trim(substr($tokStr, strlen($prefix)));
                                    break;
                                }
                            }
                            if ($matchedOtherOpt !== null) {
                                if (! in_array($matchedOtherOpt, $selectedMulti, true)) {
                                    $selectedMulti[] = $matchedOtherOpt;
                                }
                            } elseif (in_array($tokStr, $qAllowed, true) && ! in_array($tokStr, $selectedMulti, true)) {
                                $selectedMulti[] = $tokStr;
                            }
                        }
                    }
                } else {
                    foreach ($qOtherOpts as $otherOpt) {
                        $prefix = $otherOpt . ':';
                        if (str_starts_with($savedVal, $prefix)) {
                            $chosenRadio = $otherOpt;
                            $otherSpec = trim(substr($savedVal, strlen($prefix)));
                            break;
                        }
                    }
                }

                $initialAnswers[$qKey] = $savedVal;
                $initialChoices[$qKey] = $chosenRadio;
                $initialOtherText[$qKey] = $otherSpec;
                $initialMulti[$qKey] = $selectedMulti;

                if ($isInitiallyVisible) {
                    $hasAns = $savedVal !== '';
                    if (! $foundUnanswered && $isReq && ! $hasAns) {
                        $firstUnansweredVisibleIdx = $visiblePos;
                        $foundUnanswered = true;
                    }
                    $visiblePos++;
                }
            }
            $instText = $catItem->instructions ?: 'Read each item carefully and choose the answer that best applies to you.';
            if ($catItem->name === 'cat') {
                $instText .= ' Indicate how you generally felt during the past two weeks.';
            }
            $sectionInstructions[$catItem->name] = $instText;
            $snappedInitialPage = $foundUnanswered ? (int) (floor($firstUnansweredVisibleIdx / $pageSize) * $pageSize) : 0;
            $sectionMeta[$sIdx] = [
                'code' => $catItem->name,
                'title' => $catItem->label(),
                'count' => count($itemNums),
                'items' => $itemNums,
                'multiItems' => $multiItemNums,
                'conditions' => (object) $conditionsMap,
                'requiredMap' => (object) $requiredMap,
                'allowedOptionsMap' => (object) $allowedOptionsMap,
                'matrixRowsMap' => (object) $matrixRowsMap,
                'partByItem' => (object) $partByItem,
                'initialQ' => $snappedInitialPage,
                'isNumericScale' => ($catItem->scale_min !== null && $catItem->scale_max !== null && $catItem->scale_type !== 'multiple_choice_unscored' && $catItem->scale_type !== 'multiple_choice'),
            ];
            $sIdx++;
        }
    @endphp

    <div x-data="inventoryForm()"
         @keydown.window="handleKeydown($event)"
         class="flex-1 min-h-0 flex flex-col w-full h-full">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Dancing+Script:wght@400..700&display=swap" rel="stylesheet">
        <style>
            .font-dancing { font-family: 'Dancing Script', cursive; }
        </style>

        <!-- Below lg: Slim Top Bar + Bottom Sheet Trigger -->
        <div class="lg:hidden shrink-0 mb-2">
            <div class="bg-surface rounded-token-md border border-border px-3 py-1.5 shadow-2xs">
                <div class="flex items-center justify-between gap-2">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-primary">
                            <span>Section <span x-text="displayStep()">1</span> of <span x-text="totalDisplaySteps()">{{ $totalDisplaySections }}</span></span>
                            <span class="text-muted-foreground">&middot;</span>
                            <span class="tabular-nums text-muted-foreground" x-text="progressPercent() + '%'">0%</span>
                        </div>
                        <p class="text-xs sm:text-sm font-bold text-foreground truncate" x-text="step === 0 ? 'Data Privacy Consent' : currentSectionTitle()">
                            Data Privacy Consent
                        </p>
                    </div>
                    <button type="button"
                            @click="toggleMobileSections()"
                            :aria-expanded="mobileSectionsOpen.toString()"
                            aria-controls="mobile-sections-sheet"
                            class="min-h-[44px] px-3 py-1.5 rounded-token-md border border-border bg-surface-subtle hover:bg-muted text-xs font-semibold text-primary inline-flex items-center gap-1.5 shrink-0 transition-colors cursor-pointer">
                        <span>Sections</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 transition-transform duration-200" :class="mobileSectionsOpen ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>
                </div>
                <div class="mt-1.5 w-full h-1.5 bg-muted rounded-full overflow-hidden" role="progressbar" :aria-valuenow="progressPercent()" aria-valuemin="0" aria-valuemax="100" aria-label="Overall section progress">
                    <div class="h-full bg-primary rounded-full transition-all duration-300" :style="'width: ' + progressPercent() + '%'"></div>
                </div>
            </div>

            <!-- Mobile Bottom Sheet -->
            <div x-show="mobileSectionsOpen"
                 x-cloak
                 class="fixed inset-0 z-50 lg:hidden"
                 role="dialog"
                 aria-modal="true"
                 aria-label="Assessment sections">
                <div class="fixed inset-0 bg-foreground/50"
                     x-transition.opacity
                     @click="mobileSectionsOpen = false"></div>
                <div id="mobile-sections-sheet"
                     class="fixed inset-x-0 bottom-0 z-50 bg-surface rounded-t-2xl border-t border-border shadow-xl max-h-[78dvh] flex flex-col safe-bottom">
                    <div class="pt-2 pb-1 flex justify-center shrink-0" aria-hidden="true">
                        <span class="w-10 h-1 rounded-full bg-border-strong"></span>
                    </div>
                    <div class="px-4 py-2 border-b border-border flex items-center justify-between gap-2 shrink-0">
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-foreground">Assessment Sections</p>
                            <p class="text-xs text-muted-foreground"><span x-text="completedSectionsCount()">0</span> of <span x-text="totalDisplaySteps()">{{ $totalDisplaySections }}</span> sections completed (<span x-text="progressPercent() + '%'">0%</span>)</p>
                        </div>
                        <button type="button" @click="mobileSectionsOpen = false" class="min-h-[44px] min-w-[44px] px-3 text-sm font-semibold text-primary hover:bg-muted rounded-token-md cursor-pointer">
                            Close
                        </button>
                    </div>
                    <div x-ref="mobileRailList" class="flex-1 min-h-0 overflow-y-auto p-2.5 space-y-1">
                        @include('inventory.partials._step_nav', [
                            'variant' => 'mobile',
                            'inventoryConfig' => $inventoryConfig,
                            'totalDisplaySections' => $totalDisplaySections,
                        ])
                    </div>
                </div>
            </div>
        </div>

        <!-- Unified No-Scroll Container: 240px Compact Rail (lg+) + Active Question Stage -->
        <div class="flex-1 min-h-0 bg-surface rounded-2xl border border-border shadow-xs overflow-hidden flex flex-col lg:flex-row">

            <!-- Desktop Compact Section Rail (240px = lg:w-60, no text pills) -->
            <aside aria-label="Assessment Sections" class="hidden lg:flex lg:flex-col lg:w-[260px] shrink-0 border-r border-border bg-white h-full overflow-hidden">
                <div class="px-3.5 py-3 border-b border-border bg-surface shrink-0">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold text-muted-foreground uppercase tracking-wider">Sections</span>
                        <span class="text-xs font-bold text-primary tabular-nums" x-text="'Section ' + displayStep() + ' of ' + totalDisplaySteps()">Section 1 of {{ $totalDisplaySections }}</span>
                    </div>
                    <div class="mt-2 space-y-1">
                        <div class="flex items-center justify-between text-[11px] font-medium text-muted-foreground">
                            <span><span x-text="completedSectionsCount()">0</span> of <span x-text="totalDisplaySteps()">{{ $totalDisplaySections }}</span> sections completed</span>
                            <span class="tabular-nums font-semibold" x-text="progressPercent() + '%'">0%</span>
                        </div>
                        <div class="w-full h-1.5 bg-muted rounded-full overflow-hidden">
                            <div class="h-full bg-primary rounded-full transition-all duration-300" :style="'width: ' + progressPercent() + '%'"></div>
                        </div>
                    </div>
                </div>

                <div x-ref="desktopRailList" class="flex-1 min-h-0 overflow-y-auto p-2 space-y-0.5 focus:outline-none">
                    @include('inventory.partials._step_nav', [
                        'variant' => 'rail',
                        'inventoryConfig' => $inventoryConfig,
                        'totalDisplaySections' => $totalDisplaySections,
                    ])
                </div>
            </aside>

            <!-- RIGHT STAGE: Active Section / Question -->
            <div class="flex-1 min-w-0 min-h-0 flex flex-col bg-surface">
                <form id="inventoryForm" method="POST" action="{{ route('inventory.store') }}" novalidate @change="handleFormChange($event)" @keydown.enter="if ($event.target.tagName === 'INPUT' && $event.target.type === 'text') { $event.preventDefault(); nextQuestion(); }" class="flex-1 min-h-0 flex flex-col">
                    @csrf
                    <template x-for="entry in clearedItemEntries()" :key="entry.key">
                        <input type="hidden" :name="'cleared_items[' + entry.category + '][]'" :value="entry.itemNumber">
                    </template>

                    <!-- Server Error Alert (if redirected back on final submit) -->
                    @if ($errors->any())
                        <div class="mx-3 sm:mx-5 mt-2 bg-destructive-subtle border-l-4 border-destructive text-destructive-foreground px-3 py-2 rounded-r-token-md shrink-0" role="alert">
                            <p class="text-xs sm:text-sm font-medium">Please complete all required fields before submitting.</p>
                        </div>
                    @endif

                    <!-- Dynamic Validation Error Banner -->
                    <div x-ref="errorAlert"
                         tabindex="-1"
                         aria-live="assertive"
                         x-show="errorMessage && errorMessage !== 'question'"
                         x-cloak
                         class="mx-3 sm:mx-5 mt-2 bg-destructive-subtle border-l-4 border-destructive text-destructive-foreground px-3 py-2 rounded-r-token-md shrink-0 focus:outline-none"
                         role="alert">
                        <p class="text-xs sm:text-sm font-medium" x-text="errorMessageText()"></p>
                    </div>

                    <!-- ==================== SECTION 1 (Internal Step 0): CONSENT ==================== -->
                    <div x-show="step === 0" x-cloak data-category="consent" class="flex-1 min-h-0 flex flex-col">
                        <!-- Thin Consent Header -->
                        <div class="px-3.5 sm:px-5 py-2.5 border-b border-border flex items-center justify-between gap-2 shrink-0 bg-surface">
                            <div class="min-w-0">
                                <p class="text-xs sm:text-sm font-semibold text-primary truncate">
                                    Section 1 of {{ $totalDisplaySections }} &middot; Data Privacy Consent
                                </p>
                                <p class="text-[11px] sm:text-xs text-muted-foreground truncate">
                                    Review the RA 10173 privacy notice, check the agreement box, and sign to begin.
                                </p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <!-- Sub-step indicator on narrow mobile (< md) -->
                                <div class="md:hidden shrink-0 inline-flex items-center gap-1 text-[11px] font-semibold text-primary bg-primary-subtle px-2.5 py-1 rounded-full border border-primary/20">
                                    <span x-text="consentSubStep === 'agree' ? '1 / 2 · Agree' : '2 / 2 · Sign'">1 / 2 · Agree</span>
                                </div>
                            </div>
                        </div>

                        <!-- Consent Body -->
                        <div class="flex-1 min-h-0 flex flex-col justify-between px-3.5 sm:px-6 py-2.5 sm:py-3.5 gap-2.5 sm:gap-3 overflow-hidden">
                            <!-- Part 1: Bounded Legal Text Scroll Box + Agreement Checkbox -->
                            <div x-show="isDesktopConsent || consentSubStep === 'agree'"
                                 class="flex-1 md:flex-initial min-h-0 flex flex-col gap-2.5">
                                <div tabindex="0"
                                     role="region"
                                     aria-label="Data Privacy Act of 2012 notice"
                                     class="flex-1 md:flex-initial md:max-h-[135px] xl:max-h-[175px] min-h-[76px] overflow-y-auto bg-surface-subtle px-3.5 py-2.5 sm:px-4 sm:py-3 rounded-token-md border border-border text-xs sm:text-sm text-foreground/90 leading-relaxed space-y-2">
                                    <p class="font-bold text-foreground">Data Privacy Consent (RA 10173)</p>
                                    <p>In accordance with the Data Privacy Act of 2012 (RA 10173), I hereby grant my explicit consent to the City College of Tagaytay Guidance Office to collect, use, process, and disclose my personal data, including demographic profile, contact details, educational background, and psychological assessment results.</p>
                                    <p>I understand that this information will be used strictly for academic, guidance, and counseling purposes, aiming to support my well-being and development as a student.</p>
                                    <p>I agree to keep my information updated and acknowledge that my data will be handled with strict confidentiality and security.</p>
                                </div>

                                <label class="shrink-0 min-h-[44px] flex items-center gap-3 px-3.5 py-2 bg-primary-subtle/60 border-2 border-primary/25 rounded-token-md cursor-pointer hover:bg-primary-subtle has-[:checked]:border-primary has-[:checked]:bg-primary-subtle focus-within:ring-2 focus-within:ring-primary transition-colors">
                                    <input type="checkbox"
                                           x-model="consentChecked"
                                           @change="if (errorMessage === 'consent') errorMessage = ''"
                                           name="consent_checkbox"
                                           class="w-5 h-5 text-primary focus:ring-primary border-border-strong rounded shrink-0 cursor-pointer">
                                    <span class="text-xs sm:text-sm text-foreground font-semibold leading-snug">
                                        I have read, understood, and agree to the above data privacy terms in accordance with RA 10173.
                                    </span>
                                </label>
                            </div>

                            <!-- Part 2: Signature Tabs + Pad / Typed Input -->
                            <div x-show="isDesktopConsent || consentSubStep === 'sign'"
                                 x-cloak
                                 class="flex-1 md:flex-initial min-h-0 flex flex-col justify-center">
                                <div class="flex flex-wrap items-center justify-between gap-2 mb-2 shrink-0">
                                    <div role="tablist" aria-label="Signature method" class="inline-flex items-center rounded-token-md bg-muted p-0.5 border border-border">
                                        <button type="button"
                                                role="tab"
                                                :aria-selected="(signatureType === 'drawn').toString()"
                                                @click="signatureType = 'drawn'; $nextTick(() => ensureSignaturePad())"
                                                :class="signatureType === 'drawn' ? 'bg-surface text-primary font-bold shadow-2xs' : 'text-muted-foreground hover:text-foreground font-medium'"
                                                class="min-h-[44px] px-3 py-1.5 rounded-token-sm text-xs sm:text-sm transition-colors cursor-pointer">
                                            Draw Signature
                                        </button>
                                        <button type="button"
                                                role="tab"
                                                :aria-selected="(signatureType === 'typed').toString()"
                                                @click="signatureType = 'typed'; updateTypedSignature()"
                                                :class="signatureType === 'typed' ? 'bg-surface text-primary font-bold shadow-2xs' : 'text-muted-foreground hover:text-foreground font-medium'"
                                                class="min-h-[44px] px-3 py-1.5 rounded-token-sm text-xs sm:text-sm transition-colors cursor-pointer">
                                            Type Signature
                                        </button>
                                    </div>

                                    <button type="button"
                                            x-show="signatureType === 'drawn'"
                                            @click="clearSignature()"
                                            class="min-h-[44px] px-3 py-1.5 text-xs sm:text-sm font-semibold bg-surface-subtle text-foreground rounded-token-md border border-border hover:bg-muted cursor-pointer">
                                        Clear Signature
                                    </button>
                                </div>

                                <input type="hidden" name="signature_type" :value="signatureType">
                                <input type="hidden" name="signature_data" :value="signatureData">
                                <input type="hidden" name="signature_font" :value="signatureFont">

                                <div x-show="signatureType === 'drawn'">
                                    <div class="border border-border-strong bg-white rounded-token-md shadow-inner relative overflow-hidden" style="touch-action: none;">
                                        <canvas id="signature-pad" class="w-full h-[112px] sm:h-[124px] cursor-crosshair block"></canvas>
                                    </div>
                                </div>

                                <div x-show="signatureType === 'typed'" x-cloak>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5 items-center">
                                        <div>
                                            <label for="typed_signature_name" class="block text-xs font-semibold text-foreground mb-1 label-required">Type your full name</label>
                                            <input id="typed_signature_name"
                                                   type="text"
                                                   x-model="typedName"
                                                   @input="updateTypedSignature()"
                                                   class="w-full min-h-[44px] rounded-token-md border-border-strong bg-surface focus:ring-primary focus:border-primary text-sm"
                                                   placeholder="Juan Dela Cruz">
                                        </div>
                                        <div class="px-4 py-2 bg-surface-subtle border border-border rounded-token-md flex items-center justify-center min-h-[72px] shadow-inner">
                                            <span x-text="typedName" class="font-dancing text-2xl sm:text-3xl text-primary empty:hidden break-all text-center"></span>
                                            <span x-show="!typedName" class="text-muted-foreground italic text-xs">Signature Preview</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Consent Bottom Action Bar -->
                        <div class="px-3.5 sm:px-6 py-2.5 border-t border-border bg-surface shrink-0 flex items-center justify-between gap-2">
                            <!-- Mobile (< md): sub-screen navigation -->
                            <div class="flex md:hidden items-center justify-between gap-2 w-full">
                                <template x-if="consentSubStep === 'agree'">
                                    <div class="flex items-center justify-end gap-2 w-full">
                                        <template x-if="maxStep > 0">
                                            <button type="button" @click="goToStep(maxStep)" class="btn-secondary min-h-[44px] px-3.5 text-xs cursor-pointer">
                                                Resume &rarr;
                                            </button>
                                        </template>
                                        <button type="button"
                                                @click="openMobileSignStep()"
                                                :disabled="!consentChecked"
                                                class="btn-primary min-h-[44px] px-5 text-xs sm:text-sm flex-1 justify-center disabled:opacity-50 cursor-pointer">
                                            Continue to Sign &rarr;
                                        </button>
                                    </div>
                                </template>
                                <template x-if="consentSubStep === 'sign'">
                                    <div class="flex items-center justify-between gap-2 w-full">
                                        <button type="button" @click="consentSubStep = 'agree'" class="btn-secondary min-h-[44px] px-4 text-xs sm:text-sm cursor-pointer">
                                            &larr; Back
                                        </button>
                                        <button type="button"
                                                @click="nextStep('consent')"
                                                :disabled="!consentChecked || isSubmitting"
                                                class="btn-primary min-h-[44px] px-5 text-xs sm:text-sm flex-1 justify-center disabled:opacity-50 cursor-pointer">
                                            <span x-show="!isSubmitting">Save &amp; Continue &rarr;</span>
                                            <span x-show="isSubmitting" x-cloak>Validating&hellip;</span>
                                        </button>
                                    </div>
                                </template>
                            </div>

                            <!-- Tablet / Desktop (md+): single-screen footer -->
                            <div class="hidden md:flex items-center justify-between gap-3 w-full">
                                <p class="text-xs text-muted-foreground truncate">
                                    <span x-show="!consentChecked">Check the agreement box and sign above to continue.</span>
                                    <span x-show="consentChecked" x-cloak class="text-success-foreground font-semibold">&#10003; Privacy agreement checked</span>
                                </p>
                                <div class="flex items-center gap-2.5 shrink-0">
                                    <template x-if="maxStep > 0">
                                        <button type="button" @click="goToStep(maxStep)" class="btn-secondary min-h-[44px] px-4 text-sm cursor-pointer">
                                            Return to Current Section &rarr;
                                        </button>
                                    </template>
                                    <button type="button"
                                            @click="nextStep('consent')"
                                            :disabled="!consentChecked || isSubmitting"
                                            class="btn-primary min-h-[44px] px-6 text-sm disabled:opacity-50 cursor-pointer">
                                        <span x-show="!isSubmitting">Save &amp; Continue &rarr;</span>
                                        <span x-show="isSubmitting" x-cloak>Validating&hellip;</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ==================== SECTIONS 2..N: ONE QUESTION AT A TIME ==================== -->
                    @php $stepIndex = 1; @endphp
                    @foreach($inventoryConfig as $data)
                        @php
                            $sectionTitle = $data->label();
                            $displayNum = $stepIndex + 1;
                            $sectionPrimaryName = $sectionTitle;
                            $sectionShortCode = null;
                            if (preg_match('/^(.+?)\s*\(([^)]+)\)$/', $sectionTitle, $matches)) {
                                $sectionPrimaryName = trim($matches[1]);
                                $sectionShortCode = trim($matches[2]);
                            }
                            $qItems = $data->questionItems->values();
                            $qTotal = $qItems->count();
                            $instructionText = $sectionInstructions[$data->name] ?? 'Read each item carefully and choose the answer that best applies to you.';
                        @endphp
                        <div x-show="step === {{ $stepIndex }}"
                             x-cloak
                             data-category="{{ $data->name }}"
                             class="flex-1 min-h-0 flex flex-col">

                            <!-- Clean 1-line Section + Question Header -->
                            <div class="px-4 sm:px-6 py-2.5 sm:py-3 border-b border-border bg-surface shrink-0">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="min-w-0 flex-1">
                                        <p class="hidden lg:block text-xs sm:text-sm font-semibold text-primary truncate" title="{{ $sectionTitle }}">
                                            Section {{ $displayNum }} of {{ $totalDisplaySections }} &middot; {{ $sectionTitle }}
                                            @if($sectionShortCode)
                                                <span class="sr-only">{{ $sectionShortCode }}</span>
                                            @endif
                                        </p>
                                        <p class="lg:hidden text-xs font-semibold text-primary truncate" title="{{ $sectionPrimaryName }}">
                                            {{ $sectionPrimaryName }}
                                        </p>
                                    </div>
                                    <div class="shrink-0 flex items-center gap-2 sm:gap-3">
                                        <button type="button"
                                                @click="toggleInstructions('{{ $data->name }}')"
                                                :aria-expanded="isInstructionsVisible('{{ $data->name }}').toString()"
                                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-token-sm border border-border bg-surface-subtle hover:bg-muted text-[11px] sm:text-xs font-medium text-foreground transition-colors cursor-pointer">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-primary shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a.75.75 0 000 1.5h.253a.75.75 0 01.244.304l-.459 2.066A1.75 1.75 0 0010.747 15H11a.75.75 0 000-1.5h-.253a.75.75 0 01-.244-.304l.459-2.066A1.75 1.75 0 009.253 9H9z" clip-rule="evenodd" />
                                            </svg>
                                            <span>Instructions</span>
                                        </button>
                                        <span class="text-xs sm:text-sm font-bold text-foreground tabular-nums"
                                              x-text="questionRangeLabel(visibleCountForStep({{ $stepIndex }}))">
                                            @if($qTotal <= 1)
                                                Question 1 of {{ $qTotal }}
                                            @else
                                                Questions 1&ndash;{{ min($pageSize, $qTotal) }} of {{ $qTotal }}
                                            @endif
                                        </span>
                                    </div>
                                </div>
                                <div class="mt-2 w-full h-1.5 bg-muted rounded-full overflow-hidden" role="progressbar" :aria-valuenow="Math.min(Math.max(1, visibleCountForStep({{ $stepIndex }})), qIndex + pageSize)" aria-valuemin="1" :aria-valuemax="Math.max(1, visibleCountForStep({{ $stepIndex }}))" aria-label="Section question progress">
                                    <div class="h-full bg-primary rounded-full transition-all duration-200" :style="'width: ' + questionProgressPercent(Math.max(1, visibleCountForStep({{ $stepIndex }}))) + '%'"></div>
                                </div>
                            </div>

                            <!-- 3-Questions-Per-Page Stage (only element that scrolls internally if content exceeds viewport) -->
                            <div x-ref="stage_{{ $stepIndex }}"
                                 class="flex-1 min-h-0 overflow-y-auto px-4 sm:px-6 lg:px-8 py-4 sm:py-6 flex flex-col">
                                <div class="w-full max-w-3xl mx-auto my-auto flex flex-col gap-4 sm:gap-5">
                                    <!-- Dismissible Section Instructions Note -->
                                    <div x-show="isInstructionsVisible('{{ $data->name }}')"
                                         x-cloak
                                         class="shrink-0 bg-primary-subtle/70 border border-primary/20 rounded-token-md px-4 py-3.5 flex items-start justify-between gap-4">
                                        <div class="min-w-0 text-xs sm:text-sm text-foreground leading-relaxed">
                                            <span class="font-semibold text-primary">Instructions:</span>
                                            <span>{{ $instructionText }}</span>
                                        </div>
                                        <button type="button"
                                                @click="dismissInstructions('{{ $data->name }}')"
                                                aria-label="Dismiss instructions"
                                                class="shrink-0 text-xs font-medium text-primary hover:underline px-1.5 py-0.5 cursor-pointer">
                                            Dismiss
                                        </button>
                                    </div>

                                    @foreach($qItems as $qIdx => $item)
                                        @php
                                            $isTextItem = $item->isTextResponse();
                                            $isLikertMatrixItem = $item->isLikertMatrix();
                                            $isLikertScaleItem = $item->isLikertScale();
                                            $isExplicitChoice = in_array($item->response_type, ['multiple_choice', 'multiple_select'], true);
                                            $itemOptions = $item->effectiveOptions($data);
                                            $isMultiSelect = $item->allowsMultiple($data);
                                            $isMc = ! $isTextItem && ! $isLikertMatrixItem && ! $isLikertScaleItem && ($isExplicitChoice || $isMultiSelect || $data->scale_type === 'multiple_choice_unscored' || $data->scale_type === 'multiple_choice' || ($data->scale_min === null && !empty($itemOptions)));
                                            $rawItemOldOrSaved = old('responses.'.$data->name.'.'.$item->item_number, $existingResponses[$data->name][$item->item_number] ?? '');
                                            $savedValue = is_array($rawItemOldOrSaved)
                                                ? (json_encode($rawItemOldOrSaved, JSON_UNESCAPED_UNICODE) ?: '')
                                                : (string) $rawItemOldOrSaved;
                                            $itemPart = $item->question_part_id && $item->relationLoaded('part') ? $item->part : null;
                                        @endphp
                                        @if($itemPart)
                                            <div x-show="shouldShowPartHeader({{ $stepIndex }}, {{ $item->item_number }})"
                                                 x-cloak
                                                 class="rounded-token-md border-l-4 border-primary bg-primary-subtle/40 px-4 py-3">
                                                <h3 class="text-sm sm:text-base font-heading font-bold text-foreground">{{ $itemPart->title }}</h3>
                                                @if($itemPart->description)
                                                    <p class="text-xs sm:text-sm text-foreground/80 mt-0.5 leading-relaxed">{{ $itemPart->description }}</p>
                                                @endif
                                            </div>
                                        @endif
                                        <div x-show="isItemVisibleOnCurrentPage({{ $stepIndex }}, {{ $item->item_number }})"
                                             x-cloak
                                             :class="hasQuestionError('{{ $data->name }}', {{ $item->item_number }}) ? 'border-border border-l-4 border-l-destructive bg-destructive-subtle/15' : 'border-border/80 bg-surface'"
                                             class="rounded-token-lg border p-5 sm:p-6 transition-colors">
                                            <fieldset data-q-index="{{ $qIdx }}"
                                                      data-item-number="{{ $item->item_number }}"
                                                      tabindex="-1"
                                                      :aria-invalid="hasQuestionError('{{ $data->name }}', {{ $item->item_number }}).toString()"
                                                      :aria-describedby="hasQuestionError('{{ $data->name }}', {{ $item->item_number }}) ? 'question-inline-error-{{ $data->name }}-{{ $item->item_number }}' : null"
                                                      class="border-0 p-0 m-0 min-w-0 block focus:outline-none">
                                                <legend class="w-full p-0 m-0 mb-3.5 sm:mb-4">
                                                    <div class="flex items-start gap-3 text-sm sm:text-base lg:text-lg font-semibold text-foreground leading-snug break-words">
                                                        <span class="shrink-0 inline-flex items-center justify-center w-6 h-6 sm:w-7 sm:h-7 rounded-full bg-primary-subtle text-primary border border-primary/20 font-bold text-xs tabular-nums mt-0.5">{{ $item->item_number }}</span>
                                                        <div class="min-w-0 flex-1">
                                                            <span>{{ $item->prompt }}</span>
                                                            @if($item->subcategory)
                                                                <span class="inline-block ml-1.5 px-2 py-0.5 bg-surface-subtle text-muted-foreground text-[11px] font-semibold rounded-token-sm border border-border align-middle">
                                                                    {{ $item->subcategory->name }}
                                                                </span>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </legend>

                                            <input type="hidden"
                                                   id="timing_{{ $data->name }}_{{ $item->item_number }}"
                                                   name="timings[{{ $data->name }}][{{ $item->item_number }}]"
                                                   value="{{ $existingTimings[$data->name][$item->item_number] ?? 0 }}">

                                            <!-- Answer Options -->
                                            <div class="mt-3.5 sm:mt-4">
                                                @if($isLikertMatrixItem)
                                                    @php
                                                        $matrixScale = $item->effectiveScaleConfig($data);
                                                        $matrixMin = (int) ($matrixScale['scale_min'] ?? 1);
                                                        $matrixMax = (int) ($matrixScale['scale_max'] ?? 5);
                                                        $matrixLabels = is_array($matrixScale['scale_labels'] ?? null) ? $matrixScale['scale_labels'] : [];
                                                        $matrixRows = $item->matrixRows();
                                                    @endphp
                                                    @foreach($matrixRows as $mRow)
                                                        <input type="hidden"
                                                               name="responses[{{ $data->name }}][{{ $item->item_number }}][{{ $mRow['key'] }}]"
                                                               :value="(matrixAnswers['{{ $data->name }}|{{ $item->item_number }}'] || {})['{{ $mRow['key'] }}'] ?? ''">
                                                    @endforeach

                                                    <!-- Desktop / Tablet Matrix Table -->
                                                    <div class="hidden md:block overflow-x-auto rounded-token-md border border-border">
                                                        <table class="min-w-full divide-y divide-border text-sm">
                                                            <thead class="bg-surface-subtle">
                                                                <tr>
                                                                    <th scope="col" class="px-4 py-3 text-left text-xs font-bold uppercase tracking-wider text-muted-foreground">Statement</th>
                                                                    @for($sVal = $matrixMin; $sVal <= $matrixMax; $sVal++)
                                                                        @php $sLbl = (string) ($matrixLabels[(string) $sVal] ?? $matrixLabels[$sVal] ?? ''); @endphp
                                                                        <th scope="col" class="px-2 py-3 text-center text-xs font-semibold text-foreground min-w-[68px]">
                                                                            <div class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-surface border border-primary/30 text-primary font-bold tabular-nums">{{ $sVal }}</div>
                                                                            @if($sLbl !== '')
                                                                                <div class="text-[11px] font-medium text-muted-foreground mt-1 leading-tight">{{ $sLbl }}</div>
                                                                            @endif
                                                                        </th>
                                                                    @endfor
                                                                </tr>
                                                            </thead>
                                                            <tbody class="divide-y divide-border/70 bg-surface">
                                                                @foreach($matrixRows as $mRow)
                                                                    <tr class="hover:bg-surface-subtle/50 transition-colors">
                                                                        <td class="px-4 py-3 text-sm font-medium text-foreground">{{ $mRow['label'] }}</td>
                                                                        @for($sVal = $matrixMin; $sVal <= $matrixMax; $sVal++)
                                                                            <td class="px-2 py-2.5 text-center">
                                                                                <label class="inline-flex items-center justify-center min-w-[44px] min-h-[44px] cursor-pointer rounded-token-sm hover:bg-primary-subtle/50">
                                                                                    <input type="radio"
                                                                                           name="matrix_desktop[{{ $data->name }}][{{ $item->item_number }}][{{ $mRow['key'] }}]"
                                                                                           value="{{ $sVal }}"
                                                                                           data-matrix-item="{{ $data->name }}|{{ $item->item_number }}"
                                                                                           :checked="isMatrixSelected('{{ $data->name }}', {{ $item->item_number }}, '{{ $mRow['key'] }}', '{{ $sVal }}')"
                                                                                           @change="onMatrixSelect('{{ $data->name }}', {{ $item->item_number }}, '{{ $mRow['key'] }}', '{{ $sVal }}')"
                                                                                           aria-label="{{ $mRow['label'] }} — {{ $sVal }}"
                                                                                           class="w-4 h-4 text-primary border-border-strong focus:ring-primary cursor-pointer">
                                                                                </label>
                                                                            </td>
                                                                        @endfor
                                                                    </tr>
                                                                @endforeach
                                                            </tbody>
                                                        </table>
                                                    </div>

                                                    <!-- Mobile Stacked Matrix Cards -->
                                                    <div class="md:hidden space-y-3">
                                                        @foreach($matrixRows as $mRow)
                                                            <div class="p-3.5 rounded-token-md border border-border bg-surface-subtle/30 space-y-2.5">
                                                                <p class="text-xs sm:text-sm font-semibold text-foreground">{{ $mRow['label'] }}</p>
                                                                <div class="grid grid-cols-3 gap-2">
                                                                    @for($sVal = $matrixMin; $sVal <= $matrixMax; $sVal++)
                                                                        @php $sLbl = (string) ($matrixLabels[(string) $sVal] ?? $matrixLabels[$sVal] ?? ''); @endphp
                                                                        <label :class="isMatrixSelected('{{ $data->name }}', {{ $item->item_number }}, '{{ $mRow['key'] }}', '{{ $sVal }}') ? 'bg-primary-subtle border-primary ring-1 ring-primary text-foreground' : 'bg-surface border-border text-muted-foreground'"
                                                                               class="flex flex-col items-center justify-center text-center min-h-[48px] px-2 py-1.5 rounded-token-sm border cursor-pointer transition-colors">
                                                                            <input type="radio"
                                                                                   name="matrix_mobile[{{ $data->name }}][{{ $item->item_number }}][{{ $mRow['key'] }}]"
                                                                                   value="{{ $sVal }}"
                                                                                   data-matrix-item="{{ $data->name }}|{{ $item->item_number }}"
                                                                                   :checked="isMatrixSelected('{{ $data->name }}', {{ $item->item_number }}, '{{ $mRow['key'] }}', '{{ $sVal }}')"
                                                                                   @change="onMatrixSelect('{{ $data->name }}', {{ $item->item_number }}, '{{ $mRow['key'] }}', '{{ $sVal }}')"
                                                                                   class="sr-only">
                                                                            <span class="text-xs font-bold tabular-nums">{{ $sVal }}</span>
                                                                            @if($sLbl !== '')
                                                                                <span class="text-[10px] leading-tight line-clamp-2 mt-0.5">{{ \Illuminate\Support\Str::limit($sLbl, 24) }}</span>
                                                                            @endif
                                                                        </label>
                                                                    @endfor
                                                                </div>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                @elseif($isMc && !empty($itemOptions))
                                                    @php
                                                        $optCount = count($itemOptions);
                                                        $maxOptLen = $optCount > 0 ? max(array_map(static fn ($o) => mb_strlen((string) $o), $itemOptions)) : 0;
                                                        $mcGridCols = match (true) {
                                                            $optCount === 2 => 'grid-cols-2',
                                                            $optCount === 3 && $maxOptLen <= 18 => 'grid-cols-1 sm:grid-cols-3',
                                                            $optCount > 2 => 'grid-cols-1 sm:grid-cols-2',
                                                            default => 'grid-cols-1',
                                                        };
                                                        $hasOtherOption = false;
                                                        foreach ($itemOptions as $optCandidate) {
                                                            if (preg_match('/^others?\b/i', trim((string) $optCandidate)) === 1) {
                                                                $hasOtherOption = true;
                                                                break;
                                                            }
                                                        }
                                                        $savedChoice = $initialChoices[$data->name.'|'.$item->item_number] ?? $savedValue;
                                                        $savedMultiList = $initialMulti[$data->name.'|'.$item->item_number] ?? [];
                                                    @endphp
                                                    @if($isMultiSelect)
                                                        <p class="text-[11px] sm:text-xs font-medium text-primary/90 mb-2">Select all that apply (you may choose more than one).</p>
                                                    @endif
                                                    @if($hasOtherOption || $isMultiSelect)
                                                        <input type="hidden"
                                                               name="responses[{{ $data->name }}][{{ $item->item_number }}]"
                                                               :value="answers['{{ $data->name }}|{{ $item->item_number }}'] ?? ''">
                                                    @endif
                                                    <div class="grid {{ $mcGridCols }} gap-3">
                                                        @foreach($itemOptions as $optionIndex => $optionText)
                                                            @php
                                                                $optionStr = (string) $optionText;
                                                                $optionIsChecked = $isMultiSelect
                                                                    ? in_array($optionStr, $savedMultiList, true)
                                                                    : ($savedChoice === $optionStr);
                                                            @endphp
                                                            <label :class="{{ $isMultiSelect ? "isMultiSelected('{$data->name}', {$item->item_number}, " . \Illuminate\Support\Js::from($optionStr) . ')' : "isSelected('{$data->name}', {$item->item_number}, " . \Illuminate\Support\Js::from($optionStr) . ')' }} ? 'bg-primary-subtle border-primary ring-1 ring-primary' : 'border-border bg-surface hover:bg-surface-subtle hover:border-border-strong'"
                                                                   class="group flex items-center justify-between gap-3 min-h-[48px] px-4 py-2.5 sm:py-3 border rounded-token-md cursor-pointer transition-colors focus-within:ring-2 focus-within:ring-primary">
                                                                <div class="flex items-center gap-2.5 min-w-0">
                                                                    <input type="{{ $isMultiSelect ? 'checkbox' : 'radio' }}"
                                                                           name="{{ ($hasOtherOption || $isMultiSelect) ? 'choice_responses' : 'responses' }}[{{ $data->name }}][{{ $item->item_number }}]{{ $isMultiSelect ? '[]' : '' }}"
                                                                           value="{{ $optionStr }}"
                                                                           data-key-index="{{ $optionIndex + 1 }}"
                                                                           data-category="{{ $data->name }}"
                                                                           data-item-number="{{ $item->item_number }}"
                                                                           @if($isMultiSelect) data-multi-select="true" @endif
                                                                           @if($hasOtherOption) data-has-other="true" @endif
                                                                           :checked="{{ $isMultiSelect ? "isMultiSelected('{$data->name}', {$item->item_number}, " . \Illuminate\Support\Js::from($optionStr) . ')' : "isSelected('{$data->name}', {$item->item_number}, " . \Illuminate\Support\Js::from($optionStr) . ')' }}"
                                                                           class="w-4 h-4 text-primary border-border-strong focus:ring-primary focus:ring-offset-0 shrink-0 cursor-pointer {{ $isMultiSelect ? 'rounded' : '' }}"
                                                                           {{ $optionIsChecked ? 'checked' : '' }}>
                                                                    @if($optionIndex < 9)
                                                                        <span :class="{{ $isMultiSelect ? "isMultiSelected('{$data->name}', {$item->item_number}, " . \Illuminate\Support\Js::from($optionStr) . ')' : "isSelected('{$data->name}', {$item->item_number}, " . \Illuminate\Support\Js::from($optionStr) . ')' }} ? 'bg-primary text-on-primary' : 'bg-muted text-muted-foreground'"
                                                                              class="hidden sm:inline-flex items-center justify-center w-5 h-5 rounded text-[11px] font-bold shrink-0 tabular-nums transition-colors"
                                                                              aria-hidden="true">{{ $optionIndex + 1 }}</span>
                                                                    @endif
                                                                    <span class="text-xs sm:text-sm text-foreground font-medium break-words leading-snug">{{ $optionStr }}</span>
                                                                </div>
                                                                <span :class="{{ $isMultiSelect ? "isMultiSelected('{$data->name}', {$item->item_number}, " . \Illuminate\Support\Js::from($optionStr) . ')' : "isSelected('{$data->name}', {$item->item_number}, " . \Illuminate\Support\Js::from($optionStr) . ')' }} ? 'inline-flex' : 'hidden'"
                                                                      class="items-center justify-center w-5 h-5 rounded-full bg-primary text-on-primary shrink-0"
                                                                      aria-hidden="true">
                                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" viewBox="0 0 20 20" fill="currentColor">
                                                                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                                                                    </svg>
                                                                </span>
                                                            </label>
                                                        @endforeach
                                                    </div>
                                                    @if($hasOtherOption)
                                                        <div x-show="isOtherChoiceSelected('{{ $data->name }}', {{ $item->item_number }})"
                                                             x-cloak
                                                             x-transition.opacity.duration.150ms
                                                             class="mt-3 pt-3 border-t border-border/60">
                                                            <label for="other_spec_{{ $data->name }}_{{ $item->item_number }}"
                                                                   class="block text-xs sm:text-sm font-semibold text-foreground mb-1.5 label-required">
                                                                Please specify
                                                            </label>
                                                            <input id="other_spec_{{ $data->name }}_{{ $item->item_number }}"
                                                                   type="text"
                                                                   maxlength="220"
                                                                   :value="otherTexts['{{ $data->name }}|{{ $item->item_number }}'] ?? ''"
                                                                   @input="onOtherSpecifyInput('{{ $data->name }}', {{ $item->item_number }}, $event.target.value)"
                                                                   class="input-field w-full min-h-[44px] text-sm"
                                                                   placeholder="Please specify...">
                                                        </div>
                                                    @endif
                                                @elseif($isLikertScaleItem || (! $isTextItem && $data->scale_min !== null && $data->scale_max !== null))
                                                    @php
                                                        $itemScaleConfig = $item->effectiveScaleConfig($data);
                                                        $renderScaleMin = (int) ($itemScaleConfig['scale_min'] ?? $data->scale_min ?? 1);
                                                        $renderScaleMax = (int) ($itemScaleConfig['scale_max'] ?? $data->scale_max ?? 5);
                                                        $scaleLabels = is_array($itemScaleConfig['scale_labels'] ?? null) ? $itemScaleConfig['scale_labels'] : ($data->scale_labels ?? []);
                                                        if (empty($scaleLabels) && ! $isLikertScaleItem) {
                                                            $lowerName = strtolower($data->name);
                                                            if ($lowerName === 'dass21') $scaleLabels = [0 => 'Did not apply', 1 => 'Some degree', 2 => 'Considerable', 3 => 'Very much'];
                                                            elseif ($lowerName === 'erq') $scaleLabels = [1 => 'Strongly disagree', 4 => 'Neutral', 7 => 'Strongly agree'];
                                                            elseif ($lowerName === 'ars30') $scaleLabels = [1 => 'Not like me', 5 => 'Very much like me'];
                                                            elseif ($lowerName === 'cat') $scaleLabels = [1 => 'Not at all', 4 => 'Somewhat', 7 => 'Very much'];
                                                            elseif ($lowerName === 'ffmq') $scaleLabels = [1 => 'Never / rarely true', 5 => 'Very often / always'];
                                                        }
                                                        $scaleCount = ($renderScaleMax - $renderScaleMin) + 1;
                                                        $mobileCols = $scaleCount <= 4 ? 'grid-cols-2' : 'grid-cols-3';
                                                        $desktopCols = match ($scaleCount) {
                                                            2 => 'sm:grid-cols-2',
                                                            3 => 'sm:grid-cols-3',
                                                            4 => 'sm:grid-cols-4',
                                                            5 => 'sm:grid-cols-5',
                                                            6 => 'sm:grid-cols-6',
                                                            7 => 'sm:grid-cols-7',
                                                            default => 'sm:grid-cols-4',
                                                        };
                                                    @endphp
                                                    <div class="grid {{ $mobileCols }} {{ $desktopCols }} gap-2">
                                                        @for($i = $renderScaleMin; $i <= $renderScaleMax; $i++)
                                                            @php
                                                                $rawScaleLabel = (string) ($scaleLabels[(string) $i] ?? $scaleLabels[$i] ?? '');
                                                                $shortScaleLabel = \Illuminate\Support\Str::limit($rawScaleLabel, 34);
                                                            @endphp
                                                            <label title="{{ $rawScaleLabel ?: $i }}"
                                                                   :class="isSelected('{{ $data->name }}', {{ $item->item_number }}, '{{ $i }}') ? 'bg-primary-subtle border-primary ring-2 ring-primary' : 'border-border bg-surface hover:bg-surface-subtle hover:border-border-strong'"
                                                                   class="group relative flex flex-col items-center justify-center text-center gap-1 min-h-[54px] sm:min-h-[68px] px-1.5 py-2 sm:px-2 sm:py-2.5 border rounded-token-md cursor-pointer transition-colors focus-within:ring-2 focus-within:ring-primary">
                                                                <input type="radio"
                                                                       name="responses[{{ $data->name }}][{{ $item->item_number }}]"
                                                                       value="{{ $i }}"
                                                                       data-scale-value="{{ $i }}"
                                                                       data-category="{{ $data->name }}"
                                                                       data-item-number="{{ $item->item_number }}"
                                                                       class="sr-only"
                                                                       {{ $savedValue === (string) $i ? 'checked' : '' }}>
                                                                <span :class="isSelected('{{ $data->name }}', {{ $item->item_number }}, '{{ $i }}') ? 'bg-primary text-on-primary border-primary' : 'border-border bg-surface-subtle text-foreground'"
                                                                      class="inline-flex items-center justify-center w-7 h-7 sm:w-8 sm:h-8 rounded-full text-xs sm:text-sm font-bold tabular-nums border transition-colors">
                                                                    {{ $i }}
                                                                </span>
                                                                @if($shortScaleLabel !== '')
                                                                    <span :class="isSelected('{{ $data->name }}', {{ $item->item_number }}, '{{ $i }}') ? 'text-foreground font-semibold' : 'text-muted-foreground'"
                                                                          class="text-[11px] leading-tight line-clamp-2 break-words">
                                                                        {{ $shortScaleLabel }}
                                                                    </span>
                                                                @endif
                                                            </label>
                                                        @endfor
                                                    </div>
                                                @else
                                                    <div>
                                                        <label for="resp_{{ $data->name }}_{{ $item->item_number }}" class="sr-only">Your response</label>
                                                        <input id="resp_{{ $data->name }}_{{ $item->item_number }}"
                                                               type="text"
                                                               maxlength="500"
                                                               name="responses[{{ $data->name }}][{{ $item->item_number }}]"
                                                               value="{{ $savedValue }}"
                                                               :value="answers['{{ $data->name }}|{{ $item->item_number }}'] ?? ''"
                                                               data-category="{{ $data->name }}"
                                                               data-item-number="{{ $item->item_number }}"
                                                               @input="onTextInput('{{ $data->name }}', {{ $item->item_number }}, $event.target.value)"
                                                               class="input-field w-full min-h-[48px] text-sm sm:text-base"
                                                               placeholder="Type your answer...">
                                                    </div>
                                                @endif
                                            </div>

                                            <!-- Per-question inline required message directly under options -->
                                            <p id="question-inline-error-{{ $data->name }}-{{ $item->item_number }}"
                                               x-show="hasQuestionError('{{ $data->name }}', {{ $item->item_number }})"
                                               x-cloak
                                               class="mt-3 flex items-center gap-1.5 text-xs sm:text-sm font-medium text-destructive">
                                                <svg class="w-4 h-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" role="img" aria-label="Error">
                                                    <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-8-5a.75.75 0 01.75.75v4.5a.75.75 0 01-1.5 0v-4.5A.75.75 0 0110 5zm0 10a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                                                </svg>
                                                <span x-text="questionErrorMessage('{{ $data->name }}', {{ $item->item_number }})">Please choose an answer to continue.</span>
                                            </p>

                                            @error('responses.'.$data->name.'.'.$item->item_number)
                                                <p class="text-destructive text-xs sm:text-sm shrink-0">{{ $message }}</p>
                                            @enderror
                                            </fieldset>
                                        </div>
                                    @endforeach

                                    @if($data->scale_min !== null && $data->scale_max !== null)
                                        <p class="hidden sm:block text-[11px] text-muted-foreground text-center">
                                            Tip: Select an answer for each question above, then press <kbd class="px-1.5 py-0.5 rounded bg-muted border border-border font-mono text-[10px]">Next</kbd> or <kbd class="px-1.5 py-0.5 rounded bg-muted border border-border font-mono text-[10px]">Enter</kbd> to continue &middot; <kbd class="px-1.5 py-0.5 rounded bg-muted border border-border font-mono text-[10px]">&larr;</kbd> / <kbd class="px-1.5 py-0.5 rounded bg-muted border border-border font-mono text-[10px]">&rarr;</kbd> to navigate
                                        </p>
                                    @endif
                                </div>
                            </div>

                            <!-- Bottom Action Bar (Always visible without page scroll) -->
                            <div class="px-4 sm:px-6 py-3 border-t border-border bg-surface shrink-0 flex items-center justify-between gap-2.5">
                                <button type="button"
                                        @click="prevQuestion()"
                                        :disabled="isSubmitting"
                                        class="btn-secondary min-h-[44px] px-4 sm:px-5 text-xs sm:text-sm justify-center cursor-pointer">
                                    &larr; Back
                                </button>

                                <div class="flex items-center gap-2">
                                    <button type="button"
                                            x-show="(qIndex + pageSize) < visibleCountForStep({{ $stepIndex }})"
                                            @click="nextQuestion()"
                                            :disabled="isSubmitting"
                                            :class="isCurrentPageAnswered() ? 'btn-primary shadow-sm' : 'btn-secondary'"
                                            class="min-h-[44px] px-5 sm:px-7 text-xs sm:text-sm justify-center disabled:opacity-50 cursor-pointer">
                                        Next &rarr;
                                    </button>

                                    @if($stepIndex < count($inventoryConfig))
                                        <button type="button"
                                                x-show="(qIndex + pageSize) >= visibleCountForStep({{ $stepIndex }})"
                                                x-cloak
                                                @click="nextStep('{{ $data->name }}')"
                                                :disabled="isSubmitting"
                                                :class="isCurrentPageAnswered() ? 'btn-primary shadow-sm' : 'btn-secondary'"
                                                class="min-h-[44px] px-5 sm:px-7 text-xs sm:text-sm justify-center disabled:opacity-50 cursor-pointer">
                                            <span x-show="!isSubmitting">Next section &rarr;</span>
                                            <span x-show="isSubmitting" x-cloak>Validating&hellip;</span>
                                        </button>
                                    @else
                                        <button type="submit"
                                                x-show="(qIndex + pageSize) >= visibleCountForStep({{ $stepIndex }})"
                                                x-cloak
                                                @click="handleFinalSubmit($event, '{{ $data->name }}')"
                                                :disabled="isSubmitting"
                                                :class="isCurrentPageAnswered() ? 'btn-primary shadow-sm' : 'btn-secondary'"
                                                class="min-h-[44px] px-5 sm:px-7 text-xs sm:text-sm justify-center disabled:opacity-50 cursor-pointer">
                                            <span x-show="!isSubmitting">Finish</span>
                                            <span x-show="isSubmitting" x-cloak>Submitting&hellip;</span>
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </div>
                        @php $stepIndex++; @endphp
                    @endforeach
                    <div aria-live="polite" class="sr-only" x-text="errorMessage === 'question' ? 'Error: Please choose an answer to continue.' : ''"></div>
                </form>
            </div>
        </div>
    </div>

    @push('scripts')
    <script nonce="{{ $cspNonce }}">
        (function () {
            const registerInventoryForm = () => {
                if (!window.Alpine) return;
                Alpine.data('inventoryForm', () => ({
                    step: {{ $startStep ?? 0 }},
                    maxStep: {{ $startStep ?? 0 }},
                    totalSteps: {{ count($inventoryConfig) }},
                    pageSize: {{ $pageSize }},
                    sectionTitles: @json($sectionTitles),
                    sectionMeta: @json($sectionMeta),
                    answers: @json($initialAnswers),
                    choices: @json($initialChoices),
                    otherTexts: @json($initialOtherText),
                    multiSelections: @json($initialMulti),
                    matrixAnswers: @json($initialMatrix),
                    clearedItems: {},
                    invalidKeys: {},
                    instructionsDismissed: {},
                    instructionsToggled: {},
                    qIndex: 0,
                    sectionQuestionCursor: {},
                    questionShownAt: {},
                    lastPageInteractionAt: null,
                    mobileSectionsOpen: false,
                    consentSubStep: @json($submission->consent_given_at ? 'sign' : 'agree'),
                    isDesktopConsent: window.innerWidth >= 768,
                    errorMessage: '',
                    isSubmitting: false,

                    consentChecked: @json(!!$submission->consent_given_at),
                    signatureType: @json($submission->signature_type ?? 'drawn'),
                    signatureData: @json($submission->signature_data ?? ''),
                    signatureFont: @json($submission->signature_font ?? 'Dancing Script'),
                    typedName: @json($submission->signature_type === 'typed' ? ($submission->signature_data ?? '') : ''),
                    pad: null,

                    init() {
                        if (this.step > this.maxStep) {
                            this.maxStep = this.step;
                        }

                        Object.entries(this.sectionMeta).forEach(([idx, meta]) => {
                            this.sectionQuestionCursor[idx] = meta.initialQ || 0;
                        });

                        if (this.step > 0 && this.sectionMeta[this.step]) {
                            this.qIndex = this.sectionQuestionCursor[this.step] || 0;
                        }

                        const mq = window.matchMedia('(min-width: 768px)');
                        const updateMq = (e) => {
                            this.isDesktopConsent = e.matches;
                            if (this.step === 0 && (this.isDesktopConsent || this.consentSubStep === 'sign')) {
                                this.$nextTick(() => this.ensureSignaturePad());
                            }
                        };
                        if (mq.addEventListener) {
                            mq.addEventListener('change', updateMq);
                        }

                        this.$watch('errorMessage', value => {
                            if (value && value !== 'question') {
                                this.$nextTick(() => {
                                    this.$refs.errorAlert?.focus();
                                });
                            }
                        });

                        this.$watch('qIndex', value => {
                            if (this.step > 0) {
                                this.sectionQuestionCursor[this.step] = value;
                                this.markPageQuestionsShown();
                                this.$nextTick(() => this.scrollStageToTop());
                            }
                        });

                        this.$watch('step', value => {
                            this.invalidKeys = {};
                            if (value > this.maxStep) {
                                this.maxStep = value;
                            }
                            this.mobileSectionsOpen = false;
                            if (value > 0 && this.sectionMeta[value]) {
                                const count = Math.max(1, this.visibleCountForStep(value));
                                const maxStart = Math.max(0, Math.floor((count - 1) / this.pageSize) * this.pageSize);
                                const savedCursor = this.sectionQuestionCursor[value] ?? 0;
                                this.qIndex = Math.min(maxStart, Math.max(0, Math.floor(savedCursor / this.pageSize) * this.pageSize));
                                this.instructionsToggled[this.sectionMeta[value].code] = false;
                                this.markPageQuestionsShown();
                            }
                            this.$nextTick(() => {
                                this.scrollActiveStepIntoView();
                                this.scrollStageToTop();
                                if (value === 0 && (this.isDesktopConsent || this.consentSubStep === 'sign')) {
                                    this.ensureSignaturePad();
                                }
                            });
                        });

                        this.markPageQuestionsShown();
                        setTimeout(() => {
                            if (this.step === 0 && (this.isDesktopConsent || this.consentSubStep === 'sign')) {
                                this.ensureSignaturePad();
                            }
                            this.scrollActiveStepIntoView();
                        }, 80);
                    },

                    scrollStageToTop() {
                        const stage = this.$refs[`stage_${this.step}`];
                        if (stage) {
                            stage.scrollTop = 0;
                        }
                    },

                    isInstructionsVisible(category) {
                        if (this.instructionsToggled[category]) {
                            return true;
                        }
                        return this.qIndex === 0 && !this.instructionsDismissed[category];
                    },

                    toggleInstructions(category) {
                        if (this.isInstructionsVisible(category)) {
                            this.instructionsToggled[category] = false;
                            if (this.qIndex === 0) {
                                this.instructionsDismissed[category] = true;
                            }
                        } else {
                            this.instructionsDismissed[category] = false;
                            this.instructionsToggled[category] = true;
                        }
                    },

                    dismissInstructions(category) {
                        this.instructionsDismissed[category] = true;
                        this.instructionsToggled[category] = false;
                    },

                    hasQuestionError(category, itemNumber) {
                        return Boolean(this.invalidKeys[`${category}|${itemNumber}`]);
                    },

                    questionErrorMessage(category, itemNumber) {
                        if (this.isOtherChoiceSelected(category, itemNumber) && !((this.answers[`${category}|${itemNumber}`] || '').trim())) {
                            return 'Please specify your answer in the text box.';
                        }
                        return 'Please choose an answer to continue.';
                    },

                    clearQuestionError(category, itemNumber) {
                        const key = `${category}|${itemNumber}`;
                        if (this.invalidKeys[key]) {
                            delete this.invalidKeys[key];
                        }
                        if (Object.keys(this.invalidKeys).length === 0 && this.errorMessage === 'question') {
                            this.errorMessage = '';
                        }
                    },

                    isOtherOptionLabel(optionLabel) {
                        return /^others?\b/i.test(String(optionLabel || '').trim());
                    },

                    isOtherChoiceSelected(category, itemNumber) {
                        const key = `${category}|${itemNumber}`;
                        if ((this.multiSelections[key] || []).some(opt => this.isOtherOptionLabel(opt))) {
                            return true;
                        }
                        const chosen = this.choices[key] ?? '';
                        return this.isOtherOptionLabel(chosen);
                    },

                    isMultiSelected(category, itemNumber, optionValue) {
                        const key = `${category}|${itemNumber}`;
                        return (this.multiSelections[key] || []).includes(String(optionValue));
                    },

                    rebuildMultiAnswer(category, itemNumber) {
                        const key = `${category}|${itemNumber}`;
                        const list = this.multiSelections[key] || [];
                        const resolved = [];
                        for (const opt of list) {
                            if (this.isOtherOptionLabel(opt)) {
                                const spec = (this.otherTexts[key] ?? '').trim();
                                if (spec === '') {
                                    this.answers[key] = '';
                                    return;
                                }
                                resolved.push(`${opt}: ${spec}`);
                            } else {
                                resolved.push(opt);
                            }
                        }
                        this.answers[key] = resolved.join(', ');
                    },

                    onOtherSpecifyInput(category, itemNumber, value) {
                        const key = `${category}|${itemNumber}`;
                        const text = String(value ?? '');
                        this.otherTexts[key] = text;
                        if ((this.multiSelections[key] || []).some(opt => this.isOtherOptionLabel(opt))) {
                            this.rebuildMultiAnswer(category, itemNumber);
                            if (text.trim() !== '') {
                                this.clearQuestionError(category, itemNumber);
                            }
                        } else {
                            const choice = this.choices[key] ?? '';
                            if (text.trim() !== '') {
                                this.clearQuestionError(category, itemNumber);
                                this.answers[key] = choice ? `${choice}: ${text.trim()}` : text.trim();
                            } else {
                                this.answers[key] = '';
                            }
                        }
                        this.recordTiming(category, itemNumber);
                        if ((this.answers[key] || '').trim() !== '') {
                            delete this.clearedItems[key];
                        }
                        this.reevaluateSection(this.step);
                    },

                    isSelected(category, itemNumber, optionValue) {
                        const key = `${category}|${itemNumber}`;
                        if ((this.multiSelections[key] || []).length > 0) {
                            return this.isMultiSelected(category, itemNumber, optionValue);
                        }
                        const current = this.choices[key] !== undefined ? this.choices[key] : (this.answers[key] ?? '');
                        return String(current) === String(optionValue);
                    },

                    onTextInput(category, itemNumber, value) {
                        const key = `${category}|${itemNumber}`;
                        this.clearQuestionError(category, itemNumber);
                        this.answers[key] = String(value ?? '');
                        if (this.answers[key].trim() === '') {
                            this.clearedItems[key] = true;
                        } else {
                            delete this.clearedItems[key];
                        }
                        this.recordTiming(category, itemNumber);
                        this.reevaluateSection(this.step);
                    },

                    handleFormChange(event) {
                        const el = event?.target;
                        if (!el || el.tagName !== 'INPUT') return;
                        if ((el.name || '').startsWith('sis[')) return;
                        const category = el.dataset.category;
                        const itemNumber = Number(el.dataset.itemNumber);
                        if (!category || !itemNumber) return;

                        const key = `${category}|${itemNumber}`;
                        if (el.type === 'checkbox' && el.dataset.multiSelect === 'true') {
                            const val = String(el.value);
                            let current = Array.isArray(this.multiSelections[key]) ? [...this.multiSelections[key]] : [];
                            const isNA = /^n\/?a$/i.test(val.trim());
                            if (el.checked) {
                                if (isNA) {
                                    current = [val];
                                } else {
                                    current = current.filter(v => !/^n\/?a$/i.test(String(v).trim()));
                                    if (!current.includes(val)) {
                                        current.push(val);
                                    }
                                }
                            } else {
                                current = current.filter(v => v !== val);
                            }
                            this.multiSelections[key] = current;
                            this.rebuildMultiAnswer(category, itemNumber);

                            if (el.checked && el.dataset.hasOther === 'true' && this.isOtherOptionLabel(val) && !((this.otherTexts[key] ?? '').trim())) {
                                delete this.invalidKeys[key];
                                this.$nextTick(() => {
                                    document.getElementById(`other_spec_${category}_${itemNumber}`)?.focus();
                                });
                            } else if ((this.answers[key] || '').trim() !== '') {
                                this.clearQuestionError(category, itemNumber);
                                delete this.clearedItems[key];
                            }
                            if ((this.answers[key] || '').trim() === '') {
                                this.clearedItems[key] = true;
                            } else {
                                delete this.clearedItems[key];
                            }
                            this.recordTiming(category, itemNumber);
                            this.reevaluateSection(this.step);
                        } else if (el.type === 'radio') {
                            if (!el.checked) return;
                            const chosenValue = String(el.value);
                            this.choices[key] = chosenValue;
                            if (el.dataset.hasOther === 'true' && this.isOtherOptionLabel(chosenValue)) {
                                const spec = (this.otherTexts[key] ?? '').trim();
                                this.answers[key] = spec !== '' ? `${chosenValue}: ${spec}` : '';
                                if (spec !== '') {
                                    this.clearQuestionError(category, itemNumber);
                                    delete this.clearedItems[key];
                                } else {
                                    delete this.invalidKeys[key];
                                    if (Object.keys(this.invalidKeys).length === 0 && this.errorMessage === 'question') {
                                        this.errorMessage = '';
                                    }
                                    this.$nextTick(() => {
                                        document.getElementById(`other_spec_${category}_${itemNumber}`)?.focus();
                                    });
                                }
                            } else {
                                this.clearQuestionError(category, itemNumber);
                                this.answers[key] = chosenValue;
                                delete this.clearedItems[key];
                            }
                            this.recordTiming(category, itemNumber);
                            this.reevaluateSection(this.step);
                        } else if (el.type !== 'checkbox' && el.type !== 'hidden') {
                            this.clearQuestionError(category, itemNumber);
                            this.answers[key] = String(el.value ?? '');
                            if (this.answers[key].trim() === '') {
                                this.clearedItems[key] = true;
                            } else {
                                delete this.clearedItems[key];
                            }
                            this.recordTiming(category, itemNumber);
                            this.reevaluateSection(this.step);
                        }
                    },

                    openMobileSignStep() {
                        if (!this.consentChecked) {
                            this.errorMessage = 'consent';
                            return;
                        }
                        this.errorMessage = '';
                        this.consentSubStep = 'sign';
                        this.$nextTick(() => {
                            setTimeout(() => this.ensureSignaturePad(), 40);
                        });
                    },

                    errorMessageText() {
                        if (this.errorMessage === 'consent') {
                            return 'Please confirm your agreement to the data privacy terms and provide your signature before continuing.';
                        }
                        if (this.errorMessage === 'question') {
                            return 'Please choose an answer to continue.';
                        }
                        return 'Please answer all required questions in this section before continuing.';
                    },

                    currentSectionTitle() {
                        return this.sectionTitles[this.step] || '';
                    },

                    totalDisplaySteps() {
                        return {{ $totalDisplaySections }};
                    },

                    displayStep() {
                        return Math.min(this.totalDisplaySteps(), this.step + 1);
                    },

                    completedSectionsCount() {
                        return Math.min(this.totalDisplaySteps(), Math.max(this.step, this.maxStep));
                    },

                    progressPercent() {
                        const total = this.totalDisplaySteps();
                        if (!total) return 0;
                        return Math.min(100, Math.round((this.completedSectionsCount() / total) * 100));
                    },

                    questionRangeLabel(totalQuestions) {
                        if (!totalQuestions) return 'Question 0 of 0';
                        const start = Math.min(totalQuestions, this.qIndex + 1);
                        const end = Math.min(totalQuestions, this.qIndex + this.pageSize);
                        return start === end
                            ? `Question ${start} of ${totalQuestions}`
                            : `Questions ${start}\u2013${end} of ${totalQuestions}`;
                    },

                    questionProgressPercent(totalQuestions) {
                        if (!totalQuestions) return 100;
                        const covered = Math.min(totalQuestions, this.qIndex + this.pageSize);
                        return Math.min(100, Math.round((covered / totalQuestions) * 100));
                    },

                    clearedItemEntries() {
                        return Object.keys(this.clearedItems).map(key => {
                            const [category, itemNumber] = key.split('|');
                            return { key, category, itemNumber };
                        });
                    },

                    isEmptyAnswer(value) {
                        if (value === null || value === undefined) return true;
                        if (Array.isArray(value)) {
                            return value.filter(v => String(v).trim() !== '').length === 0;
                        }
                        return String(value).trim() === '';
                    },

                    splitSavedMultiSelectString(str, allowedOptions) {
                        if (allowedOptions.includes(str)) return [str];
                        const tokens = [];
                        let remaining = str;
                        const commaOptions = allowedOptions
                            .filter(opt => opt.includes(','))
                            .sort((a, b) => b.length - a.length);
                        for (const opt of commaOptions) {
                            if (remaining === '') break;
                            const escaped = opt.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                            const re = new RegExp('(?:^|,\\s*)' + escaped + '(?=,|$)');
                            if (re.test(remaining)) {
                                tokens.push(opt);
                                remaining = remaining.replace(re, '').replace(/^[,\s]+|[,\s]+$/g, '');
                            }
                        }
                        if (remaining !== '') {
                            for (const part of remaining.split(',')) {
                                const trimmed = part.trim();
                                if (trimmed !== '' && !tokens.includes(trimmed)) {
                                    tokens.push(trimmed);
                                }
                            }
                        }
                        return tokens;
                    },

                    normalizeAnswerValues(rawAnswer, meta, parentNum) {
                        if (Array.isArray(rawAnswer)) {
                            return rawAnswer.map(v => String(v).trim()).filter(Boolean);
                        }
                        const str = String(rawAnswer ?? '').trim();
                        if (str === '') return [];
                        if (str.startsWith('[')) {
                            try {
                                const decoded = JSON.parse(str);
                                if (Array.isArray(decoded)) {
                                    return decoded.map(v => String(v).trim()).filter(Boolean);
                                }
                            } catch (e) {}
                        }
                        if (meta && Array.isArray(meta.multiItems) && meta.multiItems.includes(Number(parentNum))) {
                            const allowed = (meta.allowedOptionsMap && meta.allowedOptionsMap[parentNum]) ? meta.allowedOptionsMap[parentNum] : [];
                            return this.splitSavedMultiSelectString(str, allowed);
                        }
                        return [str];
                    },

                    matchesConditionRule(rawAnswer, operator, triggerValues, meta, parentNum) {
                        if (this.isEmptyAnswer(rawAnswer)) return false;
                        const candidates = this.normalizeAnswerValues(rawAnswer, meta, parentNum);
                        const triggers = (triggerValues || []).map(v => String(v).trim()).filter(Boolean);
                        if (triggers.length === 0) return false;
                        let matched = false;
                        for (const cand of candidates) {
                            for (const trig of triggers) {
                                if (cand === trig) {
                                    matched = true;
                                    break;
                                }
                                if (/^others?\b/i.test(trig) && /^others?\s*:/i.test(cand)) {
                                    matched = true;
                                    break;
                                }
                            }
                            if (matched) break;
                        }
                        if (operator === 'not_in') return !matched;
                        if (operator === 'in' || operator === 'equals' || !operator) return matched;
                        return false;
                    },

                    evaluateCategoryVisibility(stepNum) {
                        const meta = this.sectionMeta[stepNum];
                        if (!meta) return { visibility: {}, visibleItems: [], hiddenItems: [] };
                        const items = meta.items || [];
                        const condMap = meta.conditions || {};
                        const visibility = {};
                        const visibleItems = [];
                        const hiddenItems = [];

                        for (const itemNum of items) {
                            const rules = condMap[itemNum] || [];
                            let isVisible = true;
                            if (rules.length > 0) {
                                const grouped = {};
                                for (const rule of rules) {
                                    const gIdx = rule.group_index ?? 0;
                                    if (!grouped[gIdx]) grouped[gIdx] = [];
                                    grouped[gIdx].push(rule);
                                }
                                isVisible = false;
                                for (const groupRules of Object.values(grouped)) {
                                    let groupSatisfied = true;
                                    for (const rule of groupRules) {
                                        const pNum = Number(rule.parent_item_number);
                                        if (!visibility[pNum]) {
                                            groupSatisfied = false;
                                            break;
                                        }
                                        const rawAns = this.answers[`${meta.code}|${pNum}`];
                                        if (!this.matchesConditionRule(rawAns, rule.operator || 'in', rule.trigger_values || [], meta, pNum)) {
                                            groupSatisfied = false;
                                            break;
                                        }
                                    }
                                    if (groupSatisfied) {
                                        isVisible = true;
                                        break;
                                    }
                                }
                            }
                            visibility[itemNum] = isVisible;
                            if (isVisible) {
                                visibleItems.push(itemNum);
                            } else {
                                hiddenItems.push(itemNum);
                            }
                        }

                        return { visibility, visibleItems, hiddenItems };
                    },

                    visibleItemsForStep(stepNum) {
                        return this.evaluateCategoryVisibility(stepNum).visibleItems;
                    },

                    visibleCountForStep(stepNum) {
                        return this.visibleItemsForStep(stepNum).length;
                    },

                    isItemVisible(stepNum, itemNum) {
                        return Boolean(this.evaluateCategoryVisibility(stepNum).visibility[Number(itemNum)]);
                    },

                    isItemVisibleOnCurrentPage(stepNum, itemNum) {
                        const visible = this.visibleItemsForStep(stepNum);
                        const pos = visible.indexOf(Number(itemNum));
                        if (pos === -1) return false;
                        return this.qIndex <= pos && pos < (this.qIndex + this.pageSize);
                    },

                    shouldShowPartHeader(stepNum, itemNum) {
                        const meta = this.sectionMeta[stepNum];
                        if (!meta || !meta.partByItem) return false;
                        const partInfo = meta.partByItem[itemNum];
                        if (!partInfo) return false;
                        const visible = this.visibleItemsForStep(stepNum);
                        const pos = visible.indexOf(Number(itemNum));
                        if (pos === -1 || pos < this.qIndex || pos >= (this.qIndex + this.pageSize)) return false;
                        if (pos === this.qIndex) return true;
                        const prevItemNum = visible[pos - 1];
                        const prevPart = prevItemNum !== undefined ? meta.partByItem[prevItemNum] : null;
                        return !prevPart || Number(prevPart.id) !== Number(partInfo.id);
                    },

                    isMatrixSelected(category, itemNumber, rowKey, val) {
                        const key = `${category}|${itemNumber}`;
                        const map = this.matrixAnswers[key];
                        return Boolean(map && String(map[rowKey] ?? '') === String(val));
                    },

                    onMatrixSelect(category, itemNumber, rowKey, val) {
                        const key = `${category}|${itemNumber}`;
                        if (!this.matrixAnswers[key] || typeof this.matrixAnswers[key] !== 'object') {
                            this.matrixAnswers[key] = {};
                        }
                        this.matrixAnswers[key] = { ...this.matrixAnswers[key], [rowKey]: String(val) };
                        this.answers[key] = JSON.stringify(this.matrixAnswers[key]);
                        delete this.clearedItems[key];

                        const meta = this.sectionMeta[this.step];
                        const requiredRows = (meta && meta.matrixRowsMap && Array.isArray(meta.matrixRowsMap[itemNumber]))
                            ? meta.matrixRowsMap[itemNumber]
                            : [];
                        const allAnswered = requiredRows.length === 0 || requiredRows.every(rk => String(this.matrixAnswers[key][rk] ?? '').trim() !== '');
                        if (allAnswered) {
                            this.clearQuestionError(category, itemNumber);
                        }
                        this.recordTiming(category, itemNumber);
                    },

                    clearItemState(category, itemNum) {
                        const key = `${category}|${itemNum}`;
                        delete this.answers[key];
                        delete this.choices[key];
                        delete this.multiSelections[key];
                        delete this.otherTexts[key];
                        delete this.matrixAnswers[key];
                        delete this.invalidKeys[key];
                        delete this.questionShownAt[key];
                        this.clearedItems[key] = true;

                        const timingInput = document.getElementById(`timing_${category}_${itemNum}`);
                        if (timingInput) timingInput.value = '';

                        const otherInput = document.getElementById(`other_spec_${category}_${itemNum}`);
                        if (otherInput) otherInput.value = '';

                        const form = document.getElementById('inventoryForm');
                        if (form) {
                            const fieldName = `responses[${category}][${itemNum}]`;
                            form.querySelectorAll(`[name="${CSS.escape(fieldName)}"]`).forEach(el => {
                                if (el.type === 'radio' || el.type === 'checkbox') {
                                    el.checked = false;
                                } else {
                                    el.value = '';
                                }
                            });
                            const multiFieldName = `responses[${category}][${itemNum}][]`;
                            form.querySelectorAll(`[name="${CSS.escape(multiFieldName)}"]`).forEach(el => {
                                el.checked = false;
                            });
                            form.querySelectorAll(`[data-matrix-item="${CSS.escape(key)}"]`).forEach(el => {
                                el.checked = false;
                            });
                        }
                    },

                    reevaluateSection(stepNum) {
                        const meta = this.sectionMeta[stepNum];
                        if (!meta) return;
                        const { visibleItems, hiddenItems } = this.evaluateCategoryVisibility(stepNum);
                        for (const itemNum of hiddenItems) {
                            this.clearItemState(meta.code, itemNum);
                        }
                        if (visibleItems.length === 0) {
                            this.qIndex = 0;
                        } else if (this.qIndex >= visibleItems.length) {
                            this.qIndex = Math.max(0, Math.floor((visibleItems.length - 1) / this.pageSize) * this.pageSize);
                        }
                    },

                    markPageQuestionsShown() {
                        if (this.step <= 0 || !this.sectionMeta[this.step]) return;
                        const meta = this.sectionMeta[this.step];
                        const visible = this.visibleItemsForStep(this.step);
                        const now = Date.now();
                        this.lastPageInteractionAt = now;
                        const end = Math.min(visible.length, this.qIndex + this.pageSize);
                        for (let idx = this.qIndex; idx < end; idx++) {
                            const itemNum = visible[idx];
                            if (itemNum) {
                                this.questionShownAt[`${meta.code}|${itemNum}`] = now;
                            }
                        }
                    },

                    isCurrentPageAnswered() {
                        if (this.step <= 0 || !this.sectionMeta[this.step]) return false;
                        const visible = this.visibleItemsForStep(this.step);
                        const end = Math.min(visible.length, this.qIndex + this.pageSize);
                        for (let idx = this.qIndex; idx < end; idx++) {
                            if (!this.isQuestionAnsweredByItem(this.step, visible[idx])) {
                                return false;
                            }
                        }
                        return true;
                    },

                    isQuestionAnswered(stepNum, questionIdx) {
                        const meta = this.sectionMeta[stepNum];
                        if (!meta) return false;
                        const itemNum = meta.items[questionIdx];
                        if (!itemNum) return false;
                        return this.isQuestionAnsweredByItem(stepNum, itemNum);
                    },

                    isQuestionAnsweredByItem(stepNum, itemNum) {
                        const meta = this.sectionMeta[stepNum];
                        if (!meta) return false;
                        if (!this.isItemVisible(stepNum, itemNum)) return true;
                        if (meta.requiredMap && meta.requiredMap[itemNum] === false) return true;
                        const key = `${meta.code}|${itemNum}`;
                        if (meta.matrixRowsMap && Array.isArray(meta.matrixRowsMap[itemNum]) && meta.matrixRowsMap[itemNum].length > 0) {
                            const mat = this.matrixAnswers[key] || {};
                            return meta.matrixRowsMap[itemNum].every(rk => String(mat[rk] ?? '').trim() !== '');
                        }
                        const cached = this.answers[key];
                        if (cached !== undefined && String(cached).trim() !== '') {
                            return true;
                        }
                        if (this.isOtherChoiceSelected(meta.code, itemNum)) {
                            return false;
                        }
                        const form = document.getElementById('inventoryForm');
                        if (!form) return false;
                        const fieldName = `responses[${meta.code}][${itemNum}]`;
                        const controls = form.querySelectorAll(`[name="${CSS.escape(fieldName)}"]`);
                        if (!controls.length) return true;
                        const first = controls[0];
                        if (first.type === 'radio' || first.type === 'checkbox') {
                            return Array.from(controls).some(el => el.checked);
                        }
                        return String(first.value || '').trim() !== '';
                    },

                    validateCurrentPageOrFlag() {
                        const meta = this.sectionMeta[this.step];
                        if (!meta) return true;
                        const visible = this.visibleItemsForStep(this.step);
                        const end = Math.min(visible.length, this.qIndex + this.pageSize);
                        let firstMissingItemNum = null;
                        for (let idx = this.qIndex; idx < end; idx++) {
                            const itemNum = visible[idx];
                            if (!this.isQuestionAnsweredByItem(this.step, itemNum)) {
                                if (firstMissingItemNum === null) {
                                    firstMissingItemNum = itemNum;
                                }
                                this.invalidKeys[`${meta.code}|${itemNum}`] = true;
                            } else if (itemNum) {
                                delete this.invalidKeys[`${meta.code}|${itemNum}`];
                            }
                        }
                        if (firstMissingItemNum !== null) {
                            this.errorMessage = 'question';
                            this.$nextTick(() => {
                                if (this.isOtherChoiceSelected(meta.code, firstMissingItemNum)) {
                                    document.getElementById(`other_spec_${meta.code}_${firstMissingItemNum}`)?.focus();
                                    return;
                                }
                                const sectionEl = document.querySelector(`div[data-category="${meta.code}"]`);
                                sectionEl?.querySelector(`fieldset[data-item-number="${firstMissingItemNum}"]`)?.focus();
                            });
                            return false;
                        }
                        return true;
                    },

                    nextQuestion() {
                        if (this.step === 0) {
                            if (!this.isDesktopConsent && this.consentSubStep === 'agree') {
                                this.openMobileSignStep();
                            } else {
                                this.nextStep('consent');
                            }
                            return;
                        }

                        const meta = this.sectionMeta[this.step];
                        if (!meta) return;

                        if (!this.validateCurrentPageOrFlag()) {
                            return;
                        }

                        this.errorMessage = '';
                        const visibleCount = this.visibleCountForStep(this.step);
                        if ((this.qIndex + this.pageSize) < visibleCount) {
                            this.qIndex += this.pageSize;
                        } else if (this.step < this.totalSteps) {
                            this.nextStep(meta.code);
                        }
                    },

                    prevQuestion() {
                        this.errorMessage = '';
                        this.invalidKeys = {};
                        if (this.step === 0) {
                            if (!this.isDesktopConsent && this.consentSubStep === 'sign') {
                                this.consentSubStep = 'agree';
                            }
                            return;
                        }

                        if (this.qIndex >= this.pageSize) {
                            this.qIndex = Math.max(0, this.qIndex - this.pageSize);
                            return;
                        }
                        if (this.qIndex > 0) {
                            this.qIndex = 0;
                            return;
                        }

                        if (this.step > 0) {
                            const prev = this.step - 1;
                            if (prev > 0 && this.sectionMeta[prev]) {
                                const prevCount = Math.max(1, this.visibleCountForStep(prev));
                                this.sectionQuestionCursor[prev] = Math.max(0, Math.floor((prevCount - 1) / this.pageSize) * this.pageSize);
                            } else if (prev === 0 && !this.isDesktopConsent) {
                                this.consentSubStep = 'sign';
                            }
                            this.step = prev;
                        }
                    },

                    handleKeydown(event) {
                        if (this.mobileSectionsOpen) {
                            if (event.key === 'Escape') {
                                this.mobileSectionsOpen = false;
                            }
                            return;
                        }
                        if (this.isSubmitting || event.ctrlKey || event.altKey || event.metaKey || event.isComposing) {
                            return;
                        }

                        const target = event.target;
                        const tag = target ? target.tagName : '';
                        const isTypingField = (tag === 'TEXTAREA' || tag === 'SELECT' || target?.isContentEditable || (tag === 'INPUT' && !['radio', 'checkbox'].includes(target.type)));
                        if (isTypingField) {
                            return;
                        }

                        if (event.key === 'ArrowLeft') {
                            event.preventDefault();
                            this.prevQuestion();
                            return;
                        }

                        if (event.key === 'ArrowRight' || event.key === 'Enter') {
                            event.preventDefault();
                            const meta = this.sectionMeta[this.step];
                            const visible = meta ? this.visibleItemsForStep(this.step) : [];
                            if (this.step === this.totalSteps && meta && (this.qIndex + this.pageSize) >= visible.length) {
                                if (!this.validateCurrentPageOrFlag()) {
                                    return;
                                }
                                for (let idx = 0; idx < visible.length; idx++) {
                                    const itemNum = visible[idx];
                                    if (!this.isQuestionAnsweredByItem(this.step, itemNum)) {
                                        this.qIndex = Math.floor(idx / this.pageSize) * this.pageSize;
                                        this.invalidKeys[`${meta.code}|${itemNum}`] = true;
                                        this.errorMessage = 'question';
                                        return;
                                    }
                                }
                                const form = document.getElementById('inventoryForm');
                                if (form) {
                                    this.submitForm();
                                    this.isSubmitting = true;
                                    HTMLFormElement.prototype.submit.call(form);
                                }
                                return;
                            }
                            this.nextQuestion();
                            return;
                        }

                        if (this.step >= 1 && /^[0-9]$/.test(event.key)) {
                            const meta = this.sectionMeta[this.step];
                            if (!meta) return;
                            const visible = this.visibleItemsForStep(this.step);
                            const sectionEl = document.querySelector(`div[data-category="${meta.code}"]`);
                            let fieldset = target?.closest?.('fieldset[data-item-number]');
                            if (!fieldset || !sectionEl?.contains(fieldset)) {
                                const end = Math.min(visible.length, this.qIndex + this.pageSize);
                                for (let idx = this.qIndex; idx < end; idx++) {
                                    const itemNum = visible[idx];
                                    if (!this.isQuestionAnsweredByItem(this.step, itemNum)) {
                                        fieldset = sectionEl?.querySelector(`fieldset[data-item-number="${itemNum}"]`);
                                        break;
                                    }
                                }
                                if (!fieldset && visible[this.qIndex] !== undefined) {
                                    fieldset = sectionEl?.querySelector(`fieldset[data-item-number="${visible[this.qIndex]}"]`);
                                }
                            }
                            if (!fieldset) return;

                            let matchedInput = null;
                            if (meta.isNumericScale) {
                                matchedInput = fieldset.querySelector(`input[type="radio"][data-scale-value="${event.key}"]`);
                            } else if (event.key !== '0') {
                                matchedInput = fieldset.querySelector(`input[data-key-index="${event.key}"]`);
                            }

                            if (matchedInput) {
                                event.preventDefault();
                                this.clearQuestionError(meta.code, Number(matchedInput.dataset.itemNumber));
                                if (matchedInput.type === 'checkbox') {
                                    matchedInput.checked = !matchedInput.checked;
                                    matchedInput.dispatchEvent(new Event('change', { bubbles: true }));
                                } else if (!matchedInput.checked) {
                                    matchedInput.checked = true;
                                    matchedInput.dispatchEvent(new Event('change', { bubbles: true }));
                                }
                            }
                        }
                    },

                    toggleMobileSections() {
                        this.mobileSectionsOpen = !this.mobileSectionsOpen;
                        if (this.mobileSectionsOpen) {
                            this.$nextTick(() => {
                                this.scrollActiveStepIntoView();
                            });
                        }
                    },

                    goToStep(targetStep) {
                        if (targetStep <= Math.max(this.step, this.maxStep)) {
                            this.errorMessage = '';
                            this.invalidKeys = {};
                            this.step = targetStep;
                            this.mobileSectionsOpen = false;
                        }
                    },

                    scrollActiveStepIntoView() {
                        const centerInContainer = (container, item) => {
                            if (!container || !item) return;
                            const cRect = container.getBoundingClientRect();
                            const iRect = item.getBoundingClientRect();
                            const offset = (iRect.top - cRect.top) - (cRect.height / 2) + (iRect.height / 2);
                            container.scrollTop += offset;
                        };
                        const railList = this.$refs.desktopRailList;
                        if (railList) {
                            const activeRailBtn = railList.querySelector(`[data-rail-step="${this.step}"]`);
                            centerInContainer(railList, activeRailBtn);
                        }
                        const mobileList = this.$refs.mobileRailList;
                        if (mobileList) {
                            const activeMobileBtn = mobileList.querySelector(`[data-mobile-step="${this.step}"]`);
                            centerInContainer(mobileList, activeMobileBtn);
                        }
                    },

                    ensureSignaturePad() {
                        const canvas = document.getElementById('signature-pad');
                        if (!canvas || canvas.offsetWidth === 0) return;
                        if (this.pad && canvas.width > 0) return;

                        const ratio = Math.max(window.devicePixelRatio || 1, 1);
                        canvas.width = canvas.offsetWidth * ratio;
                        canvas.height = canvas.offsetHeight * ratio;
                        canvas.getContext("2d").scale(ratio, ratio);

                        this.pad = new window.SignaturePad(canvas, {
                            backgroundColor: 'rgb(255, 255, 255)'
                        });

                        if (this.signatureType === 'drawn' && this.signatureData) {
                            this.pad.fromDataURL(this.signatureData);
                        }

                        this.pad.addEventListener("endStroke", () => {
                            this.signatureData = this.pad.toDataURL('image/png');
                            if (this.errorMessage === 'consent') {
                                this.errorMessage = '';
                            }
                        });
                    },

                    clearSignature() {
                        if (this.pad) {
                            this.pad.clear();
                            this.signatureData = '';
                        }
                    },

                    updateTypedSignature() {
                        this.signatureData = (this.typedName || '').trim();
                        if (this.signatureData && this.errorMessage === 'consent') {
                            this.errorMessage = '';
                        }
                    },

                    async nextStep(category) {
                        if (this.isSubmitting) return;
                        this.errorMessage = '';
                        this.isSubmitting = true;

                        const form = document.getElementById('inventoryForm');
                        const formData = new FormData(form);

                        if (category === 'consent') {
                            if (!this.consentChecked || !this.signatureData) {
                                this.errorMessage = 'consent';
                                this.isSubmitting = false;
                                return;
                            }
                        } else {
                            if (!this.validateCurrentPageOrFlag()) {
                                this.isSubmitting = false;
                                return;
                            }
                            const meta = this.sectionMeta[this.step];
                            if (meta) {
                                const visible = this.visibleItemsForStep(this.step);
                                for (let idx = 0; idx < visible.length; idx++) {
                                    const itemNum = visible[idx];
                                    if (!this.isQuestionAnsweredByItem(this.step, itemNum)) {
                                        this.qIndex = Math.floor(idx / this.pageSize) * this.pageSize;
                                        this.invalidKeys[`${meta.code}|${itemNum}`] = true;
                                        this.errorMessage = 'question';
                                        this.isSubmitting = false;
                                        return;
                                    }
                                }
                            }
                        }

                        formData.append('category', category);
                        try {
                            const response = await fetch('{{ route("inventory.validate-section") }}', {
                                method: 'POST',
                                headers: {
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                },
                                body: formData
                            });

                            if (response.ok) {
                                this.invalidKeys = {};
                                if (this.step < this.totalSteps) {
                                    const nextSection = this.step + 1;
                                    if (this.sectionMeta[nextSection] && this.sectionQuestionCursor[nextSection] === undefined) {
                                        this.sectionQuestionCursor[nextSection] = 0;
                                    }
                                    this.step = nextSection;
                                }
                            } else {
                                this.errorMessage = category;
                            }
                        } catch (error) {
                            console.error('Validation error', error);
                            this.errorMessage = category;
                        } finally {
                            this.isSubmitting = false;
                        }
                    },

                    prevStep() {
                        this.prevQuestion();
                    },

                    recordTiming(category, itemNumber) {
                        const input = document.getElementById(`timing_${category}_${itemNumber}`);
                        if (!input) return;
                        if (input.value === "" || input.value === "0") {
                            const now = Date.now();
                            const key = `${category}|${itemNumber}`;
                            const shownAt = this.questionShownAt[key] || now;
                            const baseAt = Math.max(shownAt, this.lastPageInteractionAt || shownAt);
                            input.value = Math.max(1, now - baseAt);
                            this.lastPageInteractionAt = now;
                        }
                    },

                    handleFinalSubmit(event, category) {
                        if (this.isSubmitting) {
                            event.preventDefault();
                            return;
                        }
                        if (!this.consentChecked || !this.signatureData) {
                            event.preventDefault();
                            this.step = 0;
                            this.errorMessage = 'consent';
                            return;
                        }
                        if (!this.validateCurrentPageOrFlag()) {
                            event.preventDefault();
                            return;
                        }
                        for (let s = 1; s <= this.totalSteps; s++) {
                            const meta = this.sectionMeta[s];
                            if (!meta) continue;
                            const visible = this.visibleItemsForStep(s);
                            for (let idx = 0; idx < visible.length; idx++) {
                                const itemNum = visible[idx];
                                if (!this.isQuestionAnsweredByItem(s, itemNum)) {
                                    event.preventDefault();
                                    this.step = s;
                                    this.qIndex = Math.floor(idx / this.pageSize) * this.pageSize;
                                    this.invalidKeys[`${meta.code}|${itemNum}`] = true;
                                    this.errorMessage = 'question';
                                    return;
                                }
                            }
                        }
                        event.preventDefault();
                        const form = document.getElementById('inventoryForm');
                        if (!form) {
                            return;
                        }
                        this.submitForm();
                        this.isSubmitting = true;
                        HTMLFormElement.prototype.submit.call(form);
                    },

                    submitForm() {
                        document.querySelectorAll('input[name^="timings"]').forEach(input => {
                            if (input.value === "") input.value = 0;
                        });
                    }
                }));
            };

            document.addEventListener('alpine:init', registerInventoryForm);
            if (window.Alpine) {
                registerInventoryForm();
            }
        })();
    </script>
    @endpush
</x-app-layout>
