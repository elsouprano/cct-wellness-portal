<?php

namespace Tests\Unit;

use App\Models\QuestionCategory;
use App\Models\QuestionItem;
use App\Models\QuestionItemCondition;
use App\Services\QuestionConditionEvaluator;
use Illuminate\Support\Collection;
use Tests\TestCase;

class QuestionConditionEvaluatorTest extends TestCase
{
    private QuestionConditionEvaluator $evaluator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->evaluator = new QuestionConditionEvaluator();
    }

    private function makeCategoryWithItems(array $items, array $conditions = []): QuestionCategory
    {
        $category = new QuestionCategory(['id' => 1, 'name' => 'branch_test']);
        $category->id = 1;

        $itemModels = collect();
        foreach ($items as $idx => $num) {
            $item = new QuestionItem([
                'question_category_id' => 1,
                'item_number' => $num,
                'prompt' => "Question {$num}",
            ]);
            $item->id = 100 + $idx;
            $item->setRelation('conditions', collect());
            $itemModels->push($item);
        }

        $itemsByNum = $itemModels->keyBy('item_number');

        foreach ($conditions as $cond) {
            $dep = $itemsByNum->get($cond['dep']);
            $par = $itemsByNum->get($cond['parent']);
            $c = new QuestionItemCondition([
                'question_category_id' => 1,
                'dependent_item_id' => $dep->id,
                'parent_item_id' => $par->id,
                'group_index' => $cond['group'] ?? 0,
                'operator' => $cond['operator'] ?? 'in',
                'trigger_values' => $cond['values'],
            ]);
            $dep->conditions->push($c);
        }

        $category->setRelation('questionItems', $itemModels);

        return $category;
    }

    public function test_unconditional_items_are_all_visible(): void
    {
        $category = $this->makeCategoryWithItems([1, 2, 3]);
        $result = $this->evaluator->evaluateCategory($category, []);

        $this->assertSame([1, 2, 3], $result['visible_items']);
        $this->assertSame([], $result['hidden_items']);
    }

    public function test_one_to_many_and_multiple_branches(): void
    {
        // Q1 = Yes -> Q2, Q3; Q1 = No -> Q4
        $category = $this->makeCategoryWithItems(
            [1, 2, 3, 4],
            [
                ['dep' => 2, 'parent' => 1, 'values' => ['Yes']],
                ['dep' => 3, 'parent' => 1, 'values' => ['Yes']],
                ['dep' => 4, 'parent' => 1, 'values' => ['No']],
            ]
        );

        $yesResult = $this->evaluator->evaluateCategory($category, [1 => 'Yes']);
        $this->assertSame([1, 2, 3], $yesResult['visible_items']);
        $this->assertSame([4], $yesResult['hidden_items']);

        $noResult = $this->evaluator->evaluateCategory($category, [1 => 'No']);
        $this->assertSame([1, 4], $noResult['visible_items']);
        $this->assertSame([2, 3], $noResult['hidden_items']);
    }

    public function test_multiple_trigger_values_multi_select_and_others_matching(): void
    {
        $category = $this->makeCategoryWithItems(
            [1, 2, 3],
            [
                ['dep' => 2, 'parent' => 1, 'values' => ['Sometimes', 'Frequently']],
                ['dep' => 3, 'parent' => 1, 'values' => ['Others']],
            ]
        );

        // Multi-select array with Sometimes
        $r1 = $this->evaluator->evaluateCategory($category, [1 => ['Never', 'Sometimes']]);
        $this->assertSame([1, 2], $r1['visible_items']);

        // JSON-encoded multi-select with "Others: Freelance"
        $r2 = $this->evaluator->evaluateCategory($category, [1 => json_encode(['Frequently', 'Others: Freelance'])]);
        $this->assertSame([1, 2, 3], $r2['visible_items']);
    }

    public function test_and_or_and_nested_dnf_evaluation_with_transitive_hiding(): void
    {
        // Q2 depends on Q1 = Yes
        // Q4 depends on (Q1 = Yes AND Q2 = Often) OR (Q3 = Needs support)
        $category = $this->makeCategoryWithItems(
            [1, 2, 3, 4],
            [
                ['dep' => 2, 'parent' => 1, 'group' => 0, 'values' => ['Yes']],
                ['dep' => 4, 'parent' => 1, 'group' => 0, 'values' => ['Yes']],
                ['dep' => 4, 'parent' => 2, 'group' => 0, 'values' => ['Often']],
                ['dep' => 4, 'parent' => 3, 'group' => 1, 'values' => ['Needs support']],
            ]
        );

        // Q1 = Yes, Q2 = Rarely, Q3 = Fine -> Group 0 fails (Q2 != Often), Group 1 fails -> Q4 hidden
        $res1 = $this->evaluator->evaluateCategory($category, [1 => 'Yes', 2 => 'Rarely', 3 => 'Fine']);
        $this->assertSame([1, 2, 3], $res1['visible_items']);
        $this->assertSame([4], $res1['hidden_items']);

        // Q1 = Yes, Q2 = Often, Q3 = Fine -> Group 0 passes -> Q4 visible
        $res2 = $this->evaluator->evaluateCategory($category, [1 => 'Yes', 2 => 'Often', 3 => 'Fine']);
        $this->assertSame([1, 2, 3, 4], $res2['visible_items']);

        // Q1 = No, stale Q2 = Often, Q3 = Fine -> Q2 hidden transitively, Group 0 fails, Group 1 fails -> Q4 hidden
        $res3 = $this->evaluator->evaluateCategory($category, [1 => 'No', 2 => 'Often', 3 => 'Fine']);
        $this->assertSame([1, 3], $res3['visible_items']);
        $this->assertSame([2, 4], $res3['hidden_items']);

        // Q1 = No, Q3 = Needs support -> Group 1 passes -> Q4 visible
        $res4 = $this->evaluator->evaluateCategory($category, [1 => 'No', 3 => 'Needs support']);
        $this->assertSame([1, 3, 4], $res4['visible_items']);
    }

    public function test_effective_response_map_handles_partial_autosave_and_explicit_clears(): void
    {
        $items = new Collection([
            new QuestionItem(['item_number' => 1]),
            new QuestionItem(['item_number' => 2]),
            new QuestionItem(['item_number' => 3]),
        ]);

        // Page 2 autosave omits Q1 (saved as Yes) and submits Q2; Q3 explicitly cleared
        $effective = $this->evaluator->buildEffectiveResponseMap(
            $items,
            savedResponses: [1 => 'Yes', 3 => 'Old answer'],
            submittedResponses: [2 => 'Employer'],
            clearedItemNumbers: [3]
        );

        $this->assertSame([1 => 'Yes', 2 => 'Employer'], $effective);
    }

    public function test_unanswered_parent_does_not_activate_not_in_condition(): void
    {
        $category = $this->makeCategoryWithItems(
            [1, 2],
            [
                ['dep' => 2, 'parent' => 1, 'operator' => 'not_in', 'values' => ['Yes']],
            ]
        );

        // Unanswered parent (null / empty) must NOT activate not_in
        $unanswered = $this->evaluator->evaluateCategory($category, []);
        $this->assertSame([1], $unanswered['visible_items']);
        $this->assertSame([2], $unanswered['hidden_items']);

        // Answered parent with 'No' (not in ['Yes']) DOES activate Q2
        $answeredNo = $this->evaluator->evaluateCategory($category, [1 => 'No']);
        $this->assertSame([1, 2], $answeredNo['visible_items']);

        // Answered parent with 'Yes' hides Q2
        $answeredYes = $this->evaluator->evaluateCategory($category, [1 => 'Yes']);
        $this->assertSame([1], $answeredYes['visible_items']);
    }

    public function test_saved_comma_separated_multi_select_and_comma_containing_options(): void
    {
        $category = new QuestionCategory([
            'id' => 1,
            'name' => 'multi_comma_test',
            'scale_type' => 'multiple_choice_unscored',
        ]);
        $category->id = 1;

        $q1 = new QuestionItem([
            'question_category_id' => 1,
            'item_number' => 1,
            'prompt' => 'Multi-select parent',
            'allow_multiple' => true,
            'options' => ['Option A', 'Yes, definitely', 'Option B'],
        ]);
        $q1->id = 101;
        $q1->setRelation('conditions', collect());

        $q2 = new QuestionItem([
            'question_category_id' => 1,
            'item_number' => 2,
            'prompt' => 'Single-choice parent with comma',
            'allow_multiple' => false,
            'options' => ['Yes, I agree', 'No'],
        ]);
        $q2->id = 102;
        $q2->setRelation('conditions', collect());

        $q3 = new QuestionItem([
            'question_category_id' => 1,
            'item_number' => 3,
            'prompt' => 'Depends on Q1 Option A',
        ]);
        $q3->id = 103;
        $q3->setRelation('conditions', collect([
            new QuestionItemCondition([
                'question_category_id' => 1,
                'dependent_item_id' => 103,
                'parent_item_id' => 101,
                'trigger_values' => ['Option A'],
            ]),
        ]));

        $q4 = new QuestionItem([
            'question_category_id' => 1,
            'item_number' => 4,
            'prompt' => 'Depends on Q1 Yes, definitely',
        ]);
        $q4->id = 104;
        $q4->setRelation('conditions', collect([
            new QuestionItemCondition([
                'question_category_id' => 1,
                'dependent_item_id' => 104,
                'parent_item_id' => 101,
                'trigger_values' => ['Yes, definitely'],
            ]),
        ]));

        $q5 = new QuestionItem([
            'question_category_id' => 1,
            'item_number' => 5,
            'prompt' => 'Depends on Q2 Yes, I agree',
        ]);
        $q5->id = 105;
        $q5->setRelation('conditions', collect([
            new QuestionItemCondition([
                'question_category_id' => 1,
                'dependent_item_id' => 105,
                'parent_item_id' => 102,
                'trigger_values' => ['Yes, I agree'],
            ]),
        ]));

        $category->setRelation('questionItems', collect([$q1, $q2, $q3, $q4, $q5]));

        $res = $this->evaluator->evaluateCategory($category, [
            1 => 'Yes, definitely, Option A',
            2 => 'Yes, I agree',
        ]);

        $this->assertSame([1, 2, 3, 4, 5], $res['visible_items']);
    }
}
