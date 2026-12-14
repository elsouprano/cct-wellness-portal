<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuestionItem extends Model
{
    public const SUPPORTED_RESPONSE_TYPES = [
        'default',
        'multiple_choice',
        'multiple_select',
        'likert_scale',
        'likert_matrix',
        'text',
    ];

    protected $fillable = [
        'question_category_id',
        'question_subcategory_id',
        'question_part_id',
        'item_number',
        'prompt',
        'options',
        'response_type',
        'response_config',
        'allow_multiple',
        'is_required',
        'subscale_tag'
    ];

    protected $casts = [
        'options' => 'array',
        'response_config' => 'array',
        'allow_multiple' => 'boolean',
        'is_required' => 'boolean',
        'archived_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $item): void {
            if ($item->isDirty('archived_at') && $item->archived_at !== null && $item->hasActiveDependents()) {
                throw new \InvalidArgumentException('Cannot archive a parent question while active dependent questions reference it.');
            }
        });
    }

    public function isTextResponse(): bool
    {
        return $this->response_type === 'text';
    }

    public function isLikertScale(): bool
    {
        return $this->response_type === 'likert_scale';
    }

    public function isLikertMatrix(): bool
    {
        return $this->response_type === 'likert_matrix';
    }

    public function allowsMultiple(?QuestionCategory $category = null): bool
    {
        if ($this->isTextResponse() || $this->isLikertScale() || $this->isLikertMatrix() || $this->response_type === 'multiple_choice') {
            return false;
        }

        if ($this->response_type === 'multiple_select') {
            return true;
        }

        if ($this->allow_multiple !== null) {
            return (bool) $this->allow_multiple;
        }

        $cat = $category ?? $this->questionCategory;

        return (bool) ($cat?->allow_multiple ?? false);
    }

    /**
     * Resolve effective answer options, preferring custom item options over category defaults.
     *
     * @return array<int, string>
     */
    public function effectiveOptions(?QuestionCategory $category = null): array
    {
        if ($this->isTextResponse() || $this->isLikertScale() || $this->isLikertMatrix()) {
            return [];
        }

        $custom = is_array($this->options)
            ? array_values(array_filter(array_map(static fn ($v) => trim((string) $v), $this->options), static fn (string $v) => $v !== ''))
            : [];

        if ($custom !== []) {
            return $custom;
        }

        $cat = $category ?? $this->questionCategory;

        return is_array($cat?->default_options)
            ? array_values(array_filter(array_map(static fn ($v) => trim((string) $v), $cat->default_options), static fn (string $v) => $v !== ''))
            : [];
    }

    /**
     * Resolve effective numeric scale configuration for likert_scale, likert_matrix, or numeric_scale categories.
     *
     * @return array{scale_min: int, scale_max: int, scale_labels: array<int|string, string>}|null
     */
    public function effectiveScaleConfig(?QuestionCategory $category = null): ?array
    {
        $cfg = is_array($this->response_config) ? $this->response_config : [];
        if (($this->isLikertScale() || $this->isLikertMatrix())
            && isset($cfg['scale_min'], $cfg['scale_max'])
            && is_numeric($cfg['scale_min'])
            && is_numeric($cfg['scale_max'])
            && (int) $cfg['scale_max'] > (int) $cfg['scale_min']) {
            return [
                'scale_min' => (int) $cfg['scale_min'],
                'scale_max' => (int) $cfg['scale_max'],
                'scale_labels' => is_array($cfg['scale_labels'] ?? null) ? $cfg['scale_labels'] : [],
            ];
        }

        $cat = $category ?? $this->questionCategory;
        if ($cat && $cat->scale_min !== null && $cat->scale_max !== null && (int) $cat->scale_max > (int) $cat->scale_min) {
            return [
                'scale_min' => (int) $cat->scale_min,
                'scale_max' => (int) $cat->scale_max,
                'scale_labels' => is_array($cat->scale_labels) ? $cat->scale_labels : [],
            ];
        }

        return null;
    }

    /**
     * Normalized statement rows for a likert_matrix item.
     *
     * @return array<int, array{key: string, label: string}>
     */
    public function matrixRows(): array
    {
        if (! $this->isLikertMatrix()) {
            return [];
        }

        $cfg = is_array($this->response_config) ? $this->response_config : [];
        $rows = is_array($cfg['rows'] ?? null) ? $cfg['rows'] : [];
        $normalized = [];

        foreach ($rows as $idx => $row) {
            if (! is_array($row)) {
                continue;
            }
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $key = trim((string) ($row['key'] ?? ''));
            if ($key === '') {
                $key = 'r' . ($idx + 1);
            }
            $normalized[] = ['key' => $key, 'label' => $label];
        }

        return $normalized;
    }

    /**
     * Parse newline-delimited option text into non-empty trimmed options, or null when empty.
     *
     * @return array<int, string>|null
     */
    public static function parseOptionsText(?string $raw): ?array
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $parsed = array_values(array_filter(
            array_map(static fn ($line) => trim((string) $line), preg_split('/\r\n|\r|\n/', $raw) ?: []),
            static fn (string $opt) => $opt !== ''
        ));

        return $parsed === [] ? null : $parsed;
    }

    /**
     * Determine whether parsed options contain case-insensitive duplicates.
     *
     * @param  array<int, string>  $options
     */
    public static function hasDuplicateOptions(array $options): bool
    {
        $normalized = array_map(static fn (string $opt) => mb_strtolower($opt), $options);

        return count($normalized) !== count(array_unique($normalized));
    }

    /**
     * Validate category default options and per-item custom options for multiple-choice categories.
     *
     * @param  array<int|string, mixed>  $rawItems
     */
    public static function validateMultipleChoiceOptions(\Illuminate\Contracts\Validation\Validator $validator, ?string $defaultOptionsRaw, array $rawItems): void
    {
        $defaultOpts = self::parseOptionsText($defaultOptionsRaw);
        if ($defaultOpts !== null) {
            if (count($defaultOpts) < 2) {
                $validator->errors()->add('default_options', 'Default options must contain at least 2 distinct choices.');
            } elseif (self::hasDuplicateOptions($defaultOpts)) {
                $validator->errors()->add('default_options', 'Default options must not contain duplicate choices.');
            }
        }

        $hasUsableDefaults = $defaultOpts !== null && count($defaultOpts) >= 2 && ! self::hasDuplicateOptions($defaultOpts);

        foreach ($rawItems as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }

            $respType = $item['response_type'] ?? 'default';
            if (in_array($respType, ['text', 'likert_scale', 'likert_matrix'], true)) {
                continue;
            }

            $itemOpts = self::parseOptionsText(is_string($item['options'] ?? null) ? $item['options'] : null);
            if ($itemOpts !== null) {
                if (count($itemOpts) < 2) {
                    $validator->errors()->add("items.{$idx}.options", 'Custom options must contain at least 2 distinct choices.');
                } elseif (self::hasDuplicateOptions($itemOpts)) {
                    $validator->errors()->add("items.{$idx}.options", 'Custom options must not contain duplicate choices.');
                }
            } elseif (! $hasUsableDefaults) {
                $validator->errors()->add("items.{$idx}.options", 'Custom options are required when the category has no default options.');
            }
        }
    }

    public function questionCategory()
    {
        return $this->belongsTo(QuestionCategory::class);
    }

    public function subcategory()
    {
        return $this->belongsTo(QuestionSubcategory::class, 'question_subcategory_id');
    }

    public function part()
    {
        return $this->belongsTo(QuestionPart::class, 'question_part_id');
    }

    /**
     * Validate per-item response_type configurations (likert_scale, likert_matrix, multiple_choice/multiple_select).
     *
     * @param  array<int|string, mixed>  $rawItems
     */
    public static function validateResponseTypeConfigs(
        \Illuminate\Contracts\Validation\Validator $validator,
        string $scaleType,
        ?string $defaultOptionsRaw,
        array $rawItems
    ): void {
        $defaultOpts = self::parseOptionsText($defaultOptionsRaw);
        $hasUsableDefaults = $defaultOpts !== null && count($defaultOpts) >= 2 && ! self::hasDuplicateOptions($defaultOpts);

        foreach ($rawItems as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }

            $respType = (string) ($item['response_type'] ?? 'default');
            $cfg = is_array($item['response_config'] ?? null) ? $item['response_config'] : [];

            if (in_array($respType, ['likert_scale', 'likert_matrix'], true)) {
                $min = isset($cfg['scale_min']) && is_numeric($cfg['scale_min']) ? (int) $cfg['scale_min'] : null;
                $max = isset($cfg['scale_max']) && is_numeric($cfg['scale_max']) ? (int) $cfg['scale_max'] : null;

                if ($min === null) {
                    $validator->errors()->add("items.{$idx}.response_config.scale_min", 'Scale minimum is required for Likert questions.');
                }
                if ($max === null) {
                    $validator->errors()->add("items.{$idx}.response_config.scale_max", 'Scale maximum is required for Likert questions.');
                } elseif ($min !== null && $max <= $min) {
                    $validator->errors()->add("items.{$idx}.response_config.scale_max", 'Scale maximum must be greater than scale minimum.');
                } elseif ($min !== null && ($max - $min) > 15) {
                    $validator->errors()->add("items.{$idx}.response_config.scale_max", 'Likert scale span cannot exceed 16 points.');
                }

                if ($respType === 'likert_matrix') {
                    $rows = is_array($cfg['rows'] ?? null) ? $cfg['rows'] : [];
                    $validRows = 0;
                    $seenKeys = [];
                    foreach ($rows as $rIdx => $row) {
                        $label = is_array($row) ? trim((string) ($row['label'] ?? '')) : '';
                        $key = is_array($row) ? trim((string) ($row['key'] ?? '')) : '';
                        if ($key === '') {
                            $key = 'r' . ($rIdx + 1);
                        }
                        if ($label !== '') {
                            if (isset($seenKeys[$key])) {
                                $validator->errors()->add("items.{$idx}.response_config.rows.{$rIdx}.key", "Duplicate matrix row key '{$key}'.");
                            }
                            $seenKeys[$key] = true;
                            $validRows++;
                        }
                    }
                    if ($validRows < 1) {
                        $validator->errors()->add("items.{$idx}.response_config.rows", 'Likert Matrix questions must contain at least one statement row.');
                    }
                }
            } elseif (in_array($respType, ['multiple_choice', 'multiple_select'], true) && $scaleType !== 'multiple_choice_unscored') {
                $itemOpts = self::parseOptionsText(is_string($item['options'] ?? null) ? $item['options'] : null);
                if ($itemOpts !== null) {
                    if (count($itemOpts) < 2) {
                        $validator->errors()->add("items.{$idx}.options", 'Custom options must contain at least 2 distinct choices.');
                    } elseif (self::hasDuplicateOptions($itemOpts)) {
                        $validator->errors()->add("items.{$idx}.options", 'Custom options must not contain duplicate choices.');
                    }
                } elseif (! $hasUsableDefaults) {
                    $validator->errors()->add("items.{$idx}.options", 'Please provide at least 2 answer options for this multiple-choice question.');
                }
            }
        }
    }

    public function conditions()
    {
        return $this->hasMany(QuestionItemCondition::class, 'dependent_item_id')
            ->orderBy('group_index')
            ->orderBy('id');
    }

    public function dependentConditions()
    {
        return $this->hasMany(QuestionItemCondition::class, 'parent_item_id');
    }

    public function hasActiveDependents(): bool
    {
        return $this->dependentConditions()
            ->whereHas('dependentItem', static function ($query): void {
                $query->whereNull('archived_at');
            })
            ->exists();
    }
}
