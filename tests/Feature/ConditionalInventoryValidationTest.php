<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AssessmentSchedule;
use App\Models\Department;
use App\Models\InventoryItemTiming;
use App\Models\InventoryResponse;
use App\Models\InventorySubmission;
use App\Models\Program;
use App\Models\QuestionCategory;
use App\Models\QuestionItem;
use App\Models\QuestionItemCondition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConditionalInventoryValidationTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $ay;

    private User $student;

    private QuestionCategory $category;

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

        // Q1 (Yes/No) -> Q2 (Yes) & Q3 (Yes); Q3 (Yes) -> Q4 (nested); Q1 (No) -> Q5
        $this->category = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'work_profile',
            'display_name' => 'Work Profile',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes', 'No'],
        ]);

        $q1 = QuestionItem::create(['question_category_id' => $this->category->id, 'item_number' => 1, 'prompt' => 'Do you have a part-time job?', 'options' => ['Yes', 'No']]);
        $q2 = QuestionItem::create(['question_category_id' => $this->category->id, 'item_number' => 2, 'prompt' => 'Where are you employed?', 'options' => ['Retail', 'BPO', 'Other']]);
        $q3 = QuestionItem::create(['question_category_id' => $this->category->id, 'item_number' => 3, 'prompt' => 'Does work affect studies?', 'options' => ['Yes', 'No']]);
        $q4 = QuestionItem::create(['question_category_id' => $this->category->id, 'item_number' => 4, 'prompt' => 'Need academic support?', 'options' => ['Yes', 'No']]);
        $q5 = QuestionItem::create(['question_category_id' => $this->category->id, 'item_number' => 5, 'prompt' => 'Focusing full-time on studies?', 'options' => ['Yes', 'No']]);

        QuestionItemCondition::create(['question_category_id' => $this->category->id, 'dependent_item_id' => $q2->id, 'parent_item_id' => $q1->id, 'trigger_values' => ['Yes']]);
        QuestionItemCondition::create(['question_category_id' => $this->category->id, 'dependent_item_id' => $q3->id, 'parent_item_id' => $q1->id, 'trigger_values' => ['Yes']]);
        QuestionItemCondition::create(['question_category_id' => $this->category->id, 'dependent_item_id' => $q4->id, 'parent_item_id' => $q3->id, 'trigger_values' => ['Yes']]);
        QuestionItemCondition::create(['question_category_id' => $this->category->id, 'dependent_item_id' => $q5->id, 'parent_item_id' => $q1->id, 'trigger_values' => ['No']]);
    }

    private function createActiveDraft(): InventorySubmission
    {
        return InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => $this->ay->label,
            'year_level' => '1st',
            'started_at' => now()->subMinutes(5),
            'consent_given_at' => now()->subMinutes(5),
            'consent_version' => '1.0',
            'signature_type' => 'typed',
            'signature_data' => 'Test Student',
        ]);
    }

    public function test_hidden_conditional_items_are_not_required_and_visible_dependents_are_required(): void
    {
        $submission = $this->createActiveDraft();

        // Q1 = No -> Q5 is required, Q2/Q3/Q4 are hidden and NOT required
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'work_profile',
                'responses' => [
                    'work_profile' => [
                        1 => 'No',
                        5 => 'Yes',
                    ],
                ],
            ])
            ->assertOk();

        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'category' => 'work_profile',
            'item_number' => 1,
            'response_value' => 'No',
        ]);
        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'category' => 'work_profile',
            'item_number' => 5,
            'response_value' => 'Yes',
        ]);
        $this->assertDatabaseMissing('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'category' => 'work_profile',
            'item_number' => 2,
        ]);

        // Q1 = Yes without Q2/Q3 must fail validation (visible dependents required)
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'work_profile',
                'responses' => [
                    'work_profile' => [
                        1 => 'Yes',
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'responses.work_profile.2',
                'responses.work_profile.3',
            ]);
    }

    public function test_changing_parent_cleans_up_stale_drafts_and_ignores_manipulated_hidden_inputs(): void
    {
        $submission = $this->createActiveDraft();

        // First save Q1=Yes, Q2=Retail, Q3=Yes, Q4=Yes (nested)
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'work_profile',
                'responses' => [
                    'work_profile' => [1 => 'Yes', 2 => 'Retail', 3 => 'Yes', 4 => 'Yes'],
                ],
                'timings' => [
                    'work_profile' => [1 => 2000, 2 => 2000, 3 => 2000, 4 => 2000],
                ],
            ])
            ->assertOk();

        // Change Q1 to No, answer Q5=Yes, and attempt manipulated payload for hidden Q2
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'work_profile',
                'responses' => [
                    'work_profile' => [1 => 'No', 2 => 'BPO', 5 => 'Yes'],
                ],
                'timings' => [
                    'work_profile' => [1 => 1500, 2 => 1500, 5 => 1500],
                ],
            ])
            ->assertOk();

        // Q2, Q3, Q4 draft responses and timings are removed; manipulated Q2=BPO was ignored
        foreach ([2, 3, 4] as $hiddenNum) {
            $this->assertDatabaseMissing('inventory_responses', [
                'inventory_submission_id' => $submission->id,
                'category' => 'work_profile',
                'item_number' => $hiddenNum,
            ]);
            $this->assertDatabaseMissing('inventory_item_timings', [
                'inventory_submission_id' => $submission->id,
                'category' => 'work_profile',
                'item_number' => $hiddenNum,
            ]);
        }

        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'category' => 'work_profile',
            'item_number' => 5,
            'response_value' => 'Yes',
        ]);
    }

    public function test_validation_failure_rolls_back_without_deleting_existing_draft_responses(): void
    {
        $submission = $this->createActiveDraft();

        // Save valid Q1=Yes, Q2=Retail, Q3=No
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'work_profile',
                'responses' => [
                    'work_profile' => [1 => 'Yes', 2 => 'Retail', 3 => 'No'],
                ],
            ])
            ->assertOk();

        // Change Q1=No WITHOUT answering newly required Q5 -> 422 validation failure
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'work_profile',
                'responses' => [
                    'work_profile' => [1 => 'No'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['responses.work_profile.5']);

        // All previous draft rows (Q1=Yes, Q2=Retail, Q3=No) must remain intact
        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'item_number' => 1,
            'response_value' => 'Yes',
        ]);
        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'item_number' => 2,
            'response_value' => 'Retail',
        ]);
        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'item_number' => 3,
            'response_value' => 'No',
        ]);
    }

    public function test_partial_autosave_preserves_omitted_parent_and_explicit_clear_overrides(): void
    {
        $submission = $this->createActiveDraft();

        // Seed saved Q1=Yes, Q2=Retail, Q3=No
        InventoryResponse::create(['inventory_submission_id' => $submission->id, 'category' => 'work_profile', 'item_number' => 1, 'response_value' => 'Yes', 'question_prompt' => 'P1']);
        InventoryResponse::create(['inventory_submission_id' => $submission->id, 'category' => 'work_profile', 'item_number' => 2, 'response_value' => 'Retail', 'question_prompt' => 'P2']);
        InventoryResponse::create(['inventory_submission_id' => $submission->id, 'category' => 'work_profile', 'item_number' => 3, 'response_value' => 'No', 'question_prompt' => 'P3']);

        // Partial autosave omits Q1 and Q2, updates Q3=Yes and answers Q4=No
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'work_profile',
                'responses' => [
                    'work_profile' => [3 => 'Yes', 4 => 'No'],
                ],
            ])
            ->assertOk();

        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'item_number' => 1,
            'response_value' => 'Yes',
        ]);
        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'item_number' => 4,
            'response_value' => 'No',
        ]);

        // Explicit clear on Q1 overrides saved Q1=Yes -> fails because Q1 is required
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'work_profile',
                'responses' => [
                    'work_profile' => [5 => 'Yes'],
                ],
                'cleared_items' => [
                    'work_profile' => [1],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['responses.work_profile.1']);
    }

    public function test_completed_submissions_cannot_be_modified_and_prompts_stay_immutable(): void
    {
        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => $this->ay->label,
            'year_level' => '1st',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now()->subMinute(),
            'consent_given_at' => now()->subMinutes(10),
            'consent_version' => '1.0',
            'signature_type' => 'typed',
            'signature_data' => 'Test Student',
        ]);

        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'work_profile',
            'item_number' => 1,
            'response_value' => 'Yes',
            'question_prompt' => 'Historical prompt snapshot',
        ]);

        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'work_profile',
                'responses' => ['work_profile' => [1 => 'No', 5 => 'Yes']],
            ])
            ->assertStatus(400);

        $this->actingAs($this->student)
            ->post(route('inventory.store'), [
                'consent_checkbox' => '1',
                'signature_type' => 'typed',
                'signature_data' => 'Test Student',
                'responses' => ['work_profile' => [1 => 'No', 5 => 'Yes']],
                'timings' => ['work_profile' => [1 => 1000, 5 => 1000]],
            ])
            ->assertRedirect(route('inventory.index'));

        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'item_number' => 1,
            'response_value' => 'Yes',
            'question_prompt' => 'Historical prompt snapshot',
        ]);
    }

    public function test_final_store_with_conditional_questions_scores_and_assesses_quality_without_hidden_rows(): void
    {
        $submission = $this->createActiveDraft();

        // Seed stale hidden Q2 draft row before final submit with Q1=No, Q5=Yes
        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'work_profile',
            'item_number' => 2,
            'response_value' => 'Retail',
            'question_prompt' => 'Where are you employed?',
        ]);

        $this->actingAs($this->student)
            ->post(route('inventory.store'), [
                'consent_checkbox' => '1',
                'signature_type' => 'typed',
                'signature_data' => 'Test Student',
                'responses' => [
                    'work_profile' => [1 => 'No', 2 => 'BPO', 5 => 'Yes'],
                ],
                'timings' => [
                    'work_profile' => [1 => 4000, 2 => 1000, 5 => 4000],
                ],
            ])
            ->assertOk()
            ->assertViewIs('inventory.success');

        $submission->refresh();
        $this->assertNotNull($submission->submitted_at);

        // Stale hidden Q2 was deleted and manipulated Q2=BPO was ignored
        $this->assertDatabaseMissing('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'item_number' => 2,
        ]);
        $this->assertSame(2, $submission->responses()->count());
        $this->assertDatabaseHas('response_quality_assessments', [
            'inventory_submission_id' => $submission->id,
        ]);
    }

    public function test_unanswered_parent_does_not_activate_not_in_condition_on_submission(): void
    {
        $submission = $this->createActiveDraft();

        $cat = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'not_in_cat',
            'display_name' => 'Not In Cat',
            'display_order' => 2,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes', 'No'],
        ]);

        $q1 = QuestionItem::create(['question_category_id' => $cat->id, 'item_number' => 1, 'prompt' => 'Optional Q1', 'is_required' => false]);
        $q2 = QuestionItem::create(['question_category_id' => $cat->id, 'item_number' => 2, 'prompt' => 'Follow-up if Q1 != Yes', 'is_required' => true]);

        QuestionItemCondition::create([
            'question_category_id' => $cat->id,
            'dependent_item_id' => $q2->id,
            'parent_item_id' => $q1->id,
            'operator' => 'not_in',
            'trigger_values' => ['Yes'],
        ]);

        // Submitting empty Optional Q1 must NOT activate Q2 (Q2 stays hidden & not required)
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'not_in_cat',
                'responses' => ['not_in_cat' => []],
            ])
            ->assertOk();

        // Answering Q1 = 'No' DOES activate Q2 -> Q2 becomes required
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'not_in_cat',
                'responses' => ['not_in_cat' => [1 => 'No']],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['responses.not_in_cat.2']);
    }

    public function test_saved_multi_select_parent_preserves_dependent_visibility_on_partial_autosave(): void
    {
        $submission = $this->createActiveDraft();

        $cat = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'multi_parent_cat',
            'display_name' => 'Multi Parent Cat',
            'display_order' => 2,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Option A', 'Option B', 'Option C'],
        ]);

        $q1 = QuestionItem::create([
            'question_category_id' => $cat->id,
            'item_number' => 1,
            'prompt' => 'Select all that apply',
            'allow_multiple' => true,
            'options' => ['Option A', 'Option B', 'Option C'],
        ]);
        $q2 = QuestionItem::create([
            'question_category_id' => $cat->id,
            'item_number' => 2,
            'prompt' => 'Follow-up for Option A',
            'options' => ['Yes', 'No'],
        ]);

        QuestionItemCondition::create([
            'question_category_id' => $cat->id,
            'dependent_item_id' => $q2->id,
            'parent_item_id' => $q1->id,
            'trigger_values' => ['Option A'],
        ]);

        // Save Q1 = ['Option A', 'Option B'] and Q2 = 'Yes'
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'multi_parent_cat',
                'responses' => [
                    'multi_parent_cat' => [
                        1 => ['Option A', 'Option B'],
                        2 => 'Yes',
                    ],
                ],
                'timings' => [
                    'multi_parent_cat' => [1 => 1500, 2 => 1500],
                ],
            ])
            ->assertOk();

        // Confirm DB representation is comma-separated string "Option A, Option B"
        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'category' => 'multi_parent_cat',
            'item_number' => 1,
            'response_value' => 'Option A, Option B',
        ]);

        // Partial autosave for Q2 without resubmitting Q1 -> Q2 stays visible and draft/timing preserved
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'multi_parent_cat',
                'responses' => [
                    'multi_parent_cat' => [2 => 'No'],
                ],
                'timings' => [
                    'multi_parent_cat' => [2 => 2000],
                ],
            ])
            ->assertOk();

        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'category' => 'multi_parent_cat',
            'item_number' => 2,
            'response_value' => 'No',
        ]);
        $this->assertDatabaseHas('inventory_item_timings', [
            'inventory_submission_id' => $submission->id,
            'category' => 'multi_parent_cat',
            'item_number' => 2,
            'time_spent_ms' => 2000,
        ]);
    }

    public function test_multi_category_final_store_validation_failure_rolls_back_first_category_cleanup(): void
    {
        $submission = $this->createActiveDraft();

        // Category 2 (unconditional required question)
        $cat2 = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'second_cat',
            'display_name' => 'Second Cat',
            'display_order' => 2,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Agree', 'Disagree'],
        ]);
        QuestionItem::create([
            'question_category_id' => $cat2->id,
            'item_number' => 1,
            'prompt' => 'Required in second category',
        ]);

        // Seed existing draft in work_profile (Q1=Yes, Q2=Retail)
        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'work_profile',
            'item_number' => 1,
            'response_value' => 'Yes',
            'question_prompt' => 'P1',
        ]);
        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'work_profile',
            'item_number' => 2,
            'response_value' => 'Retail',
            'question_prompt' => 'P2',
        ]);
        InventoryItemTiming::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'work_profile',
            'item_number' => 2,
            'time_spent_ms' => 2500,
        ]);

        // Category 1 (work_profile) is valid (Q1=No, Q5=Yes -> would clean up Q2),
        // but Category 2 (second_cat) is missing its required Q1 -> whole store() must roll back
        $this->actingAs($this->student)
            ->post(route('inventory.store'), [
                'consent_checkbox' => '1',
                'signature_type' => 'typed',
                'signature_data' => 'Test Student',
                'responses' => [
                    'work_profile' => [1 => 'No', 5 => 'Yes'],
                ],
                'timings' => [
                    'work_profile' => [1 => 1000, 5 => 1000],
                ],
            ])
            ->assertSessionHasErrors(['responses.second_cat.1']);

        // Category 1's existing draft response & timing for Q2 must remain untouched
        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'category' => 'work_profile',
            'item_number' => 1,
            'response_value' => 'Yes',
        ]);
        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'category' => 'work_profile',
            'item_number' => 2,
            'response_value' => 'Retail',
        ]);
        $this->assertDatabaseHas('inventory_item_timings', [
            'inventory_submission_id' => $submission->id,
            'category' => 'work_profile',
            'item_number' => 2,
            'time_spent_ms' => 2500,
        ]);
        $this->assertNull($submission->fresh()->submitted_at);
    }

    public function test_explicitly_cleared_optional_visible_item_removes_saved_response_and_timing(): void
    {
        $submission = $this->createActiveDraft();

        $cat = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'optional_clear_cat',
            'display_name' => 'Optional Clear Cat',
            'display_order' => 2,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes', 'No'],
        ]);

        QuestionItem::create([
            'question_category_id' => $cat->id,
            'item_number' => 1,
            'prompt' => 'Required Q1',
            'is_required' => true,
        ]);
        QuestionItem::create([
            'question_category_id' => $cat->id,
            'item_number' => 2,
            'prompt' => 'Optional Q2',
            'is_required' => false,
        ]);

        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'optional_clear_cat',
            'item_number' => 1,
            'response_value' => 'Yes',
            'question_prompt' => 'Required Q1',
        ]);
        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'optional_clear_cat',
            'item_number' => 2,
            'response_value' => 'No',
            'question_prompt' => 'Optional Q2',
        ]);
        InventoryItemTiming::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'optional_clear_cat',
            'item_number' => 2,
            'time_spent_ms' => 1800,
        ]);

        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'optional_clear_cat',
                'responses' => [
                    'optional_clear_cat' => [1 => 'Yes'],
                ],
                'cleared_items' => [
                    'optional_clear_cat' => [2],
                ],
            ])
            ->assertOk();

        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'category' => 'optional_clear_cat',
            'item_number' => 1,
            'response_value' => 'Yes',
        ]);
        $this->assertDatabaseMissing('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'category' => 'optional_clear_cat',
            'item_number' => 2,
        ]);
        $this->assertDatabaseMissing('inventory_item_timings', [
            'inventory_submission_id' => $submission->id,
            'category' => 'optional_clear_cat',
            'item_number' => 2,
        ]);
    }

    public function test_scoring_exception_during_final_store_rolls_back_submission_and_responses(): void
    {
        $submission = $this->createActiveDraft();

        // Seed existing draft Q1=Yes
        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'work_profile',
            'item_number' => 1,
            'response_value' => 'Yes',
            'question_prompt' => 'P1',
        ]);

        $this->mock(\App\Services\InventoryScoringService::class, function ($mock) {
            $mock->shouldReceive('computeScores')
                ->once()
                ->andThrow(new \RuntimeException('Simulated scoring failure'));
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->student)
                ->post(route('inventory.store'), [
                    'consent_checkbox' => '1',
                    'signature_type' => 'typed',
                    'signature_data' => 'Test Student',
                    'responses' => [
                        'work_profile' => [1 => 'No', 5 => 'Yes'],
                    ],
                    'timings' => [
                        'work_profile' => [1 => 2000, 5 => 2000],
                    ],
                ]);
            $this->fail('Expected RuntimeException from computeScores.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated scoring failure', $e->getMessage());
        }

        // Submission remains an active draft (submitted_at is null) and Q1 stays 'Yes', Q5 not saved
        $this->assertNull($submission->fresh()->submitted_at);
        $this->assertDatabaseHas('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'category' => 'work_profile',
            'item_number' => 1,
            'response_value' => 'Yes',
        ]);
        $this->assertDatabaseMissing('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'category' => 'work_profile',
            'item_number' => 5,
        ]);
    }
}
