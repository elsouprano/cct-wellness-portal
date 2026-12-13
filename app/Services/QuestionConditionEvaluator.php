<?php

namespace App\Services;

use App\Models\QuestionCategory;
use App\Models\QuestionItem;

class QuestionConditionEvaluator
{
    /**
     * Combine saved active-draft answers, newly submitted answers, and explicit clearing markers
     * into an effective response map keyed by item_number.
     *
     * Missing keys in $submittedResponses preserve $savedResponses (supporting partial autosave).
     * Explicit clears ($clearedItemNumbers or empty submitted values) override $savedResponses.
     *
     * @param  iterable<int, QuestionItem>  $items
     * @param  array<int|string, mixed>  $savedResponses
     * @param  array<int|string, mixed>  $submittedResponses
     * @param  array<int, int|string>  $clearedItemNumbers
     * @return array<int, mixed>
     */
    public function buildEffectiveResponseMap(
        iterable $items,
        array $savedResponses,
        array $submittedResponses,
        array $clearedItemNumbers = []
    ): array {
        $clearedSet = [];
        foreach ($clearedItemNumbers as $num) {
            $clearedSet[(int) $num] = true;
        }

        $effective = [];
        foreach ($items as $item) {
            $num = (int) $item->item_number;

            if (isset($clearedSet[$num])) {
                continue;
            }

            if (array_key_exists($num, $submittedResponses) || array_key_exists((string) $num, $submittedResponses)) {
                $val = array_key_exists($num, $submittedResponses)
                    ? $submittedResponses[$num]
                    : $submittedResponses[(string) $num];

                if (! $this->isEmptyAnswer($val)) {
                    $effective[$num] = $val;
                }

                continue;
            }

            if (array_key_exists($num, $savedResponses) || array_key_exists((string) $num, $savedResponses)) {
                $savedVal = array_key_exists($num, $savedResponses)
                    ? $savedResponses[$num]
                    : $savedResponses[(string) $num];

                if (! $this->isEmptyAnswer($savedVal)) {
                    $effective[$num] = $savedVal;
                }
            }
        }

        return $effective;
    }

    /**
     * Evaluate DNF (OR-of-ANDs) conditional visibility for every item in a category.
     *
     * @param  array<int|string, mixed>  $responsesByItemNumber
     * @return array{
     *     visibility: array<int, bool>,
     *     visible_items: array<int, int>,
     *     hidden_items: array<int, int>
     * }
     */
    public function evaluateCategory(QuestionCategory $category, array $responsesByItemNumber): array
    {
        $category->loadMissing('questionItems.conditions');

        $items = $category->questionItems->sortBy('item_number')->values();
        $itemsById = $items->keyBy('id');

        $normalizedResponses = [];
        foreach ($responsesByItemNumber as $key => $value) {
            $normalizedResponses[(int) $key] = $value;
        }

        $visibility = [];
        $visibleItems = [];
        $hiddenItems = [];

        foreach ($items as $item) {
            $itemNumber = (int) $item->item_number;
            $conditions = $item->conditions;

            if ($conditions->isEmpty()) {
                $isVisible = true;
            } else {
                $grouped = $conditions->groupBy(static fn ($c): int => (int) ($c->group_index ?? 0));
                $isVisible = false;

                // OR across groups
                foreach ($grouped as $groupRules) {
                    $groupSatisfied = true;

                    // AND within a group
                    foreach ($groupRules as $rule) {
                        $parent = $itemsById->get($rule->parent_item_id);
                        if (! $parent) {
                            $groupSatisfied = false;
                            break;
                        }

                        $parentNum = (int) $parent->item_number;
                        if (! ($visibility[$parentNum] ?? false)) {
                            $groupSatisfied = false;
                            break;
                        }

                        $rawAnswer = $normalizedResponses[$parentNum] ?? null;
                        if (! $this->matchesRule($rawAnswer, (string) ($rule->operator ?: 'in'), (array) $rule->trigger_values, $parent, $category)) {
                            $groupSatisfied = false;
                            break;
                        }
                    }

                    if ($groupSatisfied) {
                        $isVisible = true;
                        break;
                    }
                }
            }

            $visibility[$itemNumber] = $isVisible;
            if ($isVisible) {
                $visibleItems[] = $itemNumber;
            } else {
                $hiddenItems[] = $itemNumber;
            }
        }

        return [
            'visibility' => $visibility,
            'visible_items' => $visibleItems,
            'hidden_items' => $hiddenItems,
        ];
    }

