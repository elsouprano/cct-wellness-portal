<?php

namespace App\Support;

use App\Models\InventoryScore;
use App\Models\QuestionCategory;
use Illuminate\Support\Str;

class ScoreInterpretationHelper
{
    /**
     * Format stored subscale identifiers into clean display labels.
     */
    public static function formatSubscale(?string $subscaleName): string
    {
        if ($subscaleName === null || trim($subscaleName) === '') {
            return 'Total';
        }

        $trimmed = trim($subscaleName);
        $isLowerOrSnake = str_contains($trimmed, '_') || $trimmed === strtolower($trimmed);

        if ($isLowerOrSnake) {
            return Str::title(str_replace('_', ' ', $trimmed));
        }

        return $trimmed;
    }

    /**
     * Resolve a meaningful interpretation label and display tone for any InventoryScore row.
     *
     * @param  iterable<int, InventoryScore>|null  $categoryScores
     * @return array{label: string, tone: string}
     */
    public static function resolve(
        InventoryScore $score,
        ?QuestionCategory $category = null,
        ?iterable $categoryScores = null
    ): array {
        $storedLabel = $score->severity_label ?? $score->interpretation_label ?? null;
        if (filled($storedLabel)) {
            $labelStr = trim((string) $storedLabel);

            return [
                'label' => $labelStr,
                'tone' => self::toneForClinicalLabel($labelStr),
            ];
        }

        $catSlug = str_replace(['-', ' '], '_', strtolower(trim((string) $score->category_name)));
        $subSlug = $score->subscale_name !== null
            ? str_replace(['-', ' '], '_', strtolower(trim((string) $score->subscale_name)))
            : null;
        if ($subSlug === '') {
            $subSlug = null;
        }

        $raw = (int) ($score->raw_score ?? $score->score ?? 0);
        $isDass = in_array($catSlug, ['dass21', 'dass_21'], true);
        $effectiveScore = ($isDass && $score->scaled_score !== null) ? (int) $score->scaled_score : $raw;

        // Check loaded interpretationRanges on the category if present
        if ($category && $category->relationLoaded('interpretationRanges') && $category->interpretationRanges->isNotEmpty()) {
            $matchedRange = $category->interpretationRanges->first(function ($range) use ($subSlug, $effectiveScore) {
                $rangeSub = $range->subscale_tag !== null
                    ? str_replace(['-', ' '], '_', strtolower(trim((string) $range->subscale_tag)))
                    : null;
                if ($rangeSub === '') {
                    $rangeSub = null;
                }

                return $rangeSub === $subSlug
                    && $effectiveScore >= (int) $range->min_score
                    && $effectiveScore <= (int) $range->max_score;
            });

            if ($matchedRange) {
                return [
                    'label' => (string) $matchedRange->label,
                    'tone' => self::toneForClinicalLabel((string) $matchedRange->label, $matchedRange->color_tag),
                ];
            }
        }

        // DASS-21 official cutoffs / total explanation
        if ($isDass) {
            if ($subSlug !== null) {
                $scaled = $score->scaled_score !== null ? (int) $score->scaled_score : ($raw * 2);
                $label = self::dassSeverityLabel($subSlug, $scaled);

                if ($label !== null) {
                    return [
                        'label' => $label,
                        'tone' => self::toneForClinicalLabel($label),
                    ];
                }
            } else {
                return [
                    'label' => 'Composite Sum (Evaluated per Subscale)',
                    'tone' => 'neutral',
                ];
            }
        }

        // Big Five composite total sums 5 orthogonal personality traits
        if ($catSlug === 'big_five' && $subSlug === null) {
            return [
                'label' => 'Composite Sum (Interpret per Trait)',
                'tone' => 'neutral',
            ];
        }

        // Learning Style Inventory modality preference ranking
        if ($catSlug === 'learning_style') {
            $rows = collect($categoryScores ?? [$score]);
            $sum = (int) $rows->sum(fn ($r) => (int) ($r->raw_score ?? 0));
            $max = (int) $rows->max(fn ($r) => (int) ($r->raw_score ?? 0));
            $min = (int) $rows->min(fn ($r) => (int) ($r->raw_score ?? 0));

            if ($max <= 0 || $sum <= 0) {
                return [
                    'label' => 'No Selections Recorded',
                    'tone' => 'neutral',
                ];
            }

            $pct = (int) round(($raw / $sum) * 100);
            if ($raw === $max) {
                $ties = $rows->filter(fn ($r) => (int) ($r->raw_score ?? 0) === $max)->count();

                return [
                    'label' => ($ties > 1 ? 'Co-Dominant Preference' : 'Dominant Preference') . " ({$pct}%)",
                    'tone' => 'info',
                ];
            }

            if ($raw > $min) {
                return [
                    'label' => "Secondary Preference ({$pct}%)",
                    'tone' => 'neutral',
                ];
            }

            return [
                'label' => "Supporting Modality ({$pct}%)",
                'tone' => 'neutral',
            ];
        }

        // EAT-10 official screening threshold (>= 3 indicates swallowing difficulty risk)
        if ($catSlug === 'eat' && $subSlug === null) {
            return $raw >= 3
                ? ['label' => 'Elevated (Meets >= 3 Screening Cutoff)', 'tone' => 'warning']
                : ['label' => 'Normal (Below Screening Cutoff)', 'tone' => 'success'];
        }

        // Scale-proportional descriptive band for all numeric instruments & subscales
        [$scaleMin, $scaleMax, $itemCount] = self::resolveScaleBounds($catSlug, $subSlug, $category);

        if ($scaleMin !== null && $scaleMax !== null && $itemCount > 0) {
            $minPossible = $itemCount * $scaleMin;
            $maxPossible = $itemCount * $scaleMax;

            if ($maxPossible > $minPossible) {
                $ratio = max(0.0, min(1.0, ($raw - $minPossible) / ($maxPossible - $minPossible)));

                if ($ratio < 0.34) {
                    return [
                        'label' => "Low Range ({$minPossible}–{$maxPossible})",
                        'tone' => 'neutral',
                    ];
                }
                if ($ratio <= 0.66) {
                    return [
                        'label' => "Moderate Range ({$minPossible}–{$maxPossible})",
                        'tone' => 'info',
                    ];
                }

                return [
                    'label' => "High Range ({$minPossible}–{$maxPossible})",
                    'tone' => 'info',
                ];
            }
        }

        return [
            'label' => "Recorded Score ({$raw})",
            'tone' => 'neutral',
        ];
    }

