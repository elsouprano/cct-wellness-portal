<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\AssessmentSchedule;
use App\Models\QuestionCategory;
use App\Models\QuestionItem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use App\Models\InventorySubmission;
use App\Models\InventoryResponse;
use App\Models\InventoryItemTiming;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Services\InventoryScoringService;
use App\Services\DashboardStatsService;
use App\Services\QuestionConditionEvaluator;

class InventoryController extends Controller
{
    protected $scoringService;
    protected $flaggingService;
    protected QuestionConditionEvaluator $conditionEvaluator;

    public function __construct(
        InventoryScoringService $scoringService,
        \App\Services\InventoryFlaggingService $flaggingService,
        ?QuestionConditionEvaluator $conditionEvaluator = null
    ) {
        $this->scoringService = $scoringService;
        $this->flaggingService = $flaggingService;
        $this->conditionEvaluator = $conditionEvaluator ?? app(QuestionConditionEvaluator::class);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->role === 'student', 403, 'Only students can access the inventory assessment.');

        $currentYear = AcademicYear::where('is_current', true)->first();
        if (!$currentYear) {
            return view('inventory.closed', ['message' => 'No current academic year configured.']);
        }
        
        $yearLevel = $user->getAssignedInventoryYearLevel();

        if (empty($yearLevel)) {
            if ($user->needsAcademicYearConfirmation($currentYear)) {
                return redirect()->route('student.section-confirmation.show');
            }

            return view('inventory.closed', [
                'message' => 'Your student record does not have an assigned year level. Please contact the Guidance Office to update your record.'
            ]);
        }

        // Check if there is an open schedule for this year level and program
        $schedule = AssessmentSchedule::getActiveForUser($user, $currentYear->id);

        if (!$schedule) {
            // Find the closest upcoming schedule to tell them when it opens
            $upcomingSchedule = AssessmentSchedule::getUpcomingForUser($user, $currentYear->id);

            return view('inventory.closed', [
                'noScheduleSet' => !$upcomingSchedule,
                'message' => $upcomingSchedule
                    ? 'The assessment is not currently open.'
                    : 'The Guidance and Counseling Office has not yet set an assessment schedule for your program and year level. Please check back once your schedule is announced.',
                'schedule' => $upcomingSchedule,
            ]);
        }

        try {
            $submission = InventorySubmission::firstOrCreate(
                [
                    'user_id' => $user->id,
                    'academic_year' => $currentYear->label,
                ],
                [
                    'year_level' => $yearLevel,
                    'started_at' => now(),
                ]
            );

            if (! $submission->submitted_at) {
                if (empty($submission->year_level)) {
                    $submission->update(['year_level' => $yearLevel]);
                } elseif ($submission->year_level !== $yearLevel) {
                    $hasDraftData = $submission->responses()->exists()
                        || $submission->timings()->exists()
                        || $submission->consent_given_at !== null;

                    if (! $hasDraftData) {
                        $submission->update(['year_level' => $yearLevel]);
                    } else {
                        return view('inventory.closed', [
                            'message' => "You have an existing unfinished {$submission->year_level} Year inventory draft for {$currentYear->label}, which does not match your currently assigned {$yearLevel} Year inventory form. Your existing draft has been preserved; please contact the Guidance Office for assistance.",
                        ]);
                    }
                }
            }
        } catch (UniqueConstraintViolationException $e) {
            $submission = InventorySubmission::where('user_id', $user->id)
                ->where('academic_year', $currentYear->label)
                ->firstOrFail();
        }

        if ($submission->submitted_at) {
            return view('inventory.submitted', compact('submission'));
        }

        $submission->load(['responses', 'timings']);
        
        $existingResponses = [];
        foreach ($submission->responses as $r) {
            $existingResponses[$r->category][$r->item_number] = $r->response_value;
        }

        $existingTimings = [];
        foreach ($submission->timings as $t) {
            $existingTimings[$t->category][$t->item_number] = $t->time_spent_ms;
        }

        // Pull categories and items from DB
        $inventoryConfig = QuestionCategory::where('academic_year_id', $currentYear->id)
            ->forYearLevel($yearLevel, $currentYear->id)
            ->with(['parts', 'questionItems.part', 'questionItems.subcategory', 'questionItems.conditions.parentItem'])
            ->orderBy('display_order')
            ->get();

