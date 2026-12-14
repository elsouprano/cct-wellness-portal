<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionItemCondition extends Model
{
    public const SUPPORTED_OPERATORS = ['in', 'not_in', 'equals'];

    protected $fillable = [
        'question_category_id',
        'dependent_item_id',
        'parent_item_id',
        'group_index',
        'operator',
        'trigger_values',
    ];

    protected $casts = [
        'group_index' => 'integer',
        'trigger_values' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $condition): void {
            if ((int) $condition->dependent_item_id === (int) $condition->parent_item_id) {
                throw new \InvalidArgumentException('A question cannot depend on itself.');
            }

            $dependent = $condition->dependentItem()->first();
            $parent = $condition->parentItem()->first();

            if (! $dependent || ! $parent) {
                throw new \InvalidArgumentException('Both parent and dependent questions must exist.');
            }

            if ((int) $dependent->question_category_id !== (int) $condition->question_category_id
                || (int) $parent->question_category_id !== (int) $condition->question_category_id
                || (int) $dependent->question_category_id !== (int) $parent->question_category_id) {
                throw new \InvalidArgumentException('Parent and dependent questions must belong to the same category.');
            }

            if ((int) $parent->item_number >= (int) $dependent->item_number) {
                throw new \InvalidArgumentException('A conditional question must reference an earlier question in the same category.');
            }

            $operator = $condition->operator ?: 'in';
            if (! in_array($operator, self::SUPPORTED_OPERATORS, true)) {
                throw new \InvalidArgumentException("Unsupported condition operator '{$operator}'.");
            }
            $condition->operator = $operator;

            $values = is_array($condition->trigger_values)
                ? array_values(array_filter(array_map(static fn ($v) => trim((string) $v), $condition->trigger_values), static fn (string $v) => $v !== ''))
                : [];

            if ($values === []) {
                throw new \InvalidArgumentException('At least one trigger answer value is required.');
            }

            $condition->trigger_values = $values;
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(QuestionCategory::class, 'question_category_id');
    }

    public function dependentItem(): BelongsTo
    {
        return $this->belongsTo(QuestionItem::class, 'dependent_item_id');
    }

    public function parentItem(): BelongsTo
    {
        return $this->belongsTo(QuestionItem::class, 'parent_item_id');
    }

    /**
     * Validate conditional rules across all submitted items for a QuestionCategory.
     *
     * @param  array<int|string, mixed>  $rawItems
     */
    public static function validateCategoryConditions(
        \Illuminate\Contracts\Validation\Validator $validator,
        string $scaleType,
        ?int $scaleMin,
        ?int $scaleMax,
        ?string $defaultOptionsRaw,
        array $rawItems
    ): void {
        $itemsByNumber = [];
        foreach ($rawItems as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }
            $num = isset($item['item_number']) && is_numeric($item['item_number']) ? (int) $item['item_number'] : null;
            if ($num !== null) {
                $itemsByNumber[$num] = $item;
            }
        }

        $defaultOpts = $scaleType === 'multiple_choice_unscored'
            ? (QuestionItem::parseOptionsText($defaultOptionsRaw) ?? [])
            : [];

        $numericOptions = [];
        if ($scaleType === 'numeric_scale' && $scaleMin !== null && $scaleMax !== null && $scaleMax >= $scaleMin) {
            for ($n = $scaleMin; $n <= $scaleMax; $n++) {
                $numericOptions[] = (string) $n;
            }
        }

        foreach ($rawItems as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }

            $isConditional = filter_var($item['is_conditional'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if (! $isConditional) {
                continue;
            }

            $itemNum = isset($item['item_number']) && is_numeric($item['item_number']) ? (int) $item['item_number'] : ($idx + 1);
            $groups = $item['condition_groups'] ?? [];
            if (! is_array($groups) || $groups === []) {
                $validator->errors()->add("items.{$idx}.condition_groups", "Conditional Question #{$itemNum} must have at least one condition rule.");
                continue;
            }

            $hasValidGroup = false;
            foreach ($groups as $gIdx => $group) {
                $rules = is_array($group) ? ($group['rules'] ?? []) : [];
                if (! is_array($rules) || $rules === []) {
                    $validator->errors()->add("items.{$idx}.condition_groups.{$gIdx}.rules", "Condition group in Question #{$itemNum} must contain at least one rule.");
                    continue;
                }

                $hasValidGroup = true;
                $seenParentsInGroup = [];

                foreach ($rules as $rIdx => $rule) {
                    if (! is_array($rule)) {
                        continue;
                    }

                    $parentNumRaw = $rule['parent_item_number'] ?? null;
                    if ($parentNumRaw === null || $parentNumRaw === '' || ! is_numeric($parentNumRaw)) {
                        $validator->errors()->add("items.{$idx}.condition_groups.{$gIdx}.rules.{$rIdx}.parent_item_number", "Please select a parent question for Question #{$itemNum}.");
                        continue;
                    }

                    $parentNum = (int) $parentNumRaw;
                    if (! isset($itemsByNumber[$parentNum])) {
                        $validator->errors()->add("items.{$idx}.condition_groups.{$gIdx}.rules.{$rIdx}.parent_item_number", "Selected parent Question #{$parentNum} does not exist in this category.");
                        continue;
                    }

                    if ($parentNum === $itemNum) {
                        $validator->errors()->add("items.{$idx}.condition_groups.{$gIdx}.rules.{$rIdx}.parent_item_number", "Question #{$itemNum} cannot depend on itself.");
                        continue;
                    }

                    if ($parentNum > $itemNum) {
                        $validator->errors()->add("items.{$idx}.condition_groups.{$gIdx}.rules.{$rIdx}.parent_item_number", "Question #{$itemNum} can only depend on an earlier question (Parent #{$parentNum} must have a lower item number).");
                        continue;
                    }

                    if (isset($seenParentsInGroup[$parentNum])) {
                        $validator->errors()->add("items.{$idx}.condition_groups.{$gIdx}.rules.{$rIdx}.parent_item_number", "Parent Question #{$parentNum} can only appear once in the same AND group.");
                        continue;
                    }
                    $seenParentsInGroup[$parentNum] = true;

                    $triggerValues = $rule['trigger_values'] ?? [];
                    $normalizedTriggers = is_array($triggerValues)
                        ? array_values(array_filter(array_map(static fn ($v) => trim((string) $v), $triggerValues), static fn (string $v): bool => $v !== ''))
                        : [];

                    if ($normalizedTriggers === []) {
                        $validator->errors()->add("items.{$idx}.condition_groups.{$gIdx}.rules.{$rIdx}.trigger_values", "Please select at least one trigger answer from Question #{$parentNum}.");
                        continue;
                    }

                    $parentItem = $itemsByNumber[$parentNum];
                    $parentRespType = (string) ($parentItem['response_type'] ?? 'default');
                    if (in_array($parentRespType, ['text', 'likert_matrix'], true)) {
                        $validator->errors()->add(
                            "items.{$idx}.condition_groups.{$gIdx}.rules.{$rIdx}.parent_item_number",
                            "Parent Question #{$parentNum} cannot be used as a conditional trigger."
                        );
                        continue;
                    }
                    if ($parentRespType === 'likert_scale') {
                        $pCfg = is_array($parentItem['response_config'] ?? null) ? $parentItem['response_config'] : [];
                        $allowedForParent = [];
                        if (isset($pCfg['scale_min'], $pCfg['scale_max']) && is_numeric($pCfg['scale_min']) && is_numeric($pCfg['scale_max']) && (int) $pCfg['scale_max'] >= (int) $pCfg['scale_min']) {
                            for ($n = (int) $pCfg['scale_min']; $n <= (int) $pCfg['scale_max']; $n++) {
                                $allowedForParent[] = (string) $n;
                            }
                        }
                    } elseif (in_array($parentRespType, ['multiple_choice', 'multiple_select'], true)) {
                        $allowedForParent = QuestionItem::parseOptionsText(is_string($parentItem['options'] ?? null) ? $parentItem['options'] : null) ?? $defaultOpts;
                    } else {
                        $allowedForParent = $scaleType === 'multiple_choice_unscored'
                            ? (QuestionItem::parseOptionsText(is_string($parentItem['options'] ?? null) ? $parentItem['options'] : null) ?? $defaultOpts)
                            : $numericOptions;
                    }

                    foreach ($normalizedTriggers as $tv) {
                        if (! in_array($tv, $allowedForParent, true)) {
                            $validator->errors()->add(
                                "items.{$idx}.condition_groups.{$gIdx}.rules.{$rIdx}.trigger_values",
                                "Trigger answer '{$tv}' is not a valid option for Parent Question #{$parentNum}."
                            );
                        }
                    }
                }
            }

            if (! $hasValidGroup) {
                $validator->errors()->add("items.{$idx}.condition_groups", "Conditional Question #{$itemNum} must have at least one valid condition.");
            }
        }
    }
}
