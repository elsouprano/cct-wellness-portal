<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreQuestionCategoryRequest;
use App\Http\Requests\UpdateQuestionCategoryRequest;
use Illuminate\Http\Request;
use App\Models\QuestionCategory;
use App\Models\QuestionItem;
use App\Models\QuestionPart;
use App\Models\QuestionSubcategory;
use App\Models\CorrelatedQuestionPair;
use App\Models\CategoryYearLevel;
use App\Models\AcademicYear;
use App\Models\InventoryResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class QuestionBankController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request)
    {
        $currentYear = AcademicYear::where('is_current', true)->first();
        $categories = collect();
        $allRepositoryCategories = collect();
        $yearLevels = ['1st', '2nd', '3rd', '4th'];
        $search = trim($request->input('search', ''));
        $activeTab = $request->input('year_level', '1st');
        $activeView = $request->input('view', 'assignments'); // 'assignments' or 'repository'

        if ($currentYear) {
            // Eager-evaluate active assessment schedules in 1 query
            $schedules = \App\Models\AssessmentSchedule::where('academic_year_id', $currentYear->id)->get();
            $now = now();

            $activeYearLevels = $schedules->filter(function ($schedule) use ($now) {
                $closeDateTime = \Carbon\Carbon::parse($schedule->close_date . ' ' . $schedule->close_time);
                return $now->lessThan($closeDateTime);
            })->pluck('year_level')->unique()->toArray();

            // Load repository categories for current academic year with relations
            $repoQuery = QuestionCategory::where('academic_year_id', $currentYear->id)
                ->with(['yearLevelAssignments'])
                ->withCount('questionItems');

            if (!empty($search)) {
                $escaped = addcslashes($search, '%_\\');
                $repoQuery->where(function ($q) use ($escaped) {
                    $q->where('name', 'like', "%{$escaped}%")
                      ->orWhere('instructions', 'like', "%{$escaped}%")
                      ->orWhereHas('questionItems', function ($itemQ) use ($escaped) {
                          $itemQ->where('prompt', 'like', "%{$escaped}%");
                      });
                });
            }

            $allRepositoryCategories = $repoQuery->orderBy('display_order')->get();

            // Synchronize dynamic locks and annotate in-memory flags
            $categoriesToLock = [];
            $categoriesToUnlock = [];

            foreach ($allRepositoryCategories as $cat) {
                $assignedLevels = $cat->assigned_year_levels;
                $hasActiveLock = !empty(array_intersect($assignedLevels, $activeYearLevels));

                if ($cat->is_locked !== $hasActiveLock) {
                    if ($hasActiveLock) {
                        $categoriesToLock[] = $cat->id;
                    } else {
                        $categoriesToUnlock[] = $cat->id;
                    }
                    $cat->is_locked = $hasActiveLock;
                }

                $cat->can_delete = !$cat->is_locked;
            }

            if (!empty($categoriesToLock)) {
                DB::table('question_categories')->whereIn('id', $categoriesToLock)->update(['is_locked' => true]);
            }
            if (!empty($categoriesToUnlock)) {
                DB::table('question_categories')->whereIn('id', $categoriesToUnlock)->update(['is_locked' => false]);
            }

            $categories = $allRepositoryCategories;
        }

        // Build assigned categories per year level
        $assignedCategoriesByLevel = [];
        foreach ($yearLevels as $yl) {
            $assignedCategoriesByLevel[$yl] = $categories->filter(function ($cat) use ($yl) {
                return $cat->isAssignedToYearLevel($yl);
            })->sortBy(function ($cat) use ($yl) {
                $assignment = $cat->yearLevelAssignments->firstWhere('year_level', $yl);
                return $assignment?->display_order ?? $cat->display_order;
            });
        }

        return view('staff.question-bank.index', compact(
            'categories',
            'allRepositoryCategories',
            'assignedCategoriesByLevel',
            'currentYear',
            'yearLevels',
            'search',
            'activeTab',
            'activeView'
        ));
    }

    public function create(Request $request)
    {
        $currentYear = AcademicYear::where('is_current', true)->firstOrFail();
        $defaultYearLevel = $request->query('year_level', '1st');
        return view('staff.question-bank.create', compact('currentYear', 'defaultYearLevel'));
    }

    public function store(StoreQuestionCategoryRequest $request)
    {
        $currentYear = AcademicYear::where('is_current', true)->firstOrFail();
        $validated = $request->validated();

        $category = DB::transaction(function () use ($validated, $currentYear) {
            $isMultipleChoice = $validated['scale_type'] === 'multiple_choice_unscored';
            $defaultOptions = $isMultipleChoice
                ? QuestionItem::parseOptionsText($validated['default_options'] ?? null)
                : null;

            $primaryYearLevel = $validated['year_level'] ?? (isset($validated['year_levels'][0]) ? $validated['year_levels'][0] : null);

            $category = QuestionCategory::create([
                'academic_year_id' => $currentYear->id,
                'year_level' => $primaryYearLevel,
                'name' => $validated['name'],
                'display_name' => $validated['display_name'] ?? null,
                'display_order' => $validated['display_order'] ?? 1,
                'instructions' => $validated['instructions'] ?? '',
                'scale_type' => $validated['scale_type'],
                'scale_min' => $validated['scale_type'] === 'numeric_scale' ? $validated['scale_min'] : null,
                'scale_max' => $validated['scale_type'] === 'numeric_scale' ? $validated['scale_max'] : null,
                'scale_labels' => $validated['scale_type'] === 'numeric_scale' ? ($validated['scale_labels'] ?? null) : null,
                'default_options' => $defaultOptions,
                'is_locked' => false,
            ]);

            // Assign to year level(s)
            $targetYearLevels = [];
            if (!empty($validated['year_levels'])) {
                $targetYearLevels = $validated['year_levels'];
            } elseif (!empty($validated['year_level'])) {
                $targetYearLevels = [$validated['year_level']];
            }

            foreach (array_unique($targetYearLevels) as $yl) {
                CategoryYearLevel::create([
                    'question_category_id' => $category->id,
                    'academic_year_id' => $currentYear->id,
                    'year_level' => $yl,
                    'display_order' => $validated['display_order'] ?? 1,
                ]);
            }

            // Save subcategories and build temp_id mapping
            $subcatMap = [];
            if (!empty($validated['subcategories'])) {
                foreach ($validated['subcategories'] as $subData) {
                    $sub = QuestionSubcategory::create([
                        'question_category_id' => $category->id,
                        'name' => $subData['name'],
                        'display_order' => $subData['display_order'],
                    ]);
                    if (!empty($subData['temp_id'])) {
                        $subcatMap[$subData['temp_id']] = $sub->id;
                    }
                }
            }

            // Save parts/sections and build temp_id mapping
            $partMap = [];
            if (!empty($validated['parts'])) {
                foreach ($validated['parts'] as $partData) {
                    $part = QuestionPart::create([
                        'question_category_id' => $category->id,
                        'title' => trim((string) $partData['title']),
                        'description' => isset($partData['description']) && trim((string) $partData['description']) !== ''
                            ? trim((string) $partData['description'])
                            : null,
                        'display_order' => (int) $partData['display_order'],
                    ]);
                    if (!empty($partData['temp_id'])) {
                        $partMap[$partData['temp_id']] = $part->id;
                    }
                }
            }

            // Save items if provided
            if (!empty($validated['items'])) {
                $itemsByNumber = [];
                foreach ($validated['items'] as $itemData) {
                    $normalized = $this->normalizeQuestionItemPayload($itemData, $isMultipleChoice);

                    $subcatId = $itemData['question_subcategory_id'] ?? null;
                    if ($subcatId && isset($subcatMap[$subcatId])) {
                        $subcatId = $subcatMap[$subcatId];
                    } else {
                        $subcatId = null;
                    }

                    $partId = $itemData['question_part_id'] ?? null;
                    if ($partId && isset($partMap[$partId])) {
                        $partId = $partMap[$partId];
                    } else {
                        $partId = null;
                    }

                    $createdItem = QuestionItem::create([
                        'question_category_id' => $category->id,
                        'question_part_id' => $partId,
                        'item_number' => $itemData['item_number'],
                        'prompt' => $itemData['prompt'],
                        'options' => $normalized['options'],
                        'allow_multiple' => $normalized['allow_multiple'],
                        'response_type' => $normalized['response_type'],
                        'response_config' => $normalized['response_config'],
                        'question_subcategory_id' => $subcatId,
                    ]);
                    $itemsByNumber[(int) $createdItem->item_number] = $createdItem;
                }

                $this->syncCategoryConditions($category, $validated['items'], $itemsByNumber);
            }

            app(\App\Services\ActivityLogService::class)->log(
                action: 'question_bank.category_created',
                module: 'Question Bank',
                description: "Created question category '{$category->label()}'.",
                subject: $category,
                newValues: ['name' => $category->name, 'display_name' => $category->display_name, 'scale_type' => $category->scale_type],
                critical: true,
            );

            return $category;
        });

        return redirect()->route('question-bank.index')
            ->with('success', "Category '{$category->name}' created in Question Library successfully.");
    }

    public function edit(QuestionCategory $category)
    {
        $this->authorize('update', $category);
        $category->load(['questionItems.conditions.parentItem', 'questionItems.part', 'parts', 'yearLevelAssignments', 'correlatedPairs.itemA', 'correlatedPairs.itemB', 'interpretationRanges', 'subcategories']);
        return view('staff.question-bank.edit', compact('category'));
    }

    public function update(UpdateQuestionCategoryRequest $request, QuestionCategory $category)
    {
        $this->authorize('update', $category);
        $validated = $request->validated();
        $oldCategoryName = $category->name;
        $academicYearLabel = $category->academicYear?->label;

        // Protect items that are referenced by existing student responses from deletion
        $submittedItemIds = collect($validated['items'] ?? [])
            ->pluck('id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->all();
        $itemsToDelete = $category->questionItems()
            ->when(! empty($submittedItemIds), fn ($q) => $q->whereNotIn('id', $submittedItemIds))
            ->get(['id', 'item_number']);

        if ($itemsToDelete->isNotEmpty()) {
            $referencedQuery = InventoryResponse::where('category', $oldCategoryName)
                ->whereIn('item_number', $itemsToDelete->pluck('item_number')->all());
            if ($academicYearLabel) {
                $referencedQuery->whereHas('submission', fn ($q) => $q->where('academic_year', $academicYearLabel));
            }
            if ($referencedQuery->exists()) {
                return back()->withInput()->with('error', 'Cannot remove question items that already have recorded student responses.');
            }
        }

        DB::transaction(function () use ($validated, $category, $oldCategoryName, $academicYearLabel) {
            $isMultipleChoice = $validated['scale_type'] === 'multiple_choice_unscored';
            $defaultOptions = $isMultipleChoice
                ? QuestionItem::parseOptionsText($validated['default_options'] ?? null)
                : null;

            $primaryYearLevel = $validated['year_level'] ?? ($category->year_level ?? null);
            if (isset($validated['year_levels'])) {
                $newAssignedForPrimary = array_values(array_unique($validated['year_levels']));
                $primaryYearLevel = $newAssignedForPrimary[0] ?? null;
            }

            $category->update([
                'year_level' => $primaryYearLevel,
                'name' => $validated['name'],
                'display_name' => array_key_exists('display_name', $validated) ? $validated['display_name'] : $category->display_name,
                'display_order' => $validated['display_order'] ?? $category->display_order,
                'instructions' => $validated['instructions'] ?? '',
                'scale_type' => $validated['scale_type'],
                'scale_min' => $validated['scale_type'] === 'numeric_scale' ? $validated['scale_min'] : null,
                'scale_max' => $validated['scale_type'] === 'numeric_scale' ? $validated['scale_max'] : null,
                'scale_labels' => $validated['scale_type'] === 'numeric_scale' ? ($validated['scale_labels'] ?? null) : null,
                'default_options' => $defaultOptions,
            ]);

            // Cascade category rename across submission tables for this academic year
            if ($oldCategoryName !== $category->name) {
                $submissionIdsQuery = \App\Models\InventorySubmission::query()
                    ->when($academicYearLabel, fn ($q) => $q->where('academic_year', $academicYearLabel))
                    ->select('id');

                InventoryResponse::where('category', $oldCategoryName)
                    ->whereIn('inventory_submission_id', $submissionIdsQuery)
                    ->update(['category' => $category->name]);
                \App\Models\InventoryItemTiming::where('category', $oldCategoryName)
                    ->whereIn('inventory_submission_id', $submissionIdsQuery)
                    ->update(['category' => $category->name]);
                \App\Models\InventoryScore::where('category_name', $oldCategoryName)
                    ->whereIn('inventory_submission_id', $submissionIdsQuery)
                    ->update(['category_name' => $category->name]);
                \App\Models\InventoryFlag::where('category', $oldCategoryName)
                    ->whereIn('inventory_submission_id', $submissionIdsQuery)
                    ->update(['category' => $category->name]);
            }

            // Sync year levels if provided in form
            if (isset($validated['year_levels'])) {
                $currentAssigned = $category->yearLevelAssignments()->pluck('year_level')->all();
                $newAssigned = array_unique($validated['year_levels']);

                // Delete removed
                $category->yearLevelAssignments()->whereNotIn('year_level', $newAssigned)->delete();

                // Add newly checked
                foreach ($newAssigned as $yl) {
                    if (!in_array($yl, $currentAssigned, true)) {
                        CategoryYearLevel::create([
                            'question_category_id' => $category->id,
                            'academic_year_id' => $category->academic_year_id,
                            'year_level' => $yl,
                            'display_order' => $category->display_order ?? 1,
                        ]);
                    }
                }
            }

            // Sync subcategories (strictly scoped to $category)
            $existingSubIds = [];
            $subcatMap = [];
            if (!empty($validated['subcategories'])) {
                foreach ($validated['subcategories'] as $subData) {
                    if (!empty($subData['id'])) {
                        $sub = $category->subcategories()->find($subData['id']);
                        if ($sub) {
                            $sub->update([
                                'name' => $subData['name'],
                                'display_order' => $subData['display_order'],
                            ]);
                            $existingSubIds[] = $sub->id;
                        }
                    } else {
                        $sub = QuestionSubcategory::create([
                            'question_category_id' => $category->id,
                            'name' => $subData['name'],
                            'display_order' => $subData['display_order'],
                        ]);
                        $existingSubIds[] = $sub->id;
                        if (!empty($subData['temp_id'])) {
                            $subcatMap[$subData['temp_id']] = $sub->id;
                        }
                    }
                }
            }
            $category->subcategories()->whereNotIn('id', $existingSubIds)->delete();

            // Sync parts/sections (strictly scoped to $category)
            $existingPartIds = [];
            $partMap = [];
            if (!empty($validated['parts'])) {
                foreach ($validated['parts'] as $partData) {
                    $partDescription = isset($partData['description']) && trim((string) $partData['description']) !== ''
                        ? trim((string) $partData['description'])
                        : null;

                    if (!empty($partData['id'])) {
                        $part = $category->parts()->find($partData['id']);
                        if ($part) {
                            $part->update([
                                'title' => trim((string) $partData['title']),
                                'description' => $partDescription,
                                'display_order' => (int) $partData['display_order'],
                            ]);
                            $existingPartIds[] = $part->id;
                        }
                    } else {
                        $part = QuestionPart::create([
                            'question_category_id' => $category->id,
                            'title' => trim((string) $partData['title']),
                            'description' => $partDescription,
                            'display_order' => (int) $partData['display_order'],
                        ]);
                        $existingPartIds[] = $part->id;
                        if (!empty($partData['temp_id'])) {
                            $partMap[$partData['temp_id']] = $part->id;
                        }
                    }
                }
            }
            $category->parts()->whereNotIn('id', $existingPartIds)->delete();

            // Sync items (strictly scoped to $category)
            $existingIds = [];
            $itemsByNumber = [];
            if (!empty($validated['items'])) {
                foreach ($validated['items'] as $itemData) {
                    $subcatId = $itemData['question_subcategory_id'] ?? null;
                    if ($subcatId !== null && $subcatId !== '') {
                        if (isset($subcatMap[$subcatId])) {
                            $subcatId = $subcatMap[$subcatId];
                        } elseif (in_array((int) $subcatId, $existingSubIds, true)) {
                            $subcatId = (int) $subcatId;
                        } else {
                            $subcatId = null;
                        }
                    } else {
                        $subcatId = null;
                    }

                    $partId = $itemData['question_part_id'] ?? null;
                    if ($partId !== null && $partId !== '') {
                        if (isset($partMap[$partId])) {
                            $partId = $partMap[$partId];
                        } elseif (in_array((int) $partId, $existingPartIds, true)) {
                            $partId = (int) $partId;
                        } else {
                            $partId = null;
                        }
                    } else {
                        $partId = null;
                    }

                    if (!empty($itemData['id'])) {
                        $item = $category->questionItems()->find($itemData['id']);
                        if ($item) {
                            $normalized = $this->normalizeQuestionItemPayload($itemData, $isMultipleChoice, (bool) $item->allow_multiple);
                            $item->update([
                                'question_part_id' => $partId,
                                'item_number' => $itemData['item_number'],
                                'prompt' => $itemData['prompt'],
                                'options' => $normalized['options'],
                                'allow_multiple' => $normalized['allow_multiple'],
                                'response_type' => $normalized['response_type'],
                                'response_config' => $normalized['response_config'],
                                'question_subcategory_id' => $subcatId,
                            ]);
                            $existingIds[] = $item->id;
                            $itemsByNumber[(int) $item->item_number] = $item;
                        }
                    } else {
                        $normalized = $this->normalizeQuestionItemPayload($itemData, $isMultipleChoice);
                        $newItem = QuestionItem::create([
                            'question_category_id' => $category->id,
                            'question_part_id' => $partId,
                            'item_number' => $itemData['item_number'],
                            'prompt' => $itemData['prompt'],
                            'options' => $normalized['options'],
                            'allow_multiple' => $normalized['allow_multiple'],
                            'response_type' => $normalized['response_type'],
                            'response_config' => $normalized['response_config'],
                            'question_subcategory_id' => $subcatId,
                        ]);
                        $existingIds[] = $newItem->id;
                        $itemsByNumber[(int) $newItem->item_number] = $newItem;
                    }
                }
            }

            // Clear conditions on surviving items before deleting removed items so unreferenced parents can be removed,
            // while still enforcing restrictOnDelete if any surviving item still references a removed parent.
            \App\Models\QuestionItemCondition::whereIn('dependent_item_id', $existingIds)->delete();

            // Delete removed items
            $category->questionItems()->whereNotIn('id', $existingIds)->delete();

            // Re-create conditions via Eloquent so model-level safeguards execute
            if (!empty($validated['items'])) {
                $this->syncCategoryConditions($category, $validated['items'], $itemsByNumber);
            }

            // Handle pairs (strictly scoped to $category)
            $existingPairIds = [];
            if (!empty($validated['pairs'])) {
                foreach ($validated['pairs'] as $pairData) {
                    $itemA = $category->questionItems()->find($pairData['question_item_id_a']);
                    $itemB = $category->questionItems()->find($pairData['question_item_id_b']);
                    
                    if (!$itemA || !$itemB) {
                        continue;
                    }

                    if (!empty($pairData['id'])) {
                        $pair = $category->correlatedPairs()->find($pairData['id']);
                        if ($pair) {
                            $pair->update([
                                'question_item_id_a' => $pairData['question_item_id_a'],
                                'question_item_id_b' => $pairData['question_item_id_b'],
                                'relationship_type' => $pairData['relationship_type'],
                                'contradiction_threshold' => $pairData['contradiction_threshold'],
                                'notes' => $pairData['notes'] ?? '',
                            ]);
                            $existingPairIds[] = $pair->id;
                        }
                    } else {
                        $newPair = CorrelatedQuestionPair::create([
                            'question_category_id' => $category->id,
                            'question_item_id_a' => $pairData['question_item_id_a'],
                            'question_item_id_b' => $pairData['question_item_id_b'],
                            'relationship_type' => $pairData['relationship_type'],
                            'contradiction_threshold' => $pairData['contradiction_threshold'],
                            'notes' => $pairData['notes'] ?? '',
                            'created_by' => auth()->id(),
                        ]);
                        $existingPairIds[] = $newPair->id;
                    }
                }
            }

            $category->correlatedPairs()->whereNotIn('id', $existingPairIds)->delete();
        });

        \App\Support\InstrumentLabel::clearCache();

        app(\App\Services\ActivityLogService::class)->log(
            action: 'question_bank.category_updated',
            module: 'Question Bank',
            description: "Updated question category '{$category->label()}'.",
            subject: $category,
            newValues: ['name' => $category->name, 'display_name' => $category->display_name, 'scale_type' => $category->scale_type],
            critical: true,
        );

        return redirect()->route('question-bank.index')
            ->with('success', "Question category '{$category->name}' updated successfully.");
    }

    public function destroy(QuestionCategory $category)
    {
        $this->authorize('delete', $category);

        // Historical Submission & Active Schedule Protection
        if (!$category->canBeSafelyDeleted()) {
            if ($category->hasStudentResponses()) {
                return back()->with('error', "Cannot delete category '{$category->name}' because completed student responses are recorded for it. To preserve historical inventory records, please remove its year-level assignment instead.");
            }

            return back()->with('error', "Cannot delete category '{$category->name}' because it is in use by an active assessment schedule.");
        }

        $categoryId = $category->id;
        $categoryLabel = $category->label();

        DB::transaction(function () use ($category, $categoryId, $categoryLabel) {
            $category->conditions()->delete();
            $category->questionItems()->delete();
            $category->parts()->delete();
            $category->yearLevelAssignments()->delete();
            $category->delete();

            app(\App\Services\ActivityLogService::class)->log(
                action: 'question_bank.category_deleted',
                module: 'Question Bank',
                description: "Deleted question category '{$categoryLabel}'.",
                oldValues: ['name' => $category->name, 'display_name' => $category->display_name],
                critical: true,
                subjectTypeOverride: QuestionCategory::class,
                subjectIdOverride: $categoryId,
            );
        });

        return redirect()->route('question-bank.index')
            ->with('success', "Question category '{$category->name}' removed from repository.");
    }

    /**
     * Assign an existing repository category to a year level.
     */
    public function assignYearLevel(Request $request)
    {
        $request->validate([
            'category_id' => 'required|exists:question_categories,id',
            'year_level' => 'required|in:1st,2nd,3rd,4th',
            'display_order' => 'nullable|integer|min:1',
        ]);

        $category = QuestionCategory::findOrFail($request->category_id);
        $yearLevel = $request->year_level;

        // Duplicate prevention check
        if ($category->isAssignedToYearLevel($yearLevel)) {
            return back()->with('error', "Category '{$category->name}' is already assigned to {$yearLevel} Year.");
        }

        // Prevent modifying year-level assignments while an assessment schedule is active for that year level
        $hasActiveSchedule = \App\Models\AssessmentSchedule::where('academic_year_id', $category->academic_year_id)
            ->where('year_level', $yearLevel)
            ->activeSchedules()
            ->exists();

        if ($hasActiveSchedule) {
            return back()->with('error', "Cannot assign '{$category->name}' to {$yearLevel} Year while an assessment schedule is active.");
        }

        // Determine next display order scoped to academic year if not specified
        $order = $request->display_order ?? (CategoryYearLevel::where('academic_year_id', $category->academic_year_id)
            ->where('year_level', $yearLevel)
            ->max('display_order') ?? 0) + 1;

        CategoryYearLevel::create([
            'question_category_id' => $category->id,
            'academic_year_id' => $category->academic_year_id,
            'year_level' => $yearLevel,
            'display_order' => $order,
        ]);

        if (empty($category->year_level)) {
            $category->update(['year_level' => $yearLevel]);
        }

        app(\App\Services\ActivityLogService::class)->log(
            action: 'question_bank.assignment_added',
            module: 'Question Bank',
            description: "Assigned category '{$category->label()}' to {$yearLevel} Year.",
            subject: $category,
            newValues: ['year_level' => $yearLevel, 'display_order' => $order],
        );

        return back()->with('success', "Category '{$category->name}' assigned to {$yearLevel} Year successfully.");
    }

    /**
     * Remove a category assignment from a year level without deleting it from the repository.
     */
    public function removeYearLevel(Request $request, $assignmentId)
    {
        $assignment = CategoryYearLevel::with('category')->findOrFail($assignmentId);
        $categoryName = $assignment->category?->name ?? 'Category';
        $yearLevel = $assignment->year_level;

        // Check active schedule lock for this specific year level
        $hasActiveSchedule = \App\Models\AssessmentSchedule::where('academic_year_id', $assignment->academic_year_id)
            ->where('year_level', $yearLevel)
            ->activeSchedules()
            ->exists();

        if ($hasActiveSchedule) {
            return back()->with('error', "Cannot remove '{$categoryName}' from {$yearLevel} Year while an assessment schedule is active.");
        }

        $category = $assignment->category;
        DB::transaction(function () use ($assignment, $category, $yearLevel) {
            $assignment->delete();

            if ($category && $category->year_level === $yearLevel) {
                $nextYearLevel = $category->yearLevelAssignments()->value('year_level');
                $category->update(['year_level' => $nextYearLevel]);
            }
        });

        app(\App\Services\ActivityLogService::class)->log(
            action: 'question_bank.assignment_removed',
            module: 'Question Bank',
            description: "Removed '{$categoryName}' assignment from {$yearLevel} Year.",
            subject: $category,
            oldValues: ['year_level' => $yearLevel],
        );

        return back()->with('success', "Removed '{$categoryName}' from {$yearLevel} Year. The category and its questions remain safe in the Question Library.");
    }

    /**
     * Quick modal sync of assigned year levels for a repository category.
     */
    public function syncYearLevels(Request $request, QuestionCategory $category)
    {
        $request->validate([
            'year_levels' => 'nullable|array',
            'year_levels.*' => 'in:1st,2nd,3rd,4th',
        ]);

        $selectedLevels = array_values(array_unique($request->input('year_levels', [])));
        $oldLevels = $category->yearLevelAssignments()->pluck('year_level')->all();
        $changedLevels = array_values(array_unique(array_merge(
            array_diff($oldLevels, $selectedLevels),
            array_diff($selectedLevels, $oldLevels),
        )));

        if (! empty($changedLevels)) {
            $lockedLevel = \App\Models\AssessmentSchedule::where('academic_year_id', $category->academic_year_id)
                ->whereIn('year_level', $changedLevels)
                ->activeSchedules()
                ->value('year_level');

            if ($lockedLevel) {
                return back()->with('error', "Cannot modify {$lockedLevel} Year assignment while an assessment schedule is active.");
            }
        }

        DB::transaction(function () use ($category, $selectedLevels, $oldLevels) {
            // Delete unselected assignments
            $category->yearLevelAssignments()->whereNotIn('year_level', $selectedLevels)->delete();

            // Add newly selected
            $existing = $category->yearLevelAssignments()->pluck('year_level')->all();
            foreach ($selectedLevels as $yl) {
                if (!in_array($yl, $existing, true)) {
                    CategoryYearLevel::create([
                        'question_category_id' => $category->id,
                        'academic_year_id' => $category->academic_year_id,
                        'year_level' => $yl,
                        'display_order' => (CategoryYearLevel::where('academic_year_id', $category->academic_year_id)
                            ->where('year_level', $yl)
                            ->max('display_order') ?? 0) + 1,
                    ]);
                }
            }

            // Keep legacy question_categories.year_level in sync so removed year levels don't leak back
            $category->update(['year_level' => $selectedLevels[0] ?? null]);

            app(\App\Services\ActivityLogService::class)->log(
                action: 'question_bank.assignments_synced',
                module: 'Question Bank',
                description: "Updated year-level assignments for '{$category->label()}'.",
                subject: $category,
                oldValues: ['year_levels' => $oldLevels],
                newValues: ['year_levels' => $selectedLevels],
                critical: true,
            );
        });

        return back()->with('success', "Year-level assignments for '{$category->name}' updated successfully.");
    }

    /**
     * Add a single question directly under a category.
     */
    public function storeItem(Request $request, QuestionCategory $category)
    {
        $this->authorize('update', $category);

        $request->validate([
            'prompt' => 'required|string|max:1000',
            'item_number' => 'nullable|integer|min:1',
            'options' => 'nullable|string',
            'question_subcategory_id' => ['nullable', Rule::exists('question_subcategories', 'id')->where('question_category_id', $category->id)],
        ]);

        // Duplicate question prompt check within category (normalized: lowercase, trim, strip punctuation, collapse spaces)
        $normalizedPrompt = \App\Support\QuestionTextNormalizer::normalize($request->prompt);
        $existingDuplicate = $category->questionItems()->get()->first(function ($item) use ($normalizedPrompt) {
            return \App\Support\QuestionTextNormalizer::normalize($item->prompt) === $normalizedPrompt;
        });

        if ($existingDuplicate) {
            return back()
                ->withInput()
                ->withErrors(['prompt' => "Duplicate question detected: An identical question already exists in this category as Item #{$existingDuplicate->item_number}."])
                ->with('error', "Duplicate question detected: An identical question already exists in this category as Item #{$existingDuplicate->item_number}.");
        }

        $options = $this->resolveValidatedItemOptions($category, $request->input('options'));

        $itemNumber = $request->item_number ?? (($category->questionItems()->max('item_number') ?? 0) + 1);

        $item = QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => $itemNumber,
            'prompt' => $request->prompt,
            'options' => $options,
            'question_subcategory_id' => $request->question_subcategory_id,
        ]);

        app(\App\Services\ActivityLogService::class)->log(
            action: 'question_bank.item_created',
            module: 'Question Bank',
            description: "Added Question #{$itemNumber} to '{$category->label()}'.",
            subject: $item,
            newValues: ['question_category_id' => $category->id, 'item_number' => $itemNumber, 'prompt' => $item->prompt],
        );

        return back()->with('success', "Added Question #{$itemNumber} to '{$category->name}'.");
    }

    /**
     * Edit a single question.
     */
    public function updateItem(Request $request, QuestionCategory $category, QuestionItem $item)
    {
        if ($item->question_category_id != $category->id) {
            abort(404);
        }

        $this->authorize('update', $category);

        $request->validate([
            'prompt' => 'required|string|max:1000',
            'options' => 'nullable|string',
            'question_subcategory_id' => ['nullable', Rule::exists('question_subcategories', 'id')->where('question_category_id', $category->id)],
        ]);

        $normalizedPrompt = \App\Support\QuestionTextNormalizer::normalize($request->prompt);
        $existingDuplicate = $category->questionItems()->where('id', '!=', $item->id)->get()->first(function ($it) use ($normalizedPrompt) {
            return \App\Support\QuestionTextNormalizer::normalize($it->prompt) === $normalizedPrompt;
        });

        if ($existingDuplicate) {
            return back()
                ->withInput()
                ->withErrors(['prompt' => "Duplicate question detected: An identical question already exists in this category as Item #{$existingDuplicate->item_number}."])
                ->with('error', "Duplicate question detected: An identical question already exists in this category as Item #{$existingDuplicate->item_number}.");
        }

        $options = $this->resolveValidatedItemOptions($category, $request->input('options'));

        $oldPrompt = $item->prompt;
        $item->update([
            'prompt' => $request->prompt,
            'options' => $options,
            'question_subcategory_id' => $request->question_subcategory_id,
        ]);

        app(\App\Services\ActivityLogService::class)->log(
            action: 'question_bank.item_updated',
            module: 'Question Bank',
            description: "Updated Question #{$item->item_number} in '{$category->label()}'.",
            subject: $item,
            oldValues: ['prompt' => $oldPrompt],
            newValues: ['prompt' => $item->prompt],
        );

        return back()->with('success', "Updated Question #{$item->item_number}.");
    }

    /**
     * Delete a single question safely (protecting historical responses).
     */
    public function destroyItem(QuestionCategory $category, QuestionItem $item)
    {
        if ($item->question_category_id != $category->id) {
            abort(404);
        }

        $this->authorize('update', $category);

        // Check if student responses exist for this item within this category's academic year
        $academicYearLabel = $category->academicYear?->label;
        $hasResponses = InventoryResponse::where('category', $category->name)
            ->where('item_number', $item->item_number)
            ->when($academicYearLabel, fn ($q) => $q->whereHas('submission', fn ($sub) => $sub->where('academic_year', $academicYearLabel)))
            ->exists();

        if ($hasResponses) {
            return back()->with('error', "Cannot delete Question #{$item->item_number} because student submissions already reference it in completed inventories.");
        }

        $itemId = $item->id;
        $itemNumber = $item->item_number;
        $oldPrompt = $item->prompt;
        $item->delete();

        app(\App\Services\ActivityLogService::class)->log(
            action: 'question_bank.item_deleted',
            module: 'Question Bank',
            description: "Deleted Question #{$itemNumber} from '{$category->label()}'.",
            oldValues: ['item_number' => $itemNumber, 'prompt' => $oldPrompt],
            subjectTypeOverride: QuestionItem::class,
            subjectIdOverride: $itemId,
        );

        return back()->with('success', "Deleted Question #{$item->item_number}.");
    }

    /**
     * Parse and validate individual question options for storeItem/updateItem.
     *
     * @return array<int, string>|null
     */
    private function resolveValidatedItemOptions(QuestionCategory $category, ?string $rawOptions): ?array
    {
        if ($category->scale_type !== 'multiple_choice_unscored') {
            return null;
        }

        $options = QuestionItem::parseOptionsText($rawOptions);
        $defaultOpts = is_array($category->default_options)
            ? array_values(array_filter(array_map(static fn ($v) => trim((string) $v), $category->default_options), static fn (string $v) => $v !== ''))
            : [];
        $hasUsableDefaults = count($defaultOpts) >= 2 && ! QuestionItem::hasDuplicateOptions($defaultOpts);

        if ($options !== null) {
            if (count($options) < 2) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'options' => 'Custom options must contain at least 2 distinct choices.',
                ]);
            }
            if (QuestionItem::hasDuplicateOptions($options)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'options' => 'Custom options must not contain duplicate choices.',
                ]);
            }

            return $options;
        }

        if (! $hasUsableDefaults) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'options' => 'Custom options are required when the category has no default options.',
            ]);
        }

        return null;
    }

    /**
     * Normalize response_type, options, allow_multiple, and response_config for a QuestionItem payload.
     *
     * @param  array<string, mixed>  $itemData
     * @return array{response_type: ?string, options: ?array<int, string>, allow_multiple: bool, response_config: ?array<string, mixed>}
     */
    private function normalizeQuestionItemPayload(array $itemData, bool $isMultipleChoiceCategory, bool $existingAllowMultiple = false): array
    {
        $rawType = $itemData['response_type'] ?? null;
        $responseType = ($rawType === null || $rawType === '' || $rawType === 'default')
            ? null
            : (string) $rawType;

        if (! in_array($responseType, [null, 'multiple_choice', 'multiple_select', 'likert_scale', 'likert_matrix', 'text'], true)) {
            $responseType = null;
        }

        $usesOptions = in_array($responseType, ['multiple_choice', 'multiple_select'], true)
            || ($responseType === null && $isMultipleChoiceCategory);

        $options = $usesOptions
            ? QuestionItem::parseOptionsText($itemData['options'] ?? null)
            : null;

        $allowMultiple = match ($responseType) {
            'multiple_select' => true,
            'multiple_choice', 'text', 'likert_scale', 'likert_matrix' => false,
            default => $existingAllowMultiple,
        };

        $responseConfig = null;
        if (in_array($responseType, ['likert_scale', 'likert_matrix'], true)) {
            $rawConfig = is_array($itemData['response_config'] ?? null) ? $itemData['response_config'] : [];
            $scaleMin = isset($rawConfig['scale_min']) && is_numeric($rawConfig['scale_min']) ? (int) $rawConfig['scale_min'] : 1;
            $scaleMax = isset($rawConfig['scale_max']) && is_numeric($rawConfig['scale_max']) ? (int) $rawConfig['scale_max'] : 5;

            $rawLabels = is_array($rawConfig['scale_labels'] ?? null) ? $rawConfig['scale_labels'] : [];
            $scaleLabels = [];
            for ($v = $scaleMin; $v <= $scaleMax; $v++) {
                $lbl = $rawLabels[(string) $v] ?? $rawLabels[$v] ?? '';
                $scaleLabels[(string) $v] = trim((string) $lbl);
            }

            $responseConfig = [
                'scale_min' => $scaleMin,
                'scale_max' => $scaleMax,
                'scale_labels' => $scaleLabels,
            ];

            if ($responseType === 'likert_matrix') {
                $rows = [];
                $rawRows = is_array($rawConfig['rows'] ?? null) ? $rawConfig['rows'] : [];
                $rowCounter = 1;
                foreach ($rawRows as $rawRow) {
                    if (! is_array($rawRow)) {
                        continue;
                    }
                    $label = trim((string) ($rawRow['label'] ?? ''));
                    if ($label === '') {
                        continue;
                    }
                    $key = trim((string) ($rawRow['key'] ?? ''));
                    if ($key === '') {
                        $key = 'r' . $rowCounter;
                    }
                    $rows[] = [
                        'key' => $key,
                        'label' => $label,
                    ];
                    $rowCounter++;
                }
                $responseConfig['rows'] = $rows;
            }
        }

        return [
            'response_type' => $responseType,
            'options' => $options,
            'allow_multiple' => $allowMultiple,
            'response_config' => $responseConfig,
        ];
    }

    /**
     * Persist conditional rules for category items using Eloquent create() so model safeguards execute.
     *
     * @param  array<int|string, array<string, mixed>>  $rawItems
     * @param  array<int, QuestionItem>  $itemsByNumber
     */
    private function syncCategoryConditions(QuestionCategory $category, array $rawItems, array $itemsByNumber): void
    {
        foreach ($rawItems as $itemData) {
            if (! filter_var($itemData['is_conditional'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }

            $dependent = $itemsByNumber[(int) $itemData['item_number']] ?? null;
            if (! $dependent) {
                continue;
            }

            $groups = is_array($itemData['condition_groups'] ?? null) ? $itemData['condition_groups'] : [];
            $groupIndex = 0;

            foreach ($groups as $group) {
                $rules = is_array($group['rules'] ?? null) ? $group['rules'] : [];
                if ($rules === []) {
                    continue;
                }

                foreach ($rules as $rule) {
                    $parentNum = isset($rule['parent_item_number']) ? (int) $rule['parent_item_number'] : null;
                    $parent = $parentNum !== null ? ($itemsByNumber[$parentNum] ?? null) : null;
                    if (! $parent) {
                        continue;
                    }

                    $triggerValues = is_array($rule['trigger_values'] ?? null)
                        ? array_values(array_filter(array_map(static fn ($v) => trim((string) $v), $rule['trigger_values']), static fn (string $v): bool => $v !== ''))
                        : [];

                    if ($triggerValues === []) {
                        continue;
                    }

                    \App\Models\QuestionItemCondition::create([
                        'question_category_id' => $category->id,
                        'dependent_item_id' => $dependent->id,
                        'parent_item_id' => $parent->id,
                        'group_index' => $groupIndex,
                        'operator' => 'in',
                        'trigger_values' => $triggerValues,
                    ]);
                }

                $groupIndex++;
            }
        }
    }
}
