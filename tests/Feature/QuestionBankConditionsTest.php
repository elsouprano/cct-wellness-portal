<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AssessmentSchedule;
use App\Models\QuestionCategory;
use App\Models\QuestionItem;
use App\Models\QuestionItemCondition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuestionBankConditionsTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $ay;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ay = AcademicYear::create([
            'label' => '2026-2027',
            'is_current' => true,
        ]);

        $this->admin = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_create_and_edit_views_render_conditional_question_controls(): void
    {
        $createResponse = $this->actingAs($this->admin)
            ->get(route('question-bank.create'));

        $createResponse->assertOk();
        $createResponse->assertSee('x-model="item.isConditional"', false);
        $createResponse->assertSee("condition_groups", false);
        $createResponse->assertSee('Add OR Condition Group', false);
        $createResponse->assertSee('Add AND Condition', false);
        $createResponse->assertSee('x-effect="$nextTick(() => { $el.value = String(rule.parent_item_number ?? \'\'); })"', false);
        $createResponse->assertSee(':selected="String(parent.item_number) === String(rule.parent_item_number)"', false);

        $category = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'cond_ui_test',
            'display_name' => 'Conditional UI Test',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes', 'No'],
        ]);

        $q1 = QuestionItem::create(['question_category_id' => $category->id, 'item_number' => 1, 'prompt' => 'Parent Q1']);
        $q2 = QuestionItem::create(['question_category_id' => $category->id, 'item_number' => 2, 'prompt' => 'Dependent Q2']);
        QuestionItemCondition::create([
            'question_category_id' => $category->id,
            'dependent_item_id' => $q2->id,
            'parent_item_id' => $q1->id,
            'group_index' => 0,
            'trigger_values' => ['Yes'],
        ]);

        $editResponse = $this->actingAs($this->admin)
            ->get(route('question-bank.edit', $category));

        $editResponse->assertOk();
        $editResponse->assertSee('x-model="item.isConditional"', false);
        $editResponse->assertSee('Unchecking this will remove existing conditions and make this question always visible to students.', false);
        $editResponse->assertSee('"trigger_values":["Yes"]', false);
        $editResponse->assertSee('x-effect="$nextTick(() => { $el.value = String(rule.parent_item_number ?? \'\'); })"', false);
        $editResponse->assertSee(':selected="String(parent.item_number) === String(rule.parent_item_number)"', false);
    }

    public function test_can_create_edit_and_remove_nested_and_or_conditions(): void
    {
        // Create with Q1 -> Q2 (Yes) & Q3 (Yes), Q4 -> (Q1=Yes AND Q3=Often) OR (Q2=Retail)
        $this->actingAs($this->admin)
            ->post(route('question-bank.store'), [
                'name' => 'nested_branch_cat',
                'display_name' => 'Nested Branch Category',
                'year_level' => '1st',
                'year_levels' => ['1st'],
                'display_order' => 1,
                'scale_type' => 'multiple_choice_unscored',
                'default_options' => "Yes\nNo",
                'items' => [
                    ['item_number' => 1, 'prompt' => 'Has job?', 'options' => '', 'is_conditional' => '0'],
                    [
                        'item_number' => 2,
                        'prompt' => 'Employer?',
                        'options' => "Retail\nBPO",
                        'is_conditional' => '1',
                        'condition_groups' => [
                            ['rules' => [['parent_item_number' => 1, 'trigger_values' => ['Yes']]]],
                        ],
                    ],
                    [
                        'item_number' => 3,
                        'prompt' => 'Work frequency?',
                        'options' => "Sometimes\nOften",
                        'is_conditional' => '1',
                        'condition_groups' => [
                            ['rules' => [['parent_item_number' => 1, 'trigger_values' => ['Yes']]]],
                        ],
                    ],
                    [
                        'item_number' => 4,
                        'prompt' => 'Need support?',
                        'options' => '',
                        'is_conditional' => '1',
                        'condition_groups' => [
                            [
                                'rules' => [
                                    ['parent_item_number' => 1, 'trigger_values' => ['Yes']],
                                    ['parent_item_number' => 3, 'trigger_values' => ['Often']],
                                ],
                            ],
                            [
                                'rules' => [
                                    ['parent_item_number' => 2, 'trigger_values' => ['Retail']],
                                ],
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('question-bank.index'));

        $category = QuestionCategory::where('name', 'nested_branch_cat')->firstOrFail();
        $q1 = $category->questionItems()->where('item_number', 1)->firstOrFail();
        $q2 = $category->questionItems()->where('item_number', 2)->firstOrFail();
        $q3 = $category->questionItems()->where('item_number', 3)->firstOrFail();
        $q4 = $category->questionItems()->where('item_number', 4)->firstOrFail();

        $this->assertDatabaseHas('question_item_conditions', [
            'dependent_item_id' => $q2->id,
            'parent_item_id' => $q1->id,
            'group_index' => 0,
        ]);
        $this->assertSame(3, $q4->conditions()->count());
        $this->assertDatabaseHas('question_item_conditions', [
            'dependent_item_id' => $q4->id,
            'parent_item_id' => $q3->id,
            'group_index' => 0,
        ]);
        $this->assertDatabaseHas('question_item_conditions', [
            'dependent_item_id' => $q4->id,
            'parent_item_id' => $q2->id,
            'group_index' => 1,
        ]);

        // Edit: explicitly uncheck Q4's is_conditional -> Q4's conditions removed, Q2/Q3 preserved
        $this->actingAs($this->admin)
            ->put(route('question-bank.update', $category), [
                'name' => 'nested_branch_cat',
                'display_name' => 'Nested Branch Category',
                'year_level' => '1st',
                'year_levels' => ['1st'],
                'display_order' => 1,
                'scale_type' => 'multiple_choice_unscored',
                'default_options' => "Yes\nNo",
                'items' => [
                    ['id' => $q1->id, 'item_number' => 1, 'prompt' => 'Has job?', 'options' => '', 'is_conditional' => '0'],
                    [
                        'id' => $q2->id,
                        'item_number' => 2,
                        'prompt' => 'Employer?',
                        'options' => "Retail\nBPO",
                        'is_conditional' => '1',
                        'condition_groups' => [
                            ['rules' => [['parent_item_number' => 1, 'trigger_values' => ['Yes']]]],
                        ],
                    ],
                    [
                        'id' => $q3->id,
                        'item_number' => 3,
                        'prompt' => 'Work frequency?',
                        'options' => "Sometimes\nOften",
                        'is_conditional' => '1',
                        'condition_groups' => [
                            ['rules' => [['parent_item_number' => 1, 'trigger_values' => ['Yes']]]],
                        ],
                    ],
                    ['id' => $q4->id, 'item_number' => 4, 'prompt' => 'Need support?', 'options' => '', 'is_conditional' => '0'],
                ],
            ])
            ->assertRedirect(route('question-bank.index'));

        $this->assertSame(0, $q4->conditions()->count());
        $this->assertSame(1, $q2->conditions()->count());
        $this->assertSame(1, $q3->conditions()->count());
    }

    public function test_rejects_self_reference_backward_ordering_invalid_parent_and_invalid_trigger_values(): void
    {
        $basePayload = [
            'name' => 'invalid_cond_cat',
            'year_level' => '1st',
            'year_levels' => ['1st'],
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => "Yes\nNo",
        ];

        // 1. Self-reference
        $this->actingAs($this->admin)
            ->post(route('question-bank.store'), array_merge($basePayload, [
                'items' => [
                    [
                        'item_number' => 1,
                        'prompt' => 'Q1',
                        'is_conditional' => '1',
                        'condition_groups' => [['rules' => [['parent_item_number' => 1, 'trigger_values' => ['Yes']]]]],
                    ],
                ],
            ]))
            ->assertSessionHasErrors(['items.0.condition_groups.0.rules.0.parent_item_number']);

        // 2. Forward reference / backward ordering (Q1 depends on Q2)
        $this->actingAs($this->admin)
            ->post(route('question-bank.store'), array_merge($basePayload, [
                'items' => [
                    [
                        'item_number' => 1,
                        'prompt' => 'Q1',
                        'is_conditional' => '1',
                        'condition_groups' => [['rules' => [['parent_item_number' => 2, 'trigger_values' => ['Yes']]]]],
                    ],
                    ['item_number' => 2, 'prompt' => 'Q2', 'is_conditional' => '0'],
                ],
            ]))
            ->assertSessionHasErrors(['items.0.condition_groups.0.rules.0.parent_item_number']);

        // 3. Non-existent / cross-category parent (Q99)
        $this->actingAs($this->admin)
            ->post(route('question-bank.store'), array_merge($basePayload, [
                'items' => [
                    ['item_number' => 1, 'prompt' => 'Q1', 'is_conditional' => '0'],
                    [
                        'item_number' => 2,
                        'prompt' => 'Q2',
                        'is_conditional' => '1',
                        'condition_groups' => [['rules' => [['parent_item_number' => 99, 'trigger_values' => ['Yes']]]]],
                    ],
                ],
            ]))
            ->assertSessionHasErrors(['items.1.condition_groups.0.rules.0.parent_item_number']);

        // 4. Invalid trigger value ('Maybe' not in parent options)
        $this->actingAs($this->admin)
            ->post(route('question-bank.store'), array_merge($basePayload, [
                'items' => [
                    ['item_number' => 1, 'prompt' => 'Q1', 'is_conditional' => '0'],
                    [
                        'item_number' => 2,
                        'prompt' => 'Q2',
                        'is_conditional' => '1',
                        'condition_groups' => [['rules' => [['parent_item_number' => 1, 'trigger_values' => ['Maybe']]]]],
                    ],
                ],
            ]))
            ->assertSessionHasErrors(['items.1.condition_groups.0.rules.0.trigger_values']);
    }

    public function test_reordering_or_changing_parent_options_that_invalidate_dependents_is_rejected(): void
    {
        $category = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'reorder_opt_cat',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes', 'No'],
        ]);

        $q1 = QuestionItem::create(['question_category_id' => $category->id, 'item_number' => 1, 'prompt' => 'Parent']);
        $q2 = QuestionItem::create(['question_category_id' => $category->id, 'item_number' => 2, 'prompt' => 'Dependent']);
        QuestionItemCondition::create([
            'question_category_id' => $category->id,
            'dependent_item_id' => $q2->id,
            'parent_item_id' => $q1->id,
            'trigger_values' => ['Yes'],
        ]);

        // Removing 'Yes' from default_options without updating Q2's trigger_values is rejected
        $this->actingAs($this->admin)
            ->put(route('question-bank.update', $category), [
                'name' => 'reorder_opt_cat',
                'year_level' => '1st',
                'year_levels' => ['1st'],
                'display_order' => 1,
                'scale_type' => 'multiple_choice_unscored',
                'default_options' => "Always\nNever",
                'items' => [
                    ['id' => $q1->id, 'item_number' => 1, 'prompt' => 'Parent', 'options' => '', 'is_conditional' => '0'],
                    [
                        'id' => $q2->id,
                        'item_number' => 2,
                        'prompt' => 'Dependent',
                        'options' => '',
                        'is_conditional' => '1',
                        'condition_groups' => [['rules' => [['parent_item_number' => 1, 'trigger_values' => ['Yes']]]]],
                    ],
                ],
            ])
            ->assertSessionHasErrors(['items.1.condition_groups.0.rules.0.trigger_values']);

        // Swapping item_numbers (Q1 -> 2, Q2 -> 1) while Q2 depends on Q1 (#2) is rejected
        $this->actingAs($this->admin)
            ->put(route('question-bank.update', $category), [
                'name' => 'reorder_opt_cat',
                'year_level' => '1st',
                'year_levels' => ['1st'],
                'display_order' => 1,
                'scale_type' => 'multiple_choice_unscored',
                'default_options' => "Yes\nNo",
                'items' => [
                    ['id' => $q1->id, 'item_number' => 2, 'prompt' => 'Parent', 'options' => '', 'is_conditional' => '0'],
                    [
                        'id' => $q2->id,
                        'item_number' => 1,
                        'prompt' => 'Dependent',
                        'options' => '',
                        'is_conditional' => '1',
                        'condition_groups' => [['rules' => [['parent_item_number' => 2, 'trigger_values' => ['Yes']]]]],
                    ],
                ],
            ])
            ->assertSessionHasErrors(['items.1.condition_groups.0.rules.0.parent_item_number']);
    }

    public function test_locked_category_rejects_condition_changes(): void
    {
        AssessmentSchedule::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'open_date' => now()->subDay()->toDateString(),
            'open_time' => '00:00:00',
            'close_date' => now()->addDays(5)->toDateString(),
            'close_time' => '23:59:59',
        ]);

        $category = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'locked_cond_cat',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes', 'No'],
        ]);

        $q1 = QuestionItem::create(['question_category_id' => $category->id, 'item_number' => 1, 'prompt' => 'Parent']);
        $q2 = QuestionItem::create(['question_category_id' => $category->id, 'item_number' => 2, 'prompt' => 'Dependent']);

        $this->actingAs($this->admin)
            ->put(route('question-bank.update', $category), [
                'name' => 'locked_cond_cat',
                'year_level' => '1st',
                'year_levels' => ['1st'],
                'display_order' => 1,
                'scale_type' => 'multiple_choice_unscored',
                'default_options' => "Yes\nNo",
                'items' => [
                    ['id' => $q1->id, 'item_number' => 1, 'prompt' => 'Parent', 'is_conditional' => '0'],
                    [
                        'id' => $q2->id,
                        'item_number' => 2,
                        'prompt' => 'Dependent',
                        'is_conditional' => '1',
                        'condition_groups' => [['rules' => [['parent_item_number' => 1, 'trigger_values' => ['Yes']]]]],
                    ],
                ],
            ])
            ->assertStatus(403);

        $this->assertSame(0, QuestionItemCondition::count());
    }

    public function test_create_validation_redirect_preserves_unconditional_state_and_disables_inactive_inputs(): void
    {
        $response = $this->actingAs($this->admin)
            ->from(route('question-bank.create'))
            ->followingRedirects()
            ->post(route('question-bank.store'), [
                'name' => '', // triggers validation error
                'year_level' => '1st',
                'year_levels' => ['1st'],
                'display_order' => 1,
                'scale_type' => 'multiple_choice_unscored',
                'default_options' => "Yes\nNo",
                'items' => [
                    [
                        'item_number' => 1,
                        'prompt' => 'Ordinary Q1',
                        'is_conditional' => '0',
                        'condition_groups' => [['rules' => [['parent_item_number' => '']]]],
                    ],
                    [
                        'item_number' => 2,
                        'prompt' => 'Ordinary Q2',
                        'is_conditional' => '0',
                        'condition_groups' => [['rules' => [['parent_item_number' => '']]]],
                    ],
                ],
            ]);

        $response->assertOk();
        $response->assertSee(':disabled="!item.isConditional"', false);
        $response->assertSee('Number(item.is_conditional) === 1 || item.is_conditional === true', false);
        $response->assertDontSee('|| normalizedGroups.length > 0', false);
        $response->assertSee('"is_conditional":"0"', false);

        // Correcting the validation error and saving creates unconditional items with 0 conditions
        $this->actingAs($this->admin)
            ->post(route('question-bank.store'), [
                'name' => 'recovered_create_cat',
                'year_level' => '1st',
                'year_levels' => ['1st'],
                'display_order' => 1,
                'scale_type' => 'multiple_choice_unscored',
                'default_options' => "Yes\nNo",
                'items' => [
                    ['item_number' => 1, 'prompt' => 'Ordinary Q1', 'is_conditional' => '0'],
                    ['item_number' => 2, 'prompt' => 'Ordinary Q2', 'is_conditional' => '0'],
                ],
            ])
            ->assertRedirect(route('question-bank.index'));

        $this->assertSame(0, QuestionItemCondition::count());
    }

    public function test_edit_mixed_category_and_validation_redirect_preserve_unconditional_conditional_and_custom_options(): void
    {
        $category = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'mixed_coexist_cat',
            'display_name' => 'Mixed Coexist Category',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes', 'No'],
        ]);

        $q1 = QuestionItem::create(['question_category_id' => $category->id, 'item_number' => 1, 'prompt' => 'Ordinary Q1']);
        $q2 = QuestionItem::create(['question_category_id' => $category->id, 'item_number' => 2, 'prompt' => 'Ordinary Q2']);
        $q3 = QuestionItem::create(['question_category_id' => $category->id, 'item_number' => 3, 'prompt' => 'Conditional Q3']);
        $q4 = QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => 4,
            'prompt' => 'Custom Options Q4',
            'options' => ['Custom A', 'Custom B'],
        ]);

        QuestionItemCondition::create([
            'question_category_id' => $category->id,
            'dependent_item_id' => $q3->id,
            'parent_item_id' => $q1->id,
            'group_index' => 0,
            'trigger_values' => ['Yes'],
        ]);

        // Initial Edit load preserves all states
        $initialEdit = $this->actingAs($this->admin)->get(route('question-bank.edit', $category));
        $initialEdit->assertOk();
        $initialEdit->assertSee(':disabled="!item.isConditional || isLocked"', false);
        $initialEdit->assertSee('"trigger_values":["Yes"]', false);
        $initialEdit->assertSee('"options":["Custom A","Custom B"]', false);

        // Trigger validation failure (Q4 invalid 1-line custom option) while Q1/Q2 submit empty placeholder condition_groups
        $failedEdit = $this->actingAs($this->admin)
            ->from(route('question-bank.edit', $category))
            ->followingRedirects()
            ->put(route('question-bank.update', $category), [
                'name' => 'mixed_coexist_cat',
                'year_level' => '1st',
                'year_levels' => ['1st'],
                'display_order' => 1,
                'scale_type' => 'multiple_choice_unscored',
                'default_options' => "Yes\nNo",
                'items' => [
                    [
                        'id' => $q1->id,
                        'item_number' => 1,
                        'prompt' => 'Ordinary Q1',
                        'options' => '',
                        'is_conditional' => '0',
                        'condition_groups' => [['rules' => [['parent_item_number' => '']]]],
                    ],
                    [
                        'id' => $q2->id,
                        'item_number' => 2,
                        'prompt' => 'Ordinary Q2',
                        'options' => '',
                        'is_conditional' => '0',
                        'condition_groups' => [['rules' => [['parent_item_number' => '']]]],
                    ],
                    [
                        'id' => $q3->id,
                        'item_number' => 3,
                        'prompt' => 'Conditional Q3',
                        'options' => '',
                        'is_conditional' => '1',
                        'condition_groups' => [['rules' => [['parent_item_number' => 1, 'trigger_values' => ['Yes']]]]],
                    ],
                    [
                        'id' => $q4->id,
                        'item_number' => 4,
                        'prompt' => 'Custom Options Q4',
                        'options' => 'Only One Option', // triggers validation failure
                        'is_conditional' => '0',
                        'condition_groups' => [['rules' => [['parent_item_number' => '']]]],
                    ],
                ],
            ]);

        $failedEdit->assertOk();
        $failedEdit->assertSee('Number(item.is_conditional) === 1 || item.is_conditional === true', false);
        $failedEdit->assertDontSee('|| normalizedGroups.length > 0', false);
        $failedEdit->assertSee('"is_conditional":"0"', false);
        $failedEdit->assertSee('"is_conditional":"1"', false);

        // Fix Q4 custom options and add Q5 conditional on Q1=No -> saves cleanly without changing Q1/Q2
        $this->actingAs($this->admin)
            ->put(route('question-bank.update', $category), [
                'name' => 'mixed_coexist_cat',
                'year_level' => '1st',
                'year_levels' => ['1st'],
                'display_order' => 1,
                'scale_type' => 'multiple_choice_unscored',
                'default_options' => "Yes\nNo",
                'items' => [
                    ['id' => $q1->id, 'item_number' => 1, 'prompt' => 'Ordinary Q1', 'options' => '', 'is_conditional' => '0'],
                    ['id' => $q2->id, 'item_number' => 2, 'prompt' => 'Ordinary Q2', 'options' => '', 'is_conditional' => '0'],
                    [
                        'id' => $q3->id,
                        'item_number' => 3,
                        'prompt' => 'Conditional Q3',
                        'options' => '',
                        'is_conditional' => '1',
                        'condition_groups' => [['rules' => [['parent_item_number' => 1, 'trigger_values' => ['Yes']]]]],
                    ],
                    ['id' => $q4->id, 'item_number' => 4, 'prompt' => 'Custom Options Q4', 'options' => "Custom A\nCustom B", 'is_conditional' => '0'],
                    [
                        'item_number' => 5,
                        'prompt' => 'New Conditional Q5',
                        'options' => '',
                        'is_conditional' => '1',
                        'condition_groups' => [['rules' => [['parent_item_number' => 1, 'trigger_values' => ['No']]]]],
                    ],
                ],
            ])
            ->assertRedirect(route('question-bank.index'));

        $this->assertSame(0, $q1->conditions()->count());
        $this->assertSame(0, $q2->conditions()->count());
        $this->assertSame(1, $q3->conditions()->count());
        $this->assertSame(0, $q4->conditions()->count());
        $this->assertSame(['Custom A', 'Custom B'], $q4->fresh()->options);
        $q5 = $category->questionItems()->where('item_number', 5)->firstOrFail();
        $this->assertSame(1, $q5->conditions()->count());
    }
}
