<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryResponse extends Model
{
    protected $fillable = [
        'inventory_submission_id',
        'category',
        'item_number',
        'response_value',
        'question_prompt',
        'prompt_is_reconstructed',
    ];

    protected $casts = [
        'prompt_is_reconstructed' => 'boolean',
    ];

    /**
     * Resolve the display prompt and provenance for this response.
     *
     * @return array{prompt: string, is_snapshot: bool, is_reconstructed: bool}
     */
    public function resolvePrompt(?string $fallbackPrompt = null, string $missingLabel = 'Question prompt unavailable'): array
    {
        if (filled($this->question_prompt)) {
            $isReconstructed = (bool) $this->prompt_is_reconstructed;

            return [
                'prompt' => (string) $this->question_prompt,
                'is_snapshot' => ! $isReconstructed,
                'is_reconstructed' => $isReconstructed,
            ];
        }

        if (filled($fallbackPrompt)) {
            return [
                'prompt' => (string) $fallbackPrompt,
                'is_snapshot' => false,
                'is_reconstructed' => true,
            ];
        }

        return [
            'prompt' => $missingLabel,
            'is_snapshot' => false,
            'is_reconstructed' => false,
        ];
    }

    public function submission()
    {
        return $this->belongsTo(InventorySubmission::class, 'inventory_submission_id');
    }
}