        if ($inventoryConfig->isEmpty()) {
            return view('inventory.closed', ['message' => 'No questions configured for your year level.']);
        }

        $startStep = 0;
        if ($submission->consent_given_at) {
            $startStep = 1;
            $stepIndex = 1;
            foreach ($inventoryConfig as $data) {
                $catResponses = $existingResponses[$data->name] ?? [];
                $eval = $this->conditionEvaluator->evaluateCategory($data, $catResponses);
                $visibleSet = array_flip($eval['visible_items']);

                $allVisibleRequiredAnswered = true;
                foreach ($data->questionItems as $qItem) {
                    $num = (int) $qItem->item_number;
                    $isRequired = $qItem->is_required ?? true;
                    if (! isset($visibleSet[$num]) || ! $isRequired) {
                        continue;
                    }
                    $val = $catResponses[$num] ?? null;
                    if ($qItem->isLikertMatrix()) {
                        $decoded = is_string($val) ? json_decode($val, true) : (is_array($val) ? $val : null);
                        $rows = $qItem->matrixRows();
                        if (! is_array($decoded) || empty($rows)) {
                            $allVisibleRequiredAnswered = false;
                            break;
                        }
                        foreach ($rows as $row) {
                            $rowVal = $decoded[$row['key']] ?? null;
                            if ($rowVal === null || trim((string) $rowVal) === '') {
                                $allVisibleRequiredAnswered = false;
                                break 2;
                            }
                        }
                    } elseif ($val === null || trim((string) $val) === '') {
                        $allVisibleRequiredAnswered = false;
                        break;
                    }
                }

                // Filter out any orphaned hidden draft responses before hydrating view
                if (! empty($eval['hidden_items']) && isset($existingResponses[$data->name])) {
                    foreach ($eval['hidden_items'] as $hiddenNum) {
                        unset($existingResponses[$data->name][$hiddenNum]);
                    }
                }

                if ($allVisibleRequiredAnswered) {
                    $startStep = $stepIndex + 1;
                } else {
                    break;
                }
                $stepIndex++;
            }
            if ($startStep > count($inventoryConfig)) {
                $startStep = count($inventoryConfig);
            }
        } else {
            // Still sanitize any orphaned hidden responses before hydrating view
            foreach ($inventoryConfig as $data) {
                $catResponses = $existingResponses[$data->name] ?? [];
                $eval = $this->conditionEvaluator->evaluateCategory($data, $catResponses);
                if (! empty($eval['hidden_items']) && isset($existingResponses[$data->name])) {
                    foreach ($eval['hidden_items'] as $hiddenNum) {
                        unset($existingResponses[$data->name][$hiddenNum]);
                    }
                }
            }
        }

