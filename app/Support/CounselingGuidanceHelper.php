<?php

namespace App\Support;

use App\Models\InventorySubmission;

class CounselingGuidanceHelper
{
    /**
     * Configured Rapid HEADSSS concern-indicator item numbers (from resources/data/inventory-items-1st-year.json;
     * pending formal written sign-off from the Guidance Office):
     * 1: home abuse/threats, 2: running away, 3: bullying, 4: suicidal ideation,
     * 5: smoking, 6: alcohol, 10: forced sex, 11: pregnancy, 12: explicit request for counseling.
     */
    public const RAPID_HEADSSS_CONCERN_ITEM_NUMBERS = [1, 2, 3, 4, 5, 6, 10, 11, 12];

    /**
     * Configured non-concern / contextual Rapid HEADSSS item numbers (pending formal Guidance Office sign-off):
     * 8: romantic relationship history (boyfriend/girlfriend).
     */
    public const RAPID_HEADSSS_NON_CONCERN_ITEM_NUMBERS = [8];

    /**
     * Categories explicitly established as informational / non-referral instruments.
     */
    public const INFORMATIONAL_CATEGORY_SLUGS = ['profile', 'learning_style'];

    /**
     * Summarize scoring results, screening responses, and quality flags into
     * actionable, non-diagnostic counseling guidance for guidance staff.
     *
     * @return array{
     *     priority: string,
     *     badge_label: string,
     *     badge_variant: string,
     *     headline: string,
     *     summary: string,
     *     actions: array<int, string>,
     *     top_learning_style: ?string
     * }
     */
    public static function summarize(InventorySubmission $submission): array
    {
        $submission->loadMissing(['scores', 'responses', 'flags', 'qualityAssessment']);

        $scores = $submission->scores ?? collect();
        $responses = $submission->responses ?? collect();
        $flags = $submission->flags ?? collect();
        $qa = $submission->qualityAssessment;

        $isForReview = ($submission->quality_classification === 'FOR REVIEW')
            || ($qa?->classification === 'FOR REVIEW')
            || $flags->isNotEmpty();

        $dassScores = $scores->filter(function ($score) {
            $slug = strtolower(trim((string) $score->category_name));

            return in_array($slug, ['dass21', 'dass_21', 'dass-21'], true) && ! empty($score->subscale_name);
        });

        $severeSubscales = [];
        $moderateSubscales = [];
        $mildSubscales = [];

        foreach ($dassScores as $score) {
            $label = strtolower(trim((string) ($score->severity_label ?? $score->interpretation_label ?? 'normal')));
            $subscale = ucwords(str_replace('_', ' ', (string) $score->subscale_name));

            if (str_contains($label, 'severe')) {
                $severeSubscales[] = $subscale . ' (' . ($score->severity_label ?? 'Severe') . ')';
            } elseif (str_contains($label, 'moderate')) {
                $moderateSubscales[] = $subscale;
            } elseif (str_contains($label, 'mild')) {
                $mildSubscales[] = $subscale;
            }
        }

        $otherSevereCount = 0;
        $otherModerateCount = 0;
        foreach ($scores as $score) {
            $slug = strtolower(trim((string) $score->category_name));
            if (in_array($slug, ['dass21', 'dass_21', 'dass-21', 'learning_style'], true)) {
                continue;
            }
            $label = strtolower(trim((string) ($score->severity_label ?? $score->interpretation_label ?? '')));
            if (str_contains($label, 'severe') || str_contains($label, 'high')) {
                $otherSevereCount++;
            } elseif (str_contains($label, 'moderate')) {
                $otherModerateCount++;
            }
        }

        $headsssConcernCount = 0;
        $headsssUnclassifiedCount = 0;
        foreach ($responses as $response) {
            if (str_replace(['-', ' '], '_', strtolower(trim((string) $response->category))) !== 'rapid_headsss') {
                continue;
            }
            if (strcasecmp(trim((string) $response->response_value), 'Oo') !== 0) {
                continue;
            }
            $itemNum = (int) $response->item_number;
            if (in_array($itemNum, self::RAPID_HEADSSS_CONCERN_ITEM_NUMBERS, true)) {
                $headsssConcernCount++;
            } elseif (! in_array($itemNum, self::RAPID_HEADSSS_NON_CONCERN_ITEM_NUMBERS, true)) {
                $headsssUnclassifiedCount++;
            }
        }

        $topLearningScore = $scores->filter(function ($score) {
            return strtolower(trim((string) $score->category_name)) === 'learning_style' && ! empty($score->subscale_name);
        })->sortByDesc('raw_score')->first();

        $topLearningStyle = $topLearningScore
            ? ucwords(str_replace('_', ' ', (string) $topLearningScore->subscale_name))
            : null;

        if (! empty($severeSubscales) || $otherSevereCount > 0 || $headsssConcernCount >= 2) {
            $priority = 'priority';
            $badgeLabel = 'Priority Counseling Follow-up';
            $badgeVariant = 'danger';
        } elseif (! empty($moderateSubscales) || ! empty($mildSubscales) || $otherModerateCount > 0 || $headsssConcernCount === 1 || $headsssUnclassifiedCount > 0 || $isForReview) {
            $priority = 'check_in';
            $badgeLabel = 'Recommended Check-in';
            $badgeVariant = 'warning';
        } else {
            $priority = 'routine';
            $badgeLabel = 'Routine Monitoring';
            $badgeVariant = 'success';
        }

        $hasSpeedFlag = $flags->contains('flag_type', 'speed') || ($qa?->speed_status === 'flagged');
        $hasStraightLineFlag = $flags->contains('flag_type', 'straight_line') || ($qa?->straight_line_status === 'flagged');
        $hasContradictionFlag = $flags->contains('flag_type', 'contradiction') || ($qa?->contradiction_status === 'flagged');

        $actions = [];
        if ($isForReview) {
            if ($hasSpeedFlag) {
                $actions[] = 'Verify responses briefly with the student—fast completion pace suggests items may have been skimmed before relying on scale scores.';
            }
            if ($hasStraightLineFlag) {
                $actions[] = 'Confirm whether repeated identical ratings across flagged sections reflect genuine answers or survey fatigue.';
            }
            if ($hasContradictionFlag) {
                $actions[] = 'Clarify inconsistent answers on paired items during a brief check-in conversation.';
            }
            if (! $hasSpeedFlag && ! $hasStraightLineFlag && ! $hasContradictionFlag) {
                $actions[] = 'Review flagged response quality indicators with the student before interpreting scale scores.';
            }
        }

        if (! empty($severeSubscales)) {
            $actions[] = 'Schedule a priority individual counseling intake session to discuss elevated DASS-21 indicators (' . implode(', ', $severeSubscales) . ').';
        } elseif (! empty($moderateSubscales)) {
            $actions[] = 'Invite the student for a supportive wellness check-in focused on coping strategies for ' . implode(', ', $moderateSubscales) . '.';
        } elseif (! empty($mildSubscales)) {
            $actions[] = 'Monitor during routine guidance advising and share preventive stress-management or wellness resources (' . implode(', ', $mildSubscales) . ').';
        }

        if ($headsssConcernCount > 0) {
            $actions[] = "Follow up confidentially on the {$headsssConcernCount} concern-indicator 'Oo' response(s) in the Rapid HEADSSS screening during counseling intake.";
        }

        if ($headsssUnclassifiedCount > 0) {
            $actions[] = "Review {$headsssUnclassifiedCount} unclassified affirmative ('Oo') Rapid HEADSSS response(s) manually during counselor review.";
        }

        if ($priority === 'routine') {
            $actions[] = 'No immediate clinical or counseling intervention is indicated; retain this record for routine annual guidance monitoring.';
            $actions[] = 'Offer standard developmental guidance services (career advising, study workshops, and walk-in support) as needed.';
        }

        if ($topLearningStyle && $topLearningScore) {
            $actions[] = "Academic advising note: Student's strongest learning preference is {$topLearningStyle} (score: {$topLearningScore->raw_score}).";
        }

        if (! empty($severeSubscales) || $otherSevereCount > 0 || $headsssConcernCount >= 2) {
            $headline = 'Elevated distress or psychosocial indicators require timely counselor outreach.';
            $summaryParts = [];
            if (! empty($severeSubscales)) {
                $summaryParts[] = 'DASS-21 elevated in ' . implode(', ', $severeSubscales);
            }
            if ($headsssConcernCount >= 2) {
                $summaryParts[] = "{$headsssConcernCount} concern-indicator ('Oo') Rapid HEADSSS screening items";
            }
            if ($isForReview) {
                $summaryParts[] = 'quality flags should also be verified directly with the student';
            }
            $summary = 'Key signals noted: ' . implode('; ', $summaryParts ?: ['elevated scale results']) . '.';
        } elseif (! empty($moderateSubscales) || ! empty($mildSubscales) || $otherModerateCount > 0 || $headsssConcernCount === 1 || $headsssUnclassifiedCount > 0) {
            $headline = 'Mild-to-moderate wellness indicators or items pending counselor review warrant a supportive check-in.';
            $summaryParts = [];
            if (! empty($moderateSubscales)) {
                $summaryParts[] = 'moderate DASS-21 (' . implode(', ', $moderateSubscales) . ')';
            }
            if (! empty($mildSubscales)) {
                $summaryParts[] = 'mild DASS-21 (' . implode(', ', $mildSubscales) . ')';
            }
            if ($headsssConcernCount === 1) {
                $summaryParts[] = "1 concern-indicator 'Oo' response on Rapid HEADSSS";
            }
            if ($headsssUnclassifiedCount > 0) {
                $summaryParts[] = "{$headsssUnclassifiedCount} unclassified affirmative Rapid HEADSSS item(s) pending manual review";
            }
            if ($isForReview) {
                $summaryParts[] = 'automated quality flags present';
            }
            $summary = 'Findings suggest a proactive wellness check-in (' . implode('; ', $summaryParts) . ').';
        } elseif ($isForReview) {
            $headline = 'Scale scores are within normal range, but response quality needs brief verification.';
            $summary = 'Because automated quality checks flagged the completion pattern, confirm these answers during a brief student check-in before closing review.';
        } else {
            $headline = 'Responses and scale scores fall within routine non-urgent guidance thresholds.';
            $summary = 'No urgent counseling risks or response-quality issues were detected across the submitted instruments.';
        }

        return [
            'priority' => $priority,
            'badge_label' => $badgeLabel,
            'badge_variant' => $badgeVariant,
            'headline' => $headline,
            'summary' => $summary,
            'actions' => $actions,
            'top_learning_style' => $topLearningStyle,
            'assessment_outcome' => self::resolveAssessmentOutcome($submission),
        ];
    }

