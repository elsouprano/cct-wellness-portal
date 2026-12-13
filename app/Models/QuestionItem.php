<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuestionItem extends Model
{
    protected $fillable = [
        'question_category_id',
        'question_subcategory_id',
        'item_number',
        'prompt',
        'options',
        'response_type',
        'allow_multiple',
        'is_required',
        'subscale_tag'
    ];

    protected $casts = [
        'options' => 'array',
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

    public function allowsMultiple(?QuestionCategory $category = null): bool
    {
        if ($this->isTextResponse()) {
            return false;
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
        if ($this->isTextResponse()) {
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

            if (($item['response_type'] ?? null) === 'text') {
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
