<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AssessmentSchedule;
use App\Models\Department;
use App\Models\InventorySubmission;
use App\Models\Program;
use App\Models\QuestionCategory;
use App\Models\QuestionItem;
use App\Models\StudentInformationSheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuestionBankCustomOptionsTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $ay;

    private Department $dept;

    private Program $program;

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ay = AcademicYear::create([
            'label' => '2026-2027',
            'is_current' => true,
        ]);

        $this->dept = Department::create([
            'name' => 'School of Computer Studies',
            'abbreviation' => 'SCS',
        ]);

        $this->program = Program::create([
            'department_id' => $this->dept->id,
            'name' => 'Bachelor of Science in Information Technology',
            'code' => 'BSIT',
        ]);

        $this->admin = User::factory()->create([
            'role' => 'system_admin',
            'department_id' => $this->dept->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->student = User::factory()->create([
            'role' => 'student',
            'department_id' => $this->dept->id,
            'program_id' => $this->program->id,
            'program' => 'BSIT',
            'year_level' => '1st',
            'inventory_year_level' => '1st',
            'section' => '1-1',
            'year_level_confirmed' => true,
            'needs_section_confirmation' => false,
            'confirmed_academic_year_id' => $this->ay->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_category_creation_and_editing_preserve_inherited_null_and_custom_options(): void
    {
        // Create category with default_options and mixed items (item 1 inherits, item 2 has custom options)
        $this->actingAs($this->admin)
            ->post(route('question-bank.store'), [
                'name' => 'mixed_profile',
                'display_name' => 'Mixed Profile Battery',
                'year_level' => '1st',
                'year_levels' => ['1st'],
                'display_order' => 1,
                'instructions' => 'Answer each question.',
                'scale_type' => 'multiple_choice_unscored',
                'default_options' => "Never\nSometimes\nAlways",
                'items' => [
                    ['item_number' => 1, 'prompt' => 'Inherited item prompt', 'options' => ''],
                    ['item_number' => 2, 'prompt' => 'Custom item prompt', 'options' => "Yes\nNo"],
                ],
            ])
            ->assertRedirect(route('question-bank.index'));

        $category = QuestionCategory::where('name', 'mixed_profile')->firstOrFail();
        $this->assertSame(['Never', 'Sometimes', 'Always'], $category->default_options);

        $item1 = $category->questionItems()->where('item_number', 1)->firstOrFail();
        $item2 = $category->questionItems()->where('item_number', 2)->firstOrFail();

        // Inherited item stores NULL in DB and resolves category defaults via effectiveOptions()
        $this->assertNull($item1->options);
        $this->assertSame(['Never', 'Sometimes', 'Always'], $item1->effectiveOptions($category));

        // Custom item stores its own options and overrides defaults
        $this->assertSame(['Yes', 'No'], $item2->options);
        $this->assertSame(['Yes', 'No'], $item2->effectiveOptions($category));

        // Editing category default_options preserves item 2's custom options and updates item 1's inherited options
        $this->actingAs($this->admin)
            ->put(route('question-bank.update', $category), [
                'name' => 'mixed_profile',
                'display_name' => 'Mixed Profile Battery',
                'year_level' => '1st',
                'year_levels' => ['1st'],
                'display_order' => 1,
                'instructions' => 'Answer each question.',
                'scale_type' => 'multiple_choice_unscored',
                'default_options' => "Rarely\nOften",
                'items' => [
                    ['id' => $item1->id, 'item_number' => 1, 'prompt' => 'Inherited item prompt', 'options' => ''],
                    ['id' => $item2->id, 'item_number' => 2, 'prompt' => 'Custom item prompt', 'options' => "Yes\nNo"],
                ],
            ])
            ->assertRedirect(route('question-bank.index'));

        $category->refresh();
        $item1->refresh();
        $item2->refresh();

        $this->assertSame(['Rarely', 'Often'], $category->default_options);
        $this->assertNull($item1->options);
        $this->assertSame(['Rarely', 'Often'], $item1->effectiveOptions($category));
        $this->assertSame(['Yes', 'No'], $item2->options);
        $this->assertSame(['Yes', 'No'], $item2->effectiveOptions($category));
    }

    public function test_rejects_fewer_than_two_valid_or_duplicate_options_on_category_and_item_crud(): void
    {
        // Category store rejects 1-option default_options and duplicate item options
        $this->actingAs($this->admin)
            ->from(route('question-bank.create'))
            ->post(route('question-bank.store'), [
                'name' => 'invalid_opts',
                'year_level' => '1st',
                'display_order' => 1,
                'scale_type' => 'multiple_choice_unscored',
                'default_options' => 'OnlyOneOption',
                'items' => [
                    ['item_number' => 1, 'prompt' => 'Q1', 'options' => "Same\nsame"],
                ],
            ])
            ->assertSessionHasErrors(['default_options', 'items.0.options']);

        // Category with NO default_options requires custom options on storeItem/updateItem
        $noDefaultCat = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'no_defaults_cat',
            'display_order' => 2,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => null,
        ]);

        $existingItem = QuestionItem::create([
            'question_category_id' => $noDefaultCat->id,
            'item_number' => 1,
            'prompt' => 'Existing custom item',
            'options' => ['Alpha', 'Beta'],
        ]);

        $this->actingAs($this->admin)
            ->post(route('question-bank.items.store', $noDefaultCat), [
                'prompt' => 'Blank options item',
                'options' => '',
            ])
            ->assertSessionHasErrors('options');

        $this->actingAs($this->admin)
            ->put(route('question-bank.items.update', [$noDefaultCat, $existingItem]), [
                'prompt' => 'Existing custom item',
                'options' => 'SingleOnly',
            ])
            ->assertSessionHasErrors('options');
    }

    public function test_converting_category_to_numeric_scale_clears_stale_item_options(): void
    {
        $category = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'convertible_cat',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Low', 'High'],
        ]);

        $item = QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => 1,
            'prompt' => 'Convertible prompt',
            'options' => ['Custom A', 'Custom B'],
        ]);

        $this->actingAs($this->admin)
            ->put(route('question-bank.update', $category), [
                'name' => 'convertible_cat',
                'year_level' => '1st',
                'year_levels' => ['1st'],
                'display_order' => 1,
                'scale_type' => 'numeric_scale',
                'scale_min' => 0,
                'scale_max' => 3,
                'items' => [
                    ['id' => $item->id, 'item_number' => 1, 'prompt' => 'Convertible prompt', 'options' => "Custom A\nCustom B"],
                ],
            ])
            ->assertRedirect(route('question-bank.index'));

        $category->refresh();
        $item->refresh();

        $this->assertSame('numeric_scale', $category->scale_type);
        $this->assertNull($category->default_options);
        $this->assertNull($item->options);
    }

    public function test_student_inventory_renders_validates_multi_select_and_others_and_preserves_sis(): void
    {
        AssessmentSchedule::create([
            'academic_year_id' => $this->ay->id,
            'program_id' => $this->program->id,
            'year_level' => '1st',
            'open_date' => now()->subDay()->toDateString(),
            'close_date' => now()->addDays(7)->toDateString(),
            'open_time' => '00:00:00',
            'close_time' => '23:59:59',
        ]);

        $category = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'student_habits',
            'display_name' => 'Student Habits',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Never', 'Always'],
            'allow_multiple' => false,
        ]);

        $inheritedItem = QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => 1,
            'prompt' => 'Do you review notes daily?',
            'options' => null,
            'is_required' => true,
        ]);

        $customMultiItem = QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => 2,
            'prompt' => 'Preferred study tools?',
            'options' => ['Flashcards', 'Videos', 'Others'],
            'allow_multiple' => true,
            'is_required' => true,
        ]);

        // Student inventory form renders both inherited and custom options
        $formRes = $this->actingAs($this->student)->get(route('inventory.index'));
        $formRes->assertOk();
        $formRes->assertSee('Do you review notes daily?');
        $formRes->assertSee('Never');
        $formRes->assertSee('Always');
        $formRes->assertSee('Preferred study tools?');
        $formRes->assertSee('Flashcards');
        $formRes->assertSee('Others');

        // Submitting an option not in item 1's inherited options fails validation
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'student_habits',
                'responses' => [
                    'student_habits' => [
                        1 => 'Flashcards',
                        2 => ['Flashcards'],
                    ],
                ],
            ])
            ->assertStatus(422);

        // Validating with inherited option on item 1 and multi-select + Others: on item 2 succeeds
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'student_habits',
                'responses' => [
                    'student_habits' => [
                        1 => 'Always',
                        2 => ['Flashcards', 'Others: Mind Maps'],
                    ],
                ],
                'timings' => [
                    'student_habits' => [
                        1 => 1500,
                        2 => 1800,
                    ],
                ],
            ])
            ->assertOk();

        // Full submission including Student Information Sheet preserves SIS and normalizes multi-select
        $this->actingAs($this->student)
            ->postJson(route('inventory.store'), [
                'consent_checkbox' => '1',
                'signature_type' => 'typed',
                'signature_data' => $this->student->first_name . ' ' . $this->student->last_name,
                'sis' => [
                    'nickname' => 'Juan',
                    'religion' => 'Roman Catholic',
                    'birth_order' => '1',
                    'civil_status' => 'Single',
                    'living_with' => ['Parents'],
                    'is_working_student' => 'No',
                    'is_scholar' => 'No',
                    'has_disability' => 'No',
                    'has_chronic_illness' => 'No',
                    'father_living' => 'Yes',
                    'mother_living' => 'Yes',
                    'parents_marital_status' => 'Married and living together',
                    'father_name' => 'Jose Cruz',
                    'mother_name' => 'Ana Cruz',
                    'guardian_name' => 'Jose Cruz',
                    'guardian_relationship' => 'Father',
                    'guardian_contact' => '09171234567',
                    'emergency_contact_name' => 'Jose Cruz',
                    'emergency_contact_relationship' => 'Father',
                    'emergency_contact_number' => '09171234567',
                ],
                'responses' => [
                    'student_habits' => [
                        1 => 'Always',
                        2 => ['Flashcards', 'Others: Mind Maps'],
                    ],
                ],
                'timings' => [
                    'student_habits' => [
                        1 => 1500,
                        2 => 1800,
                    ],
                ],
            ])
            ->assertOk();

        $submission = InventorySubmission::where('user_id', $this->student->id)->firstOrFail();
        $this->assertNotNull($submission->submitted_at);
        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'category' => 'student_habits',
            'item_number' => 1,
            'response_value' => 'Always',
        ]);
        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'category' => 'student_habits',
            'item_number' => 2,
            'response_value' => 'Flashcards, Others: Mind Maps',
        ]);
        // Student Profile (StudentInformationSheet) conditional rules remain intact and unaffected
        $sisRules = \App\Support\StudentInformationSheetSchema::validationRules($this->student);
        $this->assertArrayHasKey('sis.nickname', $sisRules);
        $this->assertArrayHasKey('sis.civil_status', $sisRules);
    }

    public function test_learning_style_scoring_uses_effective_options_and_preserves_order(): void
    {
        $category = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'learning_style',
            'display_name' => 'Learning Style',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['See charts', 'Hear lectures', 'Hands-on lab'],
        ]);

        // Item 1 inherits category default_options; Item 2 uses custom 3-option order
        $item1 = QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => 1,
            'prompt' => 'In class I prefer to:',
            'options' => null,
        ]);

        $item2 = QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => 2,
            'prompt' => 'When studying I prefer to:',
            'options' => ['Read diagrams', 'Discuss aloud', 'Build models'],
        ]);

        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => $this->ay->label,
            'year_level' => '1st',
            'started_at' => now()->subMinutes(3),
            'submitted_at' => now(),
        ]);

        \App\Models\InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'learning_style',
            'item_number' => 1,
            'response_value' => 'See charts', // index 0 -> Visual
        ]);
        \App\Models\InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'learning_style',
            'item_number' => 2,
            'response_value' => 'Build models', // index 2 -> Kinesthetic
        ]);

        app(\App\Services\InventoryScoringService::class)->computeScores($submission);

        $this->assertDatabaseHas('inventory_scores', [
            'inventory_submission_id' => $submission->id,
            'category_name' => 'learning_style',
            'subscale_name' => 'Visual',
            'raw_score' => 1,
        ]);
        $this->assertDatabaseHas('inventory_scores', [
            'inventory_submission_id' => $submission->id,
            'category_name' => 'learning_style',
            'subscale_name' => 'Kinesthetic',
            'raw_score' => 1,
        ]);
    }

    public function test_create_and_edit_views_render_per_question_custom_options_controls_and_populate_existing_options(): void
    {
        $createResponse = $this->actingAs($this->admin)
            ->get(route('question-bank.create'));

        $createResponse->assertOk();
        $createResponse->assertSee('x-show="item.response_type === \'multiple_choice\' || item.response_type === \'multiple_select\' || (scaleType === \'multiple_choice_unscored\' && item.response_type === \'default\')"', false);
        $createResponse->assertSee('x-model="item.useCustomOptions"', false);
        $createResponse->assertSee('x-model="item.options"', false);
        $createResponse->assertSee(':name="\'items[\'+index+\'][options]\'"', false);
        $createResponse->assertSee('if (!item.useCustomOptions) { item.options = \'\'; }', false);

        $category = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'ui_custom_opts',
            'display_name' => 'UI Custom Options',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Always', 'Never'],
        ]);

        QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => 1,
            'prompt' => 'Inherited item',
            'options' => null,
        ]);

        QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => 2,
            'prompt' => 'Custom item',
            'options' => ['Yes', 'No'],
        ]);

        $editResponse = $this->actingAs($this->admin)
            ->get(route('question-bank.edit', $category));

        $editResponse->assertOk();
        $editResponse->assertSee('x-show="item.response_type === \'multiple_choice\' || item.response_type === \'multiple_select\' || (scaleType === \'multiple_choice_unscored\' && item.response_type === \'default\')"', false);
        $editResponse->assertSee('x-model="item.useCustomOptions"', false);
        $editResponse->assertSee('x-model="item.options"', false);
        $editResponse->assertSee(':name="\'items[\'+index+\'][options]\'"', false);
        $editResponse->assertSee(':disabled="isLocked"', false);
        $editResponse->assertSee(':readonly="isLocked"', false);
        $editResponse->assertSee('if (!item.useCustomOptions && !isLocked) { item.options = \'\'; }', false);
        $editResponse->assertSee('isLocked: false', false);
        $editResponse->assertSee('"options":["Yes","No"]', false);
        $editResponse->assertSee('"options":null', false);
    }

    public function test_disabling_custom_options_on_update_clears_item_options_and_inherits_defaults(): void
    {
        $category = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'toggle_custom_opts',
            'display_name' => 'Toggle Custom Options',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Opt 1', 'Opt 2'],
        ]);

        $item1 = QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => 1,
            'prompt' => 'Previously custom item',
            'options' => ['Custom 1', 'Custom 2'],
        ]);

        $item2 = QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => 2,
            'prompt' => 'Kept custom item',
            'options' => ['A', 'B'],
        ]);

        // Unchecking custom options clears item.options to '' on submit
        $this->actingAs($this->admin)
            ->put(route('question-bank.update', $category), [
                'name' => 'toggle_custom_opts',
                'display_name' => 'Toggle Custom Options',
                'year_level' => '1st',
                'year_levels' => ['1st'],
                'display_order' => 1,
                'instructions' => 'Answer.',
                'scale_type' => 'multiple_choice_unscored',
                'default_options' => "Opt 1\nOpt 2",
                'items' => [
                    ['id' => $item1->id, 'item_number' => 1, 'prompt' => 'Previously custom item', 'options' => ''],
                    ['id' => $item2->id, 'item_number' => 2, 'prompt' => 'Kept custom item', 'options' => "A\nB"],
                ],
            ])
            ->assertRedirect(route('question-bank.index'));

        $item1->refresh();
        $item2->refresh();

        $this->assertNull($item1->options);
        $this->assertSame(['Opt 1', 'Opt 2'], $item1->effectiveOptions());
        $this->assertSame(['A', 'B'], $item2->options);
        $this->assertSame(['A', 'B'], $item2->effectiveOptions());

        // Editing category default_options does not overwrite item 2's custom options
        $this->actingAs($this->admin)
            ->put(route('question-bank.update', $category), [
                'name' => 'toggle_custom_opts',
                'display_name' => 'Toggle Custom Options',
                'year_level' => '1st',
                'year_levels' => ['1st'],
                'display_order' => 1,
                'instructions' => 'Answer.',
                'scale_type' => 'multiple_choice_unscored',
                'default_options' => "Updated 1\nUpdated 2",
                'items' => [
                    ['id' => $item1->id, 'item_number' => 1, 'prompt' => 'Previously custom item', 'options' => ''],
                    ['id' => $item2->id, 'item_number' => 2, 'prompt' => 'Kept custom item', 'options' => "A\nB"],
                ],
            ])
            ->assertRedirect(route('question-bank.index'));

        $item1->refresh();
        $item2->refresh();

        $this->assertNull($item1->options);
        $this->assertSame(['Updated 1', 'Updated 2'], $item1->effectiveOptions());
        $this->assertSame(['A', 'B'], $item2->options);
        $this->assertSame(['A', 'B'], $item2->effectiveOptions());
    }
}