    /**
     * @param  array<int, string>  $triggerValues
     */
    private function matchesRule(
        mixed $rawAnswer,
        string $operator,
        array $triggerValues,
        ?QuestionItem $parent = null,
        ?QuestionCategory $category = null
    ): bool {
        if ($this->isEmptyAnswer($rawAnswer)) {
            return false;
        }

        $candidates = $this->normalizeAnswerValues($rawAnswer, $parent, $category);
        $normalizedTriggers = array_values(array_filter(
            array_map(static fn ($v) => trim((string) $v), $triggerValues),
            static fn (string $v): bool => $v !== ''
        ));

        if ($normalizedTriggers === []) {
            return false;
        }

        $matched = false;
        foreach ($candidates as $candidate) {
            foreach ($normalizedTriggers as $trigger) {
                if ($candidate === $trigger) {
                    $matched = true;
                    break 2;
                }

                // Match "Others: <custom text>" against an "Others..." trigger option
                if (preg_match('/^others?\b/i', $trigger) === 1
                    && preg_match('/^others?\s*:/i', $candidate) === 1) {
                    $matched = true;
                    break 2;
                }
            }
        }

        return match ($operator) {
            'not_in' => ! $matched,
            'in', 'equals' => $matched,
            default => false,
        };
    }

    private function isEmptyAnswer(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }
        if (is_array($value)) {
            return count(array_filter($value, static fn ($v) => trim((string) $v) !== '')) === 0;
        }

        return trim((string) $value) === '';
    }

    /**
     * @return array<int, string>
     */
    private function normalizeAnswerValues(
        mixed $rawAnswer,
        ?QuestionItem $parent = null,
        ?QuestionCategory $category = null
    ): array {
        if (is_array($rawAnswer)) {
            return array_values(array_filter(
                array_map(static fn ($v) => trim((string) $v), $rawAnswer),
                static fn (string $v): bool => $v !== ''
            ));
        }

        $str = trim((string) $rawAnswer);
        if ($str === '') {
            return [];
        }

        if (str_starts_with($str, '[')) {
            $decoded = json_decode($str, true);
            if (is_array($decoded)) {
                return array_values(array_filter(
                    array_map(static fn ($v) => trim((string) $v), $decoded),
                    static fn (string $v): bool => $v !== ''
                ));
            }
        }

        if ($parent && $parent->allowsMultiple($category)) {
            return $this->splitSavedMultiSelectString($str, $parent->effectiveOptions($category));
        }

        return [$str];
    }

    /**
     * Split a saved comma-separated multi-select string while preserving any known options that contain commas.
     *
     * @param  array<int, string>  $allowedOptions
     * @return array<int, string>
     */
    private function splitSavedMultiSelectString(string $str, array $allowedOptions): array
    {
        if (in_array($str, $allowedOptions, true)) {
            return [$str];
        }

        $tokens = [];
        $remaining = $str;

        // Match longer options containing commas first so they are not broken by explode(',')
        $commaOptions = array_values(array_filter($allowedOptions, static fn (string $opt): bool => str_contains($opt, ',')));
        usort($commaOptions, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($commaOptions as $opt) {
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
                $trimmed = trim($part);
                if ($trimmed !== '' && ! in_array($trimmed, $tokens, true)) {
                    $tokens[] = $trimmed;
                }
            }
        }

        return $tokens;
    }
}