    /**
     * Determine [scaleMin, scaleMax, itemCount] from loaded category metadata or fallback table.
     *
     * @return array{0: ?int, 1: ?int, 2: int}
     */
    private static function resolveScaleBounds(string $catSlug, ?string $subSlug, ?QuestionCategory $category): array
    {
        $scaleMin = $category?->scale_min !== null ? (int) $category->scale_min : null;
        $scaleMax = $category?->scale_max !== null ? (int) $category->scale_max : null;
        $itemCount = 0;

        if ($category && $category->relationLoaded('questionItems') && $category->questionItems->isNotEmpty()) {
            if ($subSlug === null) {
                $itemCount = $category->questionItems->count();
            } else {
                $itemCount = $category->questionItems->filter(function ($item) use ($subSlug) {
                    $subName = $item->subcategory?->name ?? $item->subscale_tag;
                    if (! $subName) {
                        return false;
                    }
                    $normalized = str_replace(['-', ' '], '_', strtolower(trim((string) $subName)));

                    return $normalized === $subSlug;
                })->count();
            }
        }

        $fallback = self::fallbackBounds($catSlug, $subSlug);

        if ($scaleMin === null) {
            $scaleMin = $fallback[0];
        }
        if ($scaleMax === null) {
            $scaleMax = $fallback[1];
        }
        if ($itemCount <= 0) {
            $itemCount = $fallback[2];
        }

        return [$scaleMin, $scaleMax, $itemCount];
    }

    /**
     * Fallback [scaleMin, scaleMax, itemCount] table aligned with QuestionBank seeders.
     *
     * @return array{0: ?int, 1: ?int, 2: int}
     */
    private static function fallbackBounds(string $catSlug, ?string $subSlug): array
    {
        return match ($catSlug) {
            'ars30' => [1, 5, 30],
            'erq' => [1, 7, 10],
            'work_values' => [1, 5, 45],
            'irq' => [1, 6, 32],
            'eat' => [0, 4, 10],
            'big_five' => $subSlug === null ? [1, 5, 50] : [1, 5, 10],
            'cat' => match ($subSlug) {
                'worried_cluster', 'liked_cluster' => [1, 7, 5],
                default => [1, 7, 19],
            },
            'bpaq' => match ($subSlug) {
                'anger' => [1, 5, 7],
                'physical_aggression' => [1, 5, 9],
                'hostility' => [1, 5, 8],
                'verbal_aggression' => [1, 5, 5],
                default => [1, 5, 29],
            },
            'ffmq' => match ($subSlug) {
                'non_reactivity_to_inner_experience', 'non_reactivity' => [1, 5, 7],
                null => [1, 5, 39],
                default => [1, 5, 8],
            },
            default => [null, null, 0],
        };
    }

    private static function dassSeverityLabel(string $subSlug, int $scaledScore): ?string
    {
        return match ($subSlug) {
            'depression' => match (true) {
                $scaledScore <= 9 => 'Normal',
                $scaledScore <= 13 => 'Mild',
                $scaledScore <= 20 => 'Moderate',
                $scaledScore <= 27 => 'Severe',
                default => 'Extremely Severe',
            },
            'anxiety' => match (true) {
                $scaledScore <= 7 => 'Normal',
                $scaledScore <= 9 => 'Mild',
                $scaledScore <= 14 => 'Moderate',
                $scaledScore <= 19 => 'Severe',
                default => 'Extremely Severe',
            },
            'stress' => match (true) {
                $scaledScore <= 14 => 'Normal',
                $scaledScore <= 18 => 'Mild',
                $scaledScore <= 25 => 'Moderate',
                $scaledScore <= 33 => 'Severe',
                default => 'Extremely Severe',
            },
            default => null,
        };
    }

    private static function toneForClinicalLabel(string $label, ?string $colorTag = null): string
    {
        $lower = strtolower($label);
        if (str_contains($lower, 'extremely') || str_contains($lower, 'severe') || str_contains($lower, 'high')) {
            return 'danger';
        }
        if (str_contains($lower, 'moderate') || str_contains($lower, 'mild') || str_contains($lower, 'elevated')) {
            return 'warning';
        }
        if (str_contains($lower, 'normal') || str_contains($lower, 'low')) {
            return 'success';
        }

        return match (strtolower((string) $colorTag)) {
            'red', 'purple' => 'danger',
            'orange', 'yellow' => 'warning',
            'green' => 'success',
            default => 'info',
        };
    }
}