        return view('inventory.form', compact(
            'inventoryConfig',
            'submission',
            'existingResponses',
            'existingTimings',
            'startStep'
        ));
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user->role === 'student', 403, 'Only students can submit the inventory assessment.');

        $currentYear = AcademicYear::where('is_current', true)->first();
        if (!$currentYear) {
            return redirect()->route('inventory.index')->with('error', 'No current academic year configured.');
        }

        $yearLevel = $user->getAssignedInventoryYearLevel();

        if (empty($yearLevel)) {
            return redirect()->route('inventory.index');
        }

        $submission = InventorySubmission::where('user_id', $user->id)
            ->where('academic_year', $currentYear->label)
            ->firstOrFail();

        if ($submission->submitted_at) {
            return redirect()->route('inventory.index')->with('status', 'Already submitted.');
        }

        if (! empty($submission->year_level) && $submission->year_level !== $yearLevel) {
            return redirect()->route('inventory.index')->with('error', "Your existing unfinished {$submission->year_level} Year draft cannot be submitted under the {$yearLevel} Year inventory form. Please contact the Guidance Office.");
        }

        // Enforce active assessment schedule window
        $schedule = AssessmentSchedule::getActiveForUser($user, $currentYear->id);
        if (!$schedule) {
            return redirect()->route('inventory.index')->with('error', 'The assessment window is currently closed.');
        }

        $academicYearModel = $currentYear;
        $categories = QuestionCategory::where('academic_year_id', $academicYearModel->id)
            ->forYearLevel($yearLevel, $academicYearModel->id)
            ->with('questionItems.conditions')
            ->get();

        if ($categories->isEmpty()) {
            return redirect()->route('inventory.index')->with('error', 'No questions configured for your year level.');
        }

        $categoriesByName = $categories->keyBy('name');
        $alreadySubmitted = false;

        DB::transaction(function () use ($request, $submission, $categories, $categoriesByName, &$alreadySubmitted) {
            // 1. Lock submission row to prevent concurrent double-submit race condition
            $lockedSubmission = InventorySubmission::where('id', $submission->id)
                ->lockForUpdate()
                ->firstOrFail();

            // 2. Reject already-completed submissions (historical records remain immutable)
            if ($lockedSubmission->submitted_at) {
                $alreadySubmitted = true;
                return;
            }

            // 3. Load saved active-draft responses
            $savedByCategory = InventoryResponse::where('inventory_submission_id', $lockedSubmission->id)
                ->get(['category', 'item_number', 'response_value'])
                ->groupBy('category')
                ->map(fn ($rows) => $rows->pluck('response_value', 'item_number')->all())
                ->all();

            // 4-6. Merge effective response state, evaluate conditions, and validate visible items only
            $result = $this->evaluateAndValidateCategories($request, $categories, $savedByCategory, true);
            $validated = $result['validated'];

            $now = now();
            // 7. Save visible responses and timing records (only after validation succeeds)
            $responsesData = $this->buildResponseUpsertRows(
                $lockedSubmission->id,
                $validated['responses'] ?? [],
                $categoriesByName,
                $now
            );
            if (! empty($responsesData)) {
                InventoryResponse::upsert(
                    $responsesData,
                    ['inventory_submission_id', 'category', 'item_number'],
                    ['response_value', 'question_prompt', 'prompt_is_reconstructed', 'updated_at']
                );
            }

            $timingsData = [];
            foreach (($validated['timings'] ?? []) as $category => $items) {
                foreach ($items as $itemNumber => $timeMs) {
                    $timingsData[] = [
                        'inventory_submission_id' => $lockedSubmission->id,
                        'category' => $category,
                        'item_number' => $itemNumber,
                        'time_spent_ms' => $timeMs,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
            if (!empty($timingsData)) {
                InventoryItemTiming::upsert(
                    $timingsData,
                    ['inventory_submission_id', 'category', 'item_number'],
                    ['time_spent_ms', 'updated_at']
                );
            }

            // 8. Delete stale draft responses and timings for hidden (or cleared) items
            $this->deleteStaleDraftItems(
                $lockedSubmission->id,
                $result['cleanup_by_category']
            );

            $lockedSubmission->update([
                'submitted_at' => now(),
                'consent_given_at' => now(),
                'consent_version' => '1.0',
                'signature_type' => $validated['signature_type'],
                'signature_data' => $validated['signature_data'],
                'signature_font' => $validated['signature_font'] ?? null,
            ]);

            // Ensure scoring and flagging read the freshly committed visible responses & timings
            $lockedSubmission->unsetRelation('responses');
            $lockedSubmission->unsetRelation('timings');

            // Clear any preexisting scores or flags before inserting to prevent duplication
            $lockedSubmission->scores()->delete();
            $lockedSubmission->flags()->delete();

            $this->scoringService->computeScores($lockedSubmission);
            $this->flaggingService->analyze($lockedSubmission);
        });

        if ($alreadySubmitted) {
            return redirect()->route('inventory.index')->with('status', 'Already submitted.');
        }

        DashboardStatsService::clearCache($submission->academic_year);
        \App\Http\Controllers\Staff\AnalyticsController::clearCache();

        return view('inventory.success');
    }

    public function validateSection(Request $request)
    {
        $user = $request->user();
        abort_unless($user->role === 'student', 403, 'Only students can save inventory responses.');

        $currentYear = AcademicYear::where('is_current', true)->first();
        if (!$currentYear) {
            return response()->json(['message' => 'No academic year configured'], 400);
        }

        $assignedYearLevel = $user->getAssignedInventoryYearLevel();

        if (empty($assignedYearLevel)) {
            return response()->json(['message' => 'No year level assigned to your record.'], 400);
        }

        // Enforce active assessment schedule window
        $schedule = AssessmentSchedule::getActiveForUser($user, $currentYear->id);
        if (!$schedule) {
            return response()->json(['message' => 'The assessment window is currently closed.'], 403);
        }

        $submission = InventorySubmission::where('user_id', $user->id)
            ->where('academic_year', $currentYear->label)
            ->first();
            
        if (!$submission || $submission->submitted_at) {
            return response()->json(['message' => 'Invalid or completed submission'], 400);
        }

        if (empty($submission->year_level)) {
            $submission->update(['year_level' => $assignedYearLevel]);
        } elseif ($submission->year_level !== $assignedYearLevel) {
            return response()->json([
                'message' => "Existing unfinished {$submission->year_level} Year draft does not match your assigned {$assignedYearLevel} Year inventory form.",
            ], 409);
        }

        $category = $request->input('category');

        if ($category === 'consent') {
            $validated = $request->validate([
                'consent_checkbox' => 'required|accepted',
                'signature_type' => 'required|in:drawn,typed',
                'signature_data' => $this->signatureDataRules($request->input('signature_type')),
                'signature_font' => 'nullable|string|max:100',
            ], [
                'consent_checkbox.required' => 'You must check the agreement box.',
                'signature_data.required' => 'You must provide a signature.',
                'signature_data.regex' => 'Invalid drawn signature format.',
            ]);
            
            $consentCompleted = false;
            DB::transaction(function () use ($submission, $validated, &$consentCompleted) {
                $lockedSubmission = InventorySubmission::where('id', $submission->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedSubmission->submitted_at) {
                    $consentCompleted = true;
                    return;
                }

                $lockedSubmission->update([
                    'consent_given_at' => now(),
                    'consent_version' => '1.0',
                    'signature_type' => $validated['signature_type'],
                    'signature_data' => $validated['signature_data'],
                    'signature_font' => $validated['signature_font'] ?? null,
                ]);
            });

            if ($consentCompleted) {
                return response()->json(['message' => 'Invalid or completed submission'], 400);
            }

            return response()->json(['success' => true]);
        }
        
        $yearLevel = $user->getAssignedInventoryYearLevel();
        $catModel = QuestionCategory::where('academic_year_id', $currentYear->id)
            ->forYearLevel($yearLevel, $currentYear->id)
            ->where('name', $category)
            ->with('questionItems.conditions')
            ->first();
        
        if (!$catModel) {
            return response()->json(['message' => 'Invalid category'], 400);
        }

        $invalidOrCompleted = false;

        DB::transaction(function () use ($request, $submission, $category, $catModel, &$invalidOrCompleted) {
            $lockedSubmission = InventorySubmission::where('id', $submission->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSubmission->submitted_at) {
                $invalidOrCompleted = true;
                return;
            }

            $savedCat = InventoryResponse::where('inventory_submission_id', $lockedSubmission->id)
                ->where('category', $category)
                ->pluck('response_value', 'item_number')
                ->all();

            $result = $this->evaluateAndValidateCategories(
                $request,
                collect([$catModel]),
                [$category => $savedCat],
                false
            );
            $validated = $result['validated'];

            $now = now();
            if (! empty($validated['responses'][$category])) {
                $responsesData = $this->buildResponseUpsertRows(
                    $lockedSubmission->id,
                    [$category => $validated['responses'][$category]],
                    collect([$category => $catModel]),
                    $now
                );
                if (! empty($responsesData)) {
                    InventoryResponse::upsert(
                        $responsesData,
                        ['inventory_submission_id', 'category', 'item_number'],
                        ['response_value', 'question_prompt', 'prompt_is_reconstructed', 'updated_at']
                    );
                }
            }

            if (! empty($validated['timings'][$category])) {
                $timingsData = [];
                foreach ($validated['timings'][$category] as $itemNumber => $timeMs) {
                    if ($timeMs !== null) {
                        $timingsData[] = [
                            'inventory_submission_id' => $lockedSubmission->id,
                            'category' => $category,
                            'item_number' => $itemNumber,
                            'time_spent_ms' => $timeMs,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }
                if (!empty($timingsData)) {
                    InventoryItemTiming::upsert(
                        $timingsData,
                        ['inventory_submission_id', 'category', 'item_number'],
                        ['time_spent_ms', 'updated_at']
                    );
                }
            }

            $this->deleteStaleDraftItems(
                $lockedSubmission->id,
                $result['cleanup_by_category']
            );
        });

        if ($invalidOrCompleted) {
            return response()->json(['message' => 'Invalid or completed submission'], 400);
        }
        
        return response()->json(['success' => true]);
    }

    public function history(Request $request)
    {
        $user = $request->user();
        abort_unless($user->role === 'student', 403);
        
        $submissions = InventorySubmission::where('user_id', $user->id)
            ->whereNotNull('submitted_at')
            ->latest('submitted_at')
            ->get();
            
        return view('inventory.history.index', compact('submissions'));
    }

    public function showHistory(Request $request, $id)
    {
        $user = $request->user();
        abort_unless($user->role === 'student', 403);
        
        $submission = InventorySubmission::where('id', $id)
            ->where('user_id', $user->id)
            ->whereNotNull('submitted_at')
            ->with(['responses'])
            ->firstOrFail();
            
        $academicYearModel = AcademicYear::where('label', $submission->academic_year)->first();
        $responseCategories = $submission->responses->pluck('category')->unique()->filter()->values();
        $submissionYearLevel = $submission->year_level;

        $inventoryConfig = collect();
        if ($academicYearModel && $responseCategories->isNotEmpty()) {
            if (! empty($submissionYearLevel)) {
                $inventoryConfig = QuestionCategory::where('academic_year_id', $academicYearModel->id)
                    ->forYearLevel($submissionYearLevel, $academicYearModel->id)
                    ->whereIn('name', $responseCategories)
                    ->with(['questionItems.subcategory'])
                    ->orderBy('display_order')
                    ->get();
            }

            $matchedNames = $inventoryConfig->pluck('name')->all();
            $missingNames = $responseCategories->reject(fn ($name) => in_array($name, $matchedNames, true))->values();

            if ($missingNames->isNotEmpty()) {
                $fallbackCategories = QuestionCategory::where('academic_year_id', $academicYearModel->id)
                    ->whereIn('name', $missingNames)
                    ->with(['questionItems.subcategory'])
                    ->orderBy('display_order')
                    ->get()
                    ->unique('name');

                $inventoryConfig = $inventoryConfig->concat($fallbackCategories)->sortBy('display_order')->values();
            }
        }

        if ($inventoryConfig->isEmpty() && $academicYearModel && ! empty($submissionYearLevel)) {
            $inventoryConfig = QuestionCategory::where('academic_year_id', $academicYearModel->id)
                ->forYearLevel($submissionYearLevel, $academicYearModel->id)
                ->with(['questionItems.subcategory'])
                ->orderBy('display_order')
                ->get();
        }

        return view('inventory.history.show', compact('submission', 'inventoryConfig'));
    }

    private function signatureDataRules(?string $signatureType): array
    {
        if ($signatureType === 'drawn') {
            return ['required', 'string', 'max:150000', 'regex:/^data:image\/png;base64,[A-Za-z0-9+\/=]+$/'];
        }

        return ['required', 'string', 'max:255'];
    }

    private function itemResponseRules(QuestionCategory $category, QuestionItem $item): array
    {
        $isRequired = $item->is_required ?? true;
        $requiredRule = $isRequired ? 'required' : 'nullable';

        $scalarCheck = function (string $attribute, mixed $value, \Closure $fail) {
            if (!is_scalar($value)) {
                $fail('Invalid response value.');
            }
        };

        if ($item->isTextResponse()) {
            return [$requiredRule, $scalarCheck, 'string', 'max:500'];
        }

        if ($item->isLikertScale()) {
            $scale = $item->effectiveScaleConfig($category);
            $min = $scale['scale_min'] ?? 1;
            $max = $scale['scale_max'] ?? 5;
            return [$requiredRule, $scalarCheck, 'integer', "min:{$min}", "max:{$max}"];
        }

        if ($item->isLikertMatrix()) {
            $scale = $item->effectiveScaleConfig($category);
            $rows = $item->matrixRows();
            $expectedKeys = array_map(static fn (array $r): string => $r['key'], $rows);

            return [
                $requiredRule,
                function (string $attribute, mixed $value, \Closure $fail) use ($expectedKeys, $scale, $isRequired): void {
                    if ($value === null || $value === '' || $value === []) {
                        if ($isRequired) {
                            $fail('Please answer all statements in this matrix.');
                        }

                        return;
                    }

                    $decoded = null;
                    if (is_array($value)) {
                        $decoded = $value;
                    } elseif (is_string($value)) {
                        $trimmed = trim($value);
                        if ($trimmed === '') {
                            if ($isRequired) {
                                $fail('Please answer all statements in this matrix.');
                            }
                            return;
                        }
                        $parsed = json_decode($trimmed, true);
                        if (is_array($parsed)) {
                            $decoded = $parsed;
                        }
                    }

                    if (! is_array($decoded)) {
                        $fail('Invalid matrix response format.');

                        return;
                    }

                    foreach (array_keys($decoded) as $submittedKey) {
                        if (! in_array((string) $submittedKey, $expectedKeys, true)) {
                            $fail('Invalid statement key in matrix response.');

                            return;
                        }
                    }

                    $min = $scale['scale_min'] ?? 1;
                    $max = $scale['scale_max'] ?? 5;

                    foreach ($expectedKeys as $rowKey) {
                        $hasKey = array_key_exists($rowKey, $decoded);
                        $rowVal = $hasKey ? $decoded[$rowKey] : null;
                        $isEmpty = $rowVal === null || (is_string($rowVal) && trim($rowVal) === '');

                        if ($isEmpty) {
                            if ($isRequired) {
                                $fail('Please answer all statements in this matrix.');

                                return;
                            }
                            continue;
                        }

                        if (! is_scalar($rowVal) || filter_var((string) $rowVal, FILTER_VALIDATE_INT) === false) {
                            $fail('Matrix responses must be valid integer scale values.');

                            return;
                        }

                        $intVal = (int) $rowVal;
                        if ($intVal < $min || $intVal > $max) {
                            $fail("Matrix responses must be between {$min} and {$max}.");

                            return;
                        }
                    }
                },
            ];
        }

        $isExplicitChoice = in_array($item->response_type, ['multiple_choice', 'multiple_select'], true);

        if (! $isExplicitChoice && $category->scale_type === 'numeric_scale' && $category->scale_min !== null && $category->scale_max !== null) {
            return [$requiredRule, $scalarCheck, 'integer', "min:{$category->scale_min}", "max:{$category->scale_max}"];
        }

        $options = $item->effectiveOptions($category);
        if (! empty($options)) {
            $allowed = $options;
            $otherOptions = array_values(array_filter(
                $allowed,
                static fn (string $opt): bool => preg_match('/^others?\b/i', trim($opt)) === 1
            ));

            if ($item->allowsMultiple($category)) {
                return [
                    $requiredRule,
                    function (string $attribute, mixed $value, \Closure $fail) use ($allowed, $otherOptions, $isRequired): void {
                        if ($value === null || $value === '' || $value === []) {
                            if ($isRequired) {
                                $fail('Please select at least one answer to continue.');
                            }

                            return;
                        }

                        $tokens = $this->parseMultiSelectTokens($value, $allowed);
                        if ($tokens === null) {
                            $fail('Invalid response value.');

                            return;
                        }

                        if ($isRequired && empty($tokens)) {
                            $fail('Please select at least one answer to continue.');

                            return;
                        }

                        foreach ($tokens as $token) {
                            if (in_array($token, $allowed, true)) {
                                continue;
                            }

                            $matchedOther = false;
                            foreach ($otherOptions as $otherOpt) {
                                $prefix = $otherOpt . ':';
                                if (str_starts_with($token, $prefix)) {
                                    $spec = trim(substr($token, strlen($prefix)));
                                    if ($spec === '') {
                                        $fail("Please specify your answer for \"{$otherOpt}\".");

                                        return;
                                    }
                                    $matchedOther = true;
                                    break;
                                }
                            }

                            if (! $matchedOther) {
                                $fail('One or more selected options are invalid.');

                                return;
                            }
                        }
                    },
                ];
            }

            return [
                $requiredRule,
                $scalarCheck,
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($allowed, $otherOptions, $isRequired): void {
                    $val = trim((string) $value);
                    if ($val === '') {
                        if ($isRequired) {
                            $fail('Please choose an answer to continue.');
                        }

                        return;
                    }
                    if (in_array($val, $allowed, true)) {
                        return;
                    }
                    foreach ($otherOptions as $otherOpt) {
                        $prefix = $otherOpt . ':';
                        if (str_starts_with($val, $prefix)) {
                            $spec = trim(substr($val, strlen($prefix)));
                            if ($spec !== '') {
                                return;
                            }
                            $fail("Please specify your answer for \"{$otherOpt}\".");

                            return;
                        }
                    }

                    $fail('The selected option is invalid.');
                },
            ];
        }

        if ($category->scale_min !== null && $category->scale_max !== null) {
            return [$requiredRule, $scalarCheck, 'integer', "min:{$category->scale_min}", "max:{$category->scale_max}"];
        }

        return [$requiredRule, $scalarCheck, 'max:255'];
    }

    /**
     * Parse scalar (JSON/comma-delimited) or array submission into clean selection tokens.
     *
     * @param  array<int, string>  $allowedOptions
     * @return array<int, string>|null
     */
    private function parseMultiSelectTokens(mixed $value, array $allowedOptions): ?array
    {
        $rawList = null;

        if (is_array($value)) {
            $rawList = $value;
        } elseif (is_scalar($value)) {
            $str = trim((string) $value);
            if ($str === '') {
                return [];
            }
            if (str_starts_with($str, '[')) {
                $decoded = json_decode($str, true);
                if (is_array($decoded)) {
                    $rawList = $decoded;
                }
            }
            if ($rawList === null) {
                $rawList = array_map('trim', explode(',', $str));
            }
        } else {
            return null;
        }

        $tokens = [];
        foreach ($rawList as $entry) {
            if (! is_scalar($entry)) {
                return null;
            }
            $trimmed = trim((string) $entry);
            if ($trimmed !== '' && ! in_array($trimmed, $tokens, true)) {
                $tokens[] = $trimmed;
            }
        }

        return $tokens;
    }

    private function normalizeResponseValue(QuestionCategory $category, QuestionItem $item, mixed $value): string
    {
        if ($item->isLikertMatrix()) {
            $decoded = is_array($value)
                ? $value
                : (is_string($value) ? json_decode(trim($value), true) : null);

            if (! is_array($decoded)) {
                return '{}';
            }

            $ordered = [];
            foreach ($item->matrixRows() as $row) {
                $key = $row['key'];
                if (array_key_exists($key, $decoded) && $decoded[$key] !== null && trim((string) $decoded[$key]) !== '') {
                    $ordered[$key] = (string) (int) $decoded[$key];
                }
            }

            return json_encode($ordered, JSON_UNESCAPED_UNICODE) ?: '{}';
        }

        if (! $item->allowsMultiple($category)) {
            return (string) $value;
        }

        $allowed = $item->effectiveOptions($category);
        $tokens = $this->parseMultiSelectTokens($value, $allowed) ?? [];

        return implode(', ', $tokens);
    }

    /**
     * Merge saved draft answers with submitted/cleared inputs, evaluate conditional visibility,
     * and validate only visible items. Throws ValidationException on failure before any writes.
     *
     * @param  \Illuminate\Support\Collection<int, QuestionCategory>  $categories
     * @param  array<string, array<int|string, mixed>>  $savedByCategory
     * @return array{
     *     validated: array<string, mixed>,
     *     cleanup_by_category: array<string, array<int, int>>
     * }
     */
    private function evaluateAndValidateCategories(
        Request $request,
        \Illuminate\Support\Collection $categories,
        array $savedByCategory,
        bool $isFinalStore
    ): array {
        $rules = [];
        $messages = [];
        $payload = [
            'responses' => [],
            'timings' => [],
        ];

        if ($isFinalStore) {
            $rules = [
                'consent_checkbox' => 'required|accepted',
                'signature_type' => 'required|in:drawn,typed',
                'signature_data' => $this->signatureDataRules($request->input('signature_type')),
                'signature_font' => 'nullable|string|max:100',
            ];
            $messages = [
                'consent_checkbox.required' => 'You must check the agreement box.',
                'signature_data.required' => 'You must provide a signature.',
                'signature_data.regex' => 'Invalid drawn signature format.',
            ];
            $payload['consent_checkbox'] = $request->input('consent_checkbox');
            $payload['signature_type'] = $request->input('signature_type');
            $payload['signature_data'] = $request->input('signature_data');
            $payload['signature_font'] = $request->input('signature_font');
        }

        $cleanupByCategory = [];

        foreach ($categories as $category) {
            $catName = $category->name;
            $savedCat = $savedByCategory[$catName] ?? [];
            $submittedCat = (array) $request->input("responses.{$catName}", []);
            $clearedCat = array_map('intval', (array) $request->input("cleared_items.{$catName}", []));
            $submittedTimings = (array) $request->input("timings.{$catName}", []);

            $effectiveCat = $this->conditionEvaluator->buildEffectiveResponseMap(
                $category->questionItems,
                $savedCat,
                $submittedCat,
                $clearedCat
            );

            $evaluation = $this->conditionEvaluator->evaluateCategory($category, $effectiveCat);
            $visibleSet = array_flip($evaluation['visible_items']);
            $cleanupNums = $evaluation['hidden_items'];

            foreach ($category->questionItems as $item) {
                $num = (int) $item->item_number;
                if (! isset($visibleSet[$num])) {
                    continue;
                }

                $rules["responses.{$catName}.{$num}"] = $this->itemResponseRules($category, $item);
                $rules["timings.{$catName}.{$num}"] = $isFinalStore ? 'required|integer|min:0' : 'nullable|integer|min:0';
                $messages["responses.{$catName}.{$num}.required"] = $isFinalStore
                    ? "Please answer all questions in the {$catName} section."
                    : "Item {$num} is required.";

                if (array_key_exists($num, $effectiveCat)) {
                    $payload['responses'][$catName][$num] = $effectiveCat[$num];
                } elseif (array_key_exists($num, $savedCat) || array_key_exists((string) $num, $savedCat)) {
                    // Visible item was explicitly cleared; remove any stale draft row after validation
                    $cleanupNums[] = $num;
                }

                if (array_key_exists($num, $submittedTimings) || array_key_exists((string) $num, $submittedTimings)) {
                    $payload['timings'][$catName][$num] = $submittedTimings[$num] ?? $submittedTimings[(string) $num];
                }
            }

            if ($cleanupNums !== []) {
                $cleanupByCategory[$catName] = array_values(array_unique(array_map('intval', $cleanupNums)));
            }
        }

        $validated = Validator::make($payload, $rules, $messages)->validate();

        return [
            'validated' => $validated,
            'cleanup_by_category' => $cleanupByCategory,
        ];
    }

    /**
     * Delete stale draft response and timing rows for hidden or explicitly cleared items.
     *
     * @param  array<string, array<int, int>>  $cleanupByCategory
     */
    private function deleteStaleDraftItems(int $submissionId, array $cleanupByCategory): void
    {
        foreach ($cleanupByCategory as $catName => $itemNumbers) {
            if ($itemNumbers === []) {
                continue;
            }

            InventoryResponse::where('inventory_submission_id', $submissionId)
                ->where('category', $catName)
                ->whereIn('item_number', $itemNumbers)
                ->delete();

            InventoryItemTiming::where('inventory_submission_id', $submissionId)
                ->where('category', $catName)
                ->whereIn('item_number', $itemNumbers)
                ->delete();
        }
    }

    /**
     * Build upsert payload rows while preserving any previously captured prompt snapshots.
     */
    private function buildResponseUpsertRows(
        int $submissionId,
        array $categoryResponses,
        \Illuminate\Support\Collection $categoriesByName,
        \Carbon\CarbonInterface $now
    ): array {
        $existingByKey = InventoryResponse::where('inventory_submission_id', $submissionId)
            ->get(['category', 'item_number', 'question_prompt', 'prompt_is_reconstructed'])
            ->keyBy(fn (InventoryResponse $row) => "{$row->category}:{$row->item_number}");

        $responsesData = [];
        foreach ($categoryResponses as $category => $items) {
            $catModel = $categoriesByName->get($category);
            $catItemsByNum = $catModel ? $catModel->questionItems->keyBy('item_number') : collect();

            foreach ($items as $itemNumber => $value) {
                $itemModel = $catItemsByNum->get((int) $itemNumber);
                $normalizedVal = ($catModel && $itemModel)
                    ? $this->normalizeResponseValue($catModel, $itemModel, $value)
                    : (is_array($value) ? implode(', ', $value) : (string) $value);

                $existing = $existingByKey->get("{$category}:{$itemNumber}");
                $hasExistingSnapshot = $existing && filled($existing->question_prompt);

                $responsesData[] = [
                    'inventory_submission_id' => $submissionId,
                    'category' => $category,
                    'item_number' => $itemNumber,
                    'response_value' => $normalizedVal,
                    'question_prompt' => $hasExistingSnapshot ? $existing->question_prompt : $itemModel?->prompt,
                    'prompt_is_reconstructed' => $hasExistingSnapshot ? (bool) $existing->prompt_is_reconstructed : false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        return $responsesData;
    }
}