    /**
     * Resolve the overall, non-diagnostic Assessment Outcome and separate Response-Quality Verification status
     * strictly from existing instrument scores, interpretations, screening responses, and quality flags.
     *
     * @return array{
     *     state: string,
     *     label: string,
     *     tone: string,
     *     icon: string,
     *     explanation: string,
     *     advisory_note: string,
     *     detected_concerns: array<int, string>,
     *     has_detected_concerns: bool,
     *     verification: array{
     *         state: string,
     *         label: string,
     *         tone: string,
     *         summary: string,
     *         pending_count: int,
     *         is_pending: bool
     *     }
     * }
     */
    public static function resolveAssessmentOutcome(InventorySubmission $submission): array
    {
        $submission->loadMissing(['scores', 'responses', 'flags.reviewer', 'qualityAssessment']);

        $scores = $submission->scores ?? collect();
        $responses = $submission->responses ?? collect();
        $flags = $submission->flags ?? collect();
        $qa = $submission->qualityAssessment;

        $isSubmitted = $submission->submitted_at !== null;
        $hasResponses = $responses->isNotEmpty();

        // Separate response-quality verification status (never equated with psychological concerns)
        $isForReview = ($submission->quality_classification === 'FOR REVIEW')
            || ($qa?->classification === 'FOR REVIEW')
            || $flags->isNotEmpty();
        $flagsCount = $flags->count();
        $unreviewedFlagsCount = $flags->where('is_reviewed', false)->count();
        $allFlagsReviewed = $flagsCount > 0 && $unreviewedFlagsCount === 0;
        $latestReviewedFlag = $flags->where('is_reviewed', true)->sortByDesc('reviewed_at')->first();
        $verificationPending = $isSubmitted && ($unreviewedFlagsCount > 0 || ($isForReview && $flagsCount === 0));

        if (! $isSubmitted) {
            $verification = [
                'state' => 'not_applicable',
                'label' => 'Not Yet Evaluated',
                'tone' => 'neutral',
                'summary' => 'Response-quality verification runs after the student completes and submits the inventory.',
                'pending_count' => 0,
                'is_pending' => false,
            ];
        } elseif ($verificationPending) {
            $verification = [
                'state' => 'pending',
                'label' => $unreviewedFlagsCount > 0
                    ? "Verification Pending ({$unreviewedFlagsCount} unreviewed)"
                    : 'Verification Pending',
                'tone' => 'warning',
                'summary' => 'Automated pacing, variation, or consistency indicators require counselor verification. Quality flags are not psychological diagnoses.',
                'pending_count' => $unreviewedFlagsCount,
                'is_pending' => true,
            ];
        } elseif ($allFlagsReviewed) {
            $reviewerName = $latestReviewedFlag?->reviewer?->first_name ?? 'Staff';
            $reviewedDate = $latestReviewedFlag?->reviewed_at?->format('M d, Y');
            $verification = [
                'state' => 'verified',
                'label' => 'Quality Verification Completed',
                'tone' => 'success',
                'summary' => $reviewedDate
                    ? "Flagged response-quality indicators were reviewed and verified by {$reviewerName} on {$reviewedDate}."
                    : "Flagged response-quality indicators were reviewed and verified by {$reviewerName}.",
                'pending_count' => 0,
                'is_pending' => false,
            ];
        } else {
            $verification = [
                'state' => 'clear',
                'label' => 'No Quality Flags Detected',
                'tone' => 'success',
                'summary' => 'Automated response-quality checks (pacing, variation, and consistency) passed with no flags.',
                'pending_count' => 0,
                'is_pending' => false,
            ];
        }

        // Collect existing instrument-specific concern signals (reusing existing interpretation rules only)
        $detectedConcerns = [];
        $reviewItems = [];
        $evaluatedCategorySlugs = [];
        $allSubmittedCategories = [];

        foreach ($responses as $r) {
            $rawCat = trim((string) $r->category);
            if ($rawCat === '') {
                continue;
            }
            $slug = str_replace(['-', ' '], '_', strtolower($rawCat));
            if (! isset($allSubmittedCategories[$slug])) {
                $allSubmittedCategories[$slug] = $rawCat;
            }
        }

        foreach ($scores as $score) {
            $rawCat = trim((string) $score->category_name);
            if ($rawCat === '') {
                continue;
            }
            $slug = str_replace(['-', ' '], '_', strtolower($rawCat));
            if (! isset($allSubmittedCategories[$slug])) {
                $allSubmittedCategories[$slug] = $rawCat;
            }

            if (in_array($slug, self::INFORMATIONAL_CATEGORY_SLUGS, true)) {
                continue;
            }

            $rawLabel = trim((string) ($score->severity_label ?? $score->interpretation_label ?? ''));
            if ($rawLabel === '') {
                continue;
            }

            // For DASS-21, evaluate subscales (matching existing CounselingGuidanceHelper logic)
            if (in_array($slug, ['dass21', 'dass_21'], true) && empty($score->subscale_name)) {
                continue;
            }

            $evaluatedCategorySlugs[$slug] = true;
            $lowerLabel = strtolower($rawLabel);

            if (in_array($slug, ['dass21', 'dass_21'], true)) {
                $subscale = ucwords(str_replace('_', ' ', (string) $score->subscale_name));
                if (str_contains($lowerLabel, 'severe') || str_contains($lowerLabel, 'moderate') || str_contains($lowerLabel, 'mild')) {
                    $detectedConcerns[] = "DASS-21 {$subscale} ({$rawLabel})";
                }
            } else {
                if (str_contains($lowerLabel, 'severe') || str_contains($lowerLabel, 'high') || str_contains($lowerLabel, 'moderate')) {
                    $instrumentName = InstrumentLabel::for($score->category_name);
                    $subPart = ! empty($score->subscale_name)
                        ? ' — ' . ucwords(str_replace('_', ' ', (string) $score->subscale_name))
                        : '';
                    $detectedConcerns[] = "{$instrumentName}{$subPart} ({$rawLabel})";
                }
            }
        }

        // Rapid HEADSSS: use explicit concern-indicator mapping; never auto-flag non-concern Item 8 or unclassified items (e.g. 7, 9) as red
        $headsssResponses = $responses->filter(fn ($r) => str_replace(['-', ' '], '_', strtolower(trim((string) $r->category))) === 'rapid_headsss');
        $headsssConcernCount = 0;
        $unclassifiedHeadsssItemNums = [];

        if ($headsssResponses->isNotEmpty()) {
            $evaluatedCategorySlugs['rapid_headsss'] = true;

            foreach ($headsssResponses as $hResp) {
                if (strcasecmp(trim((string) $hResp->response_value), 'Oo') !== 0) {
                    continue;
                }

                $itemNum = (int) $hResp->item_number;
                if (in_array($itemNum, self::RAPID_HEADSSS_CONCERN_ITEM_NUMBERS, true)) {
                    $headsssConcernCount++;
                } elseif (! in_array($itemNum, self::RAPID_HEADSSS_NON_CONCERN_ITEM_NUMBERS, true)) {
                    $unclassifiedHeadsssItemNums[] = $itemNum;
                }
            }
        }

        if ($headsssConcernCount > 0) {
            $detectedConcerns[] = "Rapid HEADSSS ({$headsssConcernCount} concern-indicator 'Oo' " . ($headsssConcernCount === 1 ? 'response' : 'responses') . ')';
        }

        $unclassifiedHeadsssItemNums = array_values(array_unique($unclassifiedHeadsssItemNums));
        sort($unclassifiedHeadsssItemNums);
        if (! empty($unclassifiedHeadsssItemNums)) {
            $itemList = implode(', ', array_map(static fn (int $n): string => "Item #{$n}", $unclassifiedHeadsssItemNums));
            $reviewItems[] = "Rapid HEADSSS ({$itemList} — affirmative response pending classification)";
        }

        // Identify any submitted applicable instruments lacking an approved interpretation/evaluation rule
        foreach ($allSubmittedCategories as $slug => $rawCatName) {
            if (in_array($slug, self::INFORMATIONAL_CATEGORY_SLUGS, true)) {
                continue;
            }
            if (! isset($evaluatedCategorySlugs[$slug])) {
                $reviewItems[] = InstrumentLabel::for($rawCatName);
            }
        }

        $hasEvaluatedInterpretations = ! empty($evaluatedCategorySlugs);
        $hasDetectedConcerns = ! empty($detectedConcerns);
        $hasReviewItems = ! empty($reviewItems);
        $advisoryNote = 'Advisory summary based on recorded instrument interpretations — final counseling decisions always rest with counselor professional judgment (not a clinical diagnosis).';

        // Incomplete check: unsubmitted draft, empty responses/scores, or only informational categories with no applicable instruments
        if (! $isSubmitted || (! $hasResponses && $scores->isEmpty()) || (! $hasDetectedConcerns && ! $hasReviewItems && ! $hasEvaluatedInterpretations && ! $verificationPending)) {
            $explanation = ! $isSubmitted
                ? 'This student has not yet finalized and submitted the inventory. An overall assessment outcome cannot be determined until submission is complete.'
                : 'No applicable assessment instruments have been evaluated for this submission yet, so a definitive referral outcome cannot be determined automatically.';

            return [
                'state' => 'incomplete',
                'label' => 'Assessment Incomplete',
                'tone' => 'neutral',
                'icon' => 'information-circle',
                'explanation' => $explanation,
                'advisory_note' => $advisoryNote,
                'detected_concerns' => [],
                'review_items' => [],
                'has_detected_concerns' => false,
                'verification' => $verification,
            ];
        }

        // 1. Confirmed existing counseling concern -> Counseling Follow-up Recommended
        if ($hasDetectedConcerns) {
            $concernList = implode(', ', array_slice($detectedConcerns, 0, 4));
            if (count($detectedConcerns) > 4) {
                $concernList .= ' +' . (count($detectedConcerns) - 4) . ' more';
            }

            $explanation = "Elevated indicators were detected in: {$concernList}.";
            if ($hasReviewItems) {
                $explanation .= ' Additional uninterpreted or unclassified instrument responses also require manual counselor review.';
            }
            if ($verificationPending) {
                $explanation .= ' Note: Automated response-quality verification is also pending and should be confirmed during counselor follow-up.';
            }

            return [
                'state' => 'follow_up_recommended',
                'label' => 'Counseling Follow-up Recommended',
                'tone' => 'danger',
                'icon' => 'exclamation-triangle',
                'explanation' => $explanation,
                'advisory_note' => $advisoryNote,
                'detected_concerns' => $detectedConcerns,
                'review_items' => $reviewItems,
                'has_detected_concerns' => true,
                'verification' => $verification,
            ];
        }

        // 2. Uninterpreted applicable instruments or unclassified affirmative HEADSSS responses -> Assessment Review Required
        if ($hasReviewItems) {
            $reviewList = implode(', ', array_slice($reviewItems, 0, 4));
            if (count($reviewItems) > 4) {
                $reviewList .= ' +' . (count($reviewItems) - 4) . ' more';
            }

            $explanation = "Manual counselor review is required for: {$reviewList}. These responses have not yet received an approved automated interpretation; this status does not indicate that a counseling concern has been detected.";
            if ($verificationPending) {
                $explanation .= ' Automated response-quality verification is also pending.';
            }

            return [
                'state' => 'review_required',
                'label' => 'Assessment Review Required',
                'tone' => 'warning',
                'icon' => 'exclamation-triangle',
                'explanation' => $explanation,
                'advisory_note' => $advisoryNote,
                'detected_concerns' => [],
                'review_items' => $reviewItems,
                'has_detected_concerns' => false,
                'verification' => $verification,
            ];
        }

        // 3. No detected concerns, all applicable instruments evaluated, but response verification pending -> Response Verification Pending
        if ($verificationPending) {
            return [
                'state' => 'verification_pending',
                'label' => 'Response Verification Pending',
                'tone' => 'warning',
                'icon' => 'exclamation-triangle',
                'explanation' => 'No elevated psychological or screening concerns were detected in the recorded scores, but automated response-quality indicators are awaiting counselor verification. The overall review is not yet finalized.',
                'advisory_note' => $advisoryNote,
                'detected_concerns' => [],
                'review_items' => [],
                'has_detected_concerns' => false,
                'verification' => $verification,
            ];
        }

        // 4. All applicable instruments evaluated, no detected concerns, verification complete -> No Counseling Referral Indicated
        $explanation = $allFlagsReviewed
            ? 'All evaluated instrument interpretations fall within normal/routine thresholds and response-quality verification has been completed by staff.'
            : 'All evaluated instrument interpretations fall within normal/routine thresholds with no response-quality flags detected.';

        return [
            'state' => 'no_referral',
            'label' => 'No Counseling Referral Indicated',
            'tone' => 'success',
            'icon' => 'check-circle',
            'explanation' => $explanation,
            'advisory_note' => $advisoryNote,
            'detected_concerns' => [],
            'review_items' => [],
            'has_detected_concerns' => false,
            'verification' => $verification,
        ];
    }
}
