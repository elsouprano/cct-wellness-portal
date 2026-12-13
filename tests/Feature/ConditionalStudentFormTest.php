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

class ConditionalStudentFormTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $ay;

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

        AssessmentSchedule::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'open_date' => now()->subDay()->toDateString(),
            'open_time' => '00:00:00',
            'close_date' => now()->addDays(7)->toDateString(),
            'close_time' => '23:59:59',
        ]);
    }

    public function test_inventory_form_renders_conditional_metadata_dynamic_pagination_and_resumes_past_hidden_items(): void
    {
        $cat1 = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'branch_sec_1',
            'display_name' => 'Branch Section 1',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes', 'No'],
        ]);

        $q1 = QuestionItem::create(['question_category_id' => $cat1->id, 'item_number' => 1, 'prompt' => 'Has job?']);
        $q2 = QuestionItem::create(['question_category_id' => $cat1->id, 'item_number' => 2, 'prompt' => 'Employer?']);
        QuestionItemCondition::create([
            'question_category_id' => $cat1->id,
            'dependent_item_id' => $q2->id,
            'parent_item_id' => $q1->id,
            'group_index' => 0,
            'trigger_values' => ['Yes'],
        ]);

        $cat2 = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'sec_2',
            'display_name' => 'Section 2',
            'display_order' => 2,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Agree', 'Disagree'],
        ]);
        QuestionItem::create(['question_category_id' => $cat2->id, 'item_number' => 1, 'prompt' => 'Section 2 Q1']);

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

        // Q1=No in cat1 (so Q2 is hidden), plus an orphaned stale Q2 row that must NOT be hydrated
        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'branch_sec_1',
            'item_number' => 1,
            'response_value' => 'No',
            'question_prompt' => 'Has job?',
        ]);
        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'branch_sec_1',
            'item_number' => 2,
            'response_value' => 'Stale Employer',
            'question_prompt' => 'Employer?',
        ]);

        $response = $this->actingAs($this->student)->get(route('inventory.index'));
        $response->assertOk();

        // Resumes to step 2 because cat1's only visible required item (Q1) is answered
        $response->assertSee('step: 2,', false);
        // Dynamic pagination, cleared_items, and evaluator helpers are present
        $response->assertSee('isItemVisibleOnCurrentPage(', false);
        $response->assertSee('visibleCountForStep(', false);
        $response->assertSee('reevaluateSection(', false);
        $response->assertSee('cleared_items[', false);
        $response->assertSee('"parent_item_number":1', false);
        // Stale hidden answer is not hydrated into initialAnswers
        $response->assertDontSee('Stale Employer', false);
    }

    public function test_simultaneous_independent_branches_and_or_groups_and_unrelated_answer_preservation(): void
    {
        $cat = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'multi_branch_cat',
            'display_name' => 'Multi Branch Category',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes', 'No'],
        ]);

        // Branch A: Q1=Yes -> Q2 (Employer) & Q3 (Hours); Q3=Yes -> Q4 (Nested)
        // Branch B (independent): Q5=Yes -> Q6
        // OR/AND item: Q7 visible if (Q1=Yes AND Q3=No) OR (Q5=Yes)
        $q1 = QuestionItem::create(['question_category_id' => $cat->id, 'item_number' => 1, 'prompt' => 'Job?']);
        $q2 = QuestionItem::create(['question_category_id' => $cat->id, 'item_number' => 2, 'prompt' => 'Employer?']);
        $q3 = QuestionItem::create(['question_category_id' => $cat->id, 'item_number' => 3, 'prompt' => 'Affects study?']);
        $q4 = QuestionItem::create(['question_category_id' => $cat->id, 'item_number' => 4, 'prompt' => 'Need support?']);
        $q5 = QuestionItem::create(['question_category_id' => $cat->id, 'item_number' => 5, 'prompt' => 'Scholarship?']);
        $q6 = QuestionItem::create(['question_category_id' => $cat->id, 'item_number' => 6, 'prompt' => 'Scholarship type?']);
        $q7 = QuestionItem::create(['question_category_id' => $cat->id, 'item_number' => 7, 'prompt' => 'Advisor check-in?']);

        QuestionItemCondition::create(['question_category_id' => $cat->id, 'dependent_item_id' => $q2->id, 'parent_item_id' => $q1->id, 'group_index' => 0, 'trigger_values' => ['Yes']]);
        QuestionItemCondition::create(['question_category_id' => $cat->id, 'dependent_item_id' => $q3->id, 'parent_item_id' => $q1->id, 'group_index' => 0, 'trigger_values' => ['Yes']]);
        QuestionItemCondition::create(['question_category_id' => $cat->id, 'dependent_item_id' => $q4->id, 'parent_item_id' => $q3->id, 'group_index' => 0, 'trigger_values' => ['Yes']]);
        QuestionItemCondition::create(['question_category_id' => $cat->id, 'dependent_item_id' => $q6->id, 'parent_item_id' => $q5->id, 'group_index' => 0, 'trigger_values' => ['Yes']]);
        QuestionItemCondition::create(['question_category_id' => $cat->id, 'dependent_item_id' => $q7->id, 'parent_item_id' => $q1->id, 'group_index' => 0, 'trigger_values' => ['Yes']]);
        QuestionItemCondition::create(['question_category_id' => $cat->id, 'dependent_item_id' => $q7->id, 'parent_item_id' => $q3->id, 'group_index' => 0, 'trigger_values' => ['No']]);
        QuestionItemCondition::create(['question_category_id' => $cat->id, 'dependent_item_id' => $q7->id, 'parent_item_id' => $q5->id, 'group_index' => 1, 'trigger_values' => ['Yes']]);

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

        // Both branches active: Q1=Yes, Q2=Yes, Q3=Yes, Q4=Yes, Q5=Yes, Q6=Yes, Q7=Yes (via OR group 1: Q5=Yes)
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'multi_branch_cat',
                'responses' => [
                    'multi_branch_cat' => [1 => 'Yes', 2 => 'Yes', 3 => 'Yes', 4 => 'Yes', 5 => 'Yes', 6 => 'Yes', 7 => 'Yes'],
                ],
                'timings' => [
                    'multi_branch_cat' => [1 => 1000, 2 => 1000, 3 => 1000, 4 => 1000, 5 => 1000, 6 => 1000, 7 => 1000],
                ],
            ])
            ->assertOk();

        // Change Branch A parent Q1=No -> Q2, Q3, Q4 become hidden & cleared, while Branch B (Q5, Q6) and Q7 (via Q5=Yes) remain visible & preserved!
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'multi_branch_cat',
                'responses' => [
                    'multi_branch_cat' => [1 => 'No'],
                ],
                'cleared_items' => [
                    'multi_branch_cat' => [2, 3, 4],
                ],
            ])
            ->assertOk();

        foreach ([2, 3, 4] as $hiddenNum) {
            $this->assertDatabaseMissing('inventory_responses', [
                'inventory_submission_id' => $submission->id,
                'item_number' => $hiddenNum,
            ]);
        }

        foreach ([5, 6, 7] as $keptNum) {
            $this->assertDatabaseHas('inventory_responses', [
                'inventory_submission_id' => $submission->id,
                'item_number' => $keptNum,
                'response_value' => 'Yes',
            ]);
        }
    }

    public function test_initial_multi_select_hydration_preserves_options_containing_commas(): void
    {
        $cat = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'multi_comma_hydrate',
            'display_name' => 'Multi Comma Hydrate',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes, definitely', 'Option B', 'No, never'],
        ]);

        QuestionItem::create([
            'question_category_id' => $cat->id,
            'item_number' => 1,
            'prompt' => 'Select all that apply',
            'allow_multiple' => true,
            'options' => ['Yes, definitely', 'Option B', 'No, never'],
        ]);

        QuestionItem::create([
            'question_category_id' => $cat->id,
            'item_number' => 2,
            'prompt' => 'Next question',
            'options' => ['Agree', 'Disagree'],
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

        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'multi_comma_hydrate',
            'item_number' => 1,
            'response_value' => 'Yes, definitely, Option B',
            'question_prompt' => 'Select all that apply',
        ]);

        $response = $this->actingAs($this->student)->get(route('inventory.index'));
        $response->assertOk();

        // Confirm multiSelections hydrates "Yes, definitely" intact (not split into "Yes" and "definitely")
        $response->assertSee('"multi_comma_hydrate|1":["Yes, definitely","Option B"]', false);
    }
}
