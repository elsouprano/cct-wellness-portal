<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AssessmentSchedule;
use App\Models\Department;
use App\Models\InventoryResponse;
use App\Models\InventorySubmission;
use App\Models\Program;
use App\Models\QuestionCategory;
use App\Models\QuestionItem;
use App\Models\QuestionItemCondition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuestionBankTextboxQuestionTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $ay;

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ay = AcademicYear::create([
            'label' => '2026-2027',
            'is_current' => true,
        ]);

        $dept = Department::create([
            'name' => 'School of Computer Studies',
            'abbreviation' => 'SCS',
        ]);

        $program = Program::create([
            'department_id' => $dept->id,
            'name' => 'BSIT',
            'code' => 'BSIT',
        ]);

        $this->admin = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->student = User::factory()->create([
            'role' => 'student',
            'department_id' => $dept->id,
            'program_id' => $program->id,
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

    public function test_staff_can_create_and_edit_textbox_question_with_conditional_parent(): void
    {
        $this->actingAs($this->admin)
            ->get(route('question-bank.create'))
            ->assertOk()
            ->assertSee('Textbox / Short Answer', false)
            ->assertSee('response_type', false);

        // Create category with Q1 (Yes/No) and Q2 (conditional Textbox / Short Answer)
        $this->actingAs($this->admin)
            ->post(route('question-bank.store'), [
                'name' => 'textbox_cond_cat',
                'display_name' => 'Textbox Conditional Category',
                'year_level' => '1st',
                'year_levels' => ['1st'],
                'display_order' => 1,
                'scale_type' => 'multiple_choice_unscored',
                'default_options' => "Yes\nNo",
                'items' => [
                    [
                        'item_number' => 1,
                        'prompt' => 'Are you employed?',
                        'response_type' => 'default',
                        'options' => '',
                        'is_conditional' => '0',
                    ],
                    [
                        'item_number' => 2,
                        'prompt' => 'Where are you employed?',
                        'response_type' => 'text',
                        'options' => '',
                        'is_conditional' => '1',
                        'condition_groups' => [
                            ['rules' => [['parent_item_number' => 1, 'trigger_values' => ['Yes']]]],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('question-bank.index'));

        $category = QuestionCategory::where('name', 'textbox_cond_cat')->firstOrFail();
        $q1 = $category->questionItems()->where('item_number', 1)->firstOrFail();
        $q2 = $category->questionItems()->where('item_number', 2)->firstOrFail();

        $this->assertNull($q1->response_type);
        $this->assertSame('text', $q2->response_type);
        $this->assertTrue($q2->isTextResponse());
        $this->assertNull($q2->options);
        $this->assertSame([], $q2->effectiveOptions($category));

        // Edit view loads response_type = 'text'
        $this->actingAs($this->admin)
            ->get(route('question-bank.edit', $category))
            ->assertOk()
            ->assertSee('Textbox / Short Answer', false)
            ->assertSee('"response_type":"text"', false);

        // Using a text item as a conditional parent is rejected
        $this->actingAs($this->admin)
            ->put(route('question-bank.update', $category), [
                'name' => 'textbox_cond_cat',
                'display_name' => 'Textbox Conditional Category',
                'year_level' => '1st',
                'year_levels' => ['1st'],
                'display_order' => 1,
                'scale_type' => 'multiple_choice_unscored',
                'default_options' => "Yes\nNo",
                'items' => [
                    ['id' => $q1->id, 'item_number' => 1, 'prompt' => 'Are you employed?', 'response_type' => 'default', 'is_conditional' => '0'],
                    ['id' => $q2->id, 'item_number' => 2, 'prompt' => 'Where are you employed?', 'response_type' => 'text', 'is_conditional' => '0'],
                    [
                        'item_number' => 3,
                        'prompt' => 'Invalid child of text',
                        'response_type' => 'text',
                        'is_conditional' => '1',
                        'condition_groups' => [['rules' => [['parent_item_number' => 2, 'trigger_values' => ['Anything']]]]],
                    ],
                ],
            ])
            ->assertSessionHasErrors(['items.2.condition_groups.0.rules.0.parent_item_number']);
    }

    public function test_student_renders_validates_saves_restores_and_clears_conditional_textbox(): void
    {
        AssessmentSchedule::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'open_date' => now()->subDay()->toDateString(),
            'open_time' => '00:00:00',
            'close_date' => now()->addDays(7)->toDateString(),
            'close_time' => '23:59:59',
        ]);

        $cat = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'student_text_cat',
            'display_name' => 'Student Text Category',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes', 'No'],
        ]);

        $q1 = QuestionItem::create(['question_category_id' => $cat->id, 'item_number' => 1, 'prompt' => 'Have a hobby?']);
        $q2 = QuestionItem::create(['question_category_id' => $cat->id, 'item_number' => 2, 'prompt' => 'Name your hobby', 'response_type' => 'text']);
        QuestionItemCondition::create([
            'question_category_id' => $cat->id,
            'dependent_item_id' => $q2->id,
            'parent_item_id' => $q1->id,
            'trigger_values' => ['Yes'],
        ]);

        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => $this->ay->label,
            'year_level' => '1st',
            'started_at' => now()->subMinutes(5),
            'consent_given_at' => now()->subMinutes(5),
            'consent_version' => '1.0',
            'signature_type' => 'typed',
            'signature_data' => 'Test Student',
        ]);

        // 1. Q1=Yes without Q2 text fails required validation
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'student_text_cat',
                'responses' => ['student_text_cat' => [1 => 'Yes']],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['responses.student_text_cat.2']);

        // 2. Q1=Yes with typed Q2 text saves cleanly
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'student_text_cat',
                'responses' => ['student_text_cat' => [1 => 'Yes', 2 => 'Playing guitar']],
            ])
            ->assertOk();

        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'category' => 'student_text_cat',
            'item_number' => 2,
            'response_value' => 'Playing guitar',
        ]);

        // 3. GET /inventory renders text input and restores saved text response
        $this->actingAs($this->student)
            ->get(route('inventory.index'))
            ->assertOk()
            ->assertSee('id="resp_student_text_cat_2"', false)
            ->assertSee('Playing guitar', false);

        // 4. Changing Q1=No hides Q2 and clears saved textbox response
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'student_text_cat',
                'responses' => ['student_text_cat' => [1 => 'No']],
            ])
            ->assertOk();

        $this->assertDatabaseMissing('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'category' => 'student_text_cat',
            'item_number' => 2,
        ]);
    }

    public function test_textbox_question_does_not_enter_numeric_scoring(): void
    {
        $cat = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'scored_with_text',
            'display_name' => 'Scored With Text',
            'display_order' => 1,
            'scale_type' => 'numeric_scale',
            'scale_min' => 1,
            'scale_max' => 5,
        ]);

        QuestionItem::create(['question_category_id' => $cat->id, 'item_number' => 1, 'prompt' => 'Numeric Q1']);
        QuestionItem::create(['question_category_id' => $cat->id, 'item_number' => 2, 'prompt' => 'Open comment', 'response_type' => 'text']);

        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => $this->ay->label,
            'year_level' => '1st',
            'started_at' => now()->subMinutes(5),
            'submitted_at' => now(),
        ]);

        InventoryResponse::create(['inventory_submission_id' => $submission->id, 'category' => 'scored_with_text', 'item_number' => 1, 'response_value' => '4']);
        InventoryResponse::create(['inventory_submission_id' => $submission->id, 'category' => 'scored_with_text', 'item_number' => 2, 'response_value' => '999 text note']);

        app(\App\Services\InventoryScoringService::class)->computeScores($submission);

        // Total raw_score must be 4 (from Q1 only), NOT 1003
        $this->assertDatabaseHas('inventory_scores', [
            'inventory_submission_id' => $submission->id,
            'category_name' => 'scored_with_text',
            'subscale_name' => null,
            'raw_score' => 4,
        ]);
    }
}
