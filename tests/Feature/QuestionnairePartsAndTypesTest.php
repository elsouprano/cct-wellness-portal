<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AssessmentSchedule;
use App\Models\CategoryYearLevel;
use App\Models\InventoryResponse;
use App\Models\InventoryScore;
use App\Models\InventorySubmission;
use App\Models\QuestionCategory;
use App\Models\QuestionItem;
use App\Models\QuestionItemCondition;
use App\Models\QuestionPart;
use App\Models\User;
use App\Services\InventoryScoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuestionnairePartsAndTypesTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $academicYear;
    private User $admin;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->academicYear = AcademicYear::create([
            'label' => '2026-2027',
            'is_current' => true,
        ]);

        $this->admin = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->student = User::factory()->create([
            'role' => 'student',
            'is_active' => true,
            'email_verified_at' => now(),
            'year_level' => '1st',
            'confirmed_academic_year_id' => $this->academicYear->id,
        ]);
    }

    private function openFirstYearSchedule(): void
    {
        AssessmentSchedule::create([
            'academic_year_id' => $this->academicYear->id,
            'year_level' => '1st',
            'open_date' => now()->subDay()->toDateString(),
            'open_time' => '00:00:00',
            'close_date' => now()->addDays(5)->toDateString(),
            'close_time' => '23:59:59',
        ]);
    }

    public function test_staff_can_create_and_update_category_with_parts_and_all_five_question_types(): void
    {
        $response = $this->actingAs($this->admin)->post(route('question-bank.store'), [
            'name' => 'comprehensive_study_survey',
            'display_name' => 'Comprehensive Study Survey',
            'year_level' => '1st',
            'year_levels' => ['1st'],
            'display_order' => 1,
            'instructions' => 'Answer all parts honestly.',
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => "Yes\nNo",
            'parts' => [
                [
                    'temp_id' => 'part_1',
                    'title' => 'Part I: Background',
                    'description' => 'Basic habits and preferences.',
                    'display_order' => 1,
                ],
                [
                    'temp_id' => 'part_2',
                    'title' => 'Part II: Self-Assessment Scales',
                    'description' => 'Rate each statement carefully.',
                    'display_order' => 2,
                ],
            ],
            'items' => [
                [
                    'item_number' => 1,
                    'prompt' => 'Do you study daily?',
                    'response_type' => 'multiple_choice',
                    'options' => "Yes\nNo",
                    'question_part_id' => 'part_1',
                ],
                [
                    'item_number' => 2,
                    'prompt' => 'Which study tools do you use?',
                    'response_type' => 'multiple_select',
                    'options' => "Flashcards\nNotes\nVideos",
                    'question_part_id' => 'part_1',
                ],
                [
                    'item_number' => 3,
                    'prompt' => 'Describe your study space.',
                    'response_type' => 'text',
                    'question_part_id' => 'part_1',
                ],
                [
                    'item_number' => 4,
                    'prompt' => 'How stressed do you feel before exams?',
                    'response_type' => 'likert_scale',
                    'response_config' => [
                        'scale_min' => 0,
                        'scale_max' => 3,
                        'scale_labels' => [
                            '0' => 'Not at all',
                            '1' => 'A little',
                            '2' => 'Moderately',
                            '3' => 'Severely',
                        ],
                    ],
                    'question_part_id' => 'part_2',
                ],
                [
                    'item_number' => 5,
                    'prompt' => 'Rate your agreement with the following statements:',
                    'response_type' => 'likert_matrix',
                    'response_config' => [
                        'scale_min' => 1,
                        'scale_max' => 7,
                        'scale_labels' => [
                            '1' => 'Strongly Disagree',
                            '4' => 'Neutral',
                            '7' => 'Strongly Agree',
                        ],
                        'rows' => [
                            ['key' => 'r1', 'label' => 'I manage my time well.'],
                            ['key' => 'r2', 'label' => 'I ask for help when stuck.'],
                        ],
                    ],
                    'question_part_id' => 'part_2',
                ],
            ],
        ]);

        $response->assertRedirect(route('question-bank.index'));

        $category = QuestionCategory::where('name', 'comprehensive_study_survey')->with(['parts', 'questionItems'])->firstOrFail();
        $this->assertCount(2, $category->parts);
        $this->assertSame('Part I: Background', $category->parts[0]->title);
        $this->assertSame('Part II: Self-Assessment Scales', $category->parts[1]->title);

        $items = $category->questionItems->keyBy('item_number');
        $this->assertSame('multiple_choice', $items[1]->response_type);
        $this->assertFalse($items[1]->allow_multiple);
        $this->assertSame($category->parts[0]->id, $items[1]->question_part_id);

        $this->assertSame('multiple_select', $items[2]->response_type);
        $this->assertTrue($items[2]->allow_multiple);

        $this->assertSame('text', $items[3]->response_type);
        $this->assertNull($items[3]->options);

        $this->assertSame('likert_scale', $items[4]->response_type);
        $this->assertSame(0, $items[4]->response_config['scale_min']);
        $this->assertSame(3, $items[4]->response_config['scale_max']);
        $this->assertSame($category->parts[1]->id, $items[4]->question_part_id);

        $this->assertSame('likert_matrix', $items[5]->response_type);
        $this->assertCount(2, $items[5]->matrixRows());
        $this->assertSame('r1', $items[5]->matrixRows()[0]['key']);
        $this->assertSame(7, $items[5]->response_config['scale_max']);

        // Update: rename Part I, reorder Part II first, and verify persistence
        $updateResponse = $this->actingAs($this->admin)->put(route('question-bank.update', $category), [
            'name' => 'comprehensive_study_survey',
            'display_name' => 'Comprehensive Study Survey',
            'year_level' => '1st',
            'year_levels' => ['1st'],
            'display_order' => 1,
            'instructions' => 'Updated instructions.',
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => "Yes\nNo",
            'parts' => [
                [
                    'id' => $category->parts[1]->id,
                    'title' => 'Part A: Scales First',
                    'description' => 'Reordered first.',
                    'display_order' => 1,
                ],
                [
                    'id' => $category->parts[0]->id,
                    'title' => 'Part B: Background Updated',
                    'description' => 'Renamed.',
                    'display_order' => 2,
                ],
            ],
            'items' => [
                [
                    'id' => $items[1]->id,
                    'item_number' => 1,
                    'prompt' => 'Do you study daily?',
                    'response_type' => 'multiple_choice',
                    'options' => "Yes\nNo",
                    'question_part_id' => (string) $category->parts[0]->id,
                ],
                [
                    'id' => $items[5]->id,
                    'item_number' => 5,
                    'prompt' => 'Rate your agreement with the following statements:',
                    'response_type' => 'likert_matrix',
                    'response_config' => [
                        'scale_min' => 1,
                        'scale_max' => 7,
                        'scale_labels' => ['1' => 'Strongly Disagree', '7' => 'Strongly Agree'],
                        'rows' => [
                            ['key' => 'r1', 'label' => 'I manage my time well.'],
                            ['key' => 'r2', 'label' => 'I ask for help when stuck.'],
                        ],
                    ],
                    'question_part_id' => (string) $category->parts[1]->id,
                ],
            ],
        ]);

        $updateResponse->assertRedirect(route('question-bank.index'));
        $category->refresh()->load('parts');
        $this->assertSame('Part A: Scales First', $category->parts[0]->title);
        $this->assertSame('Part B: Background Updated', $category->parts[1]->title);
    }

    public function test_invalid_likert_and_matrix_configs_and_matrix_parent_conditions_are_rejected(): void
    {
        $response = $this->actingAs($this->admin)->post(route('question-bank.store'), [
            'name' => 'invalid_config_cat',
            'year_level' => '1st',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => "Yes\nNo",
            'items' => [
                [
                    'item_number' => 1,
                    'prompt' => 'Bad Likert scale',
                    'response_type' => 'likert_scale',
                    'response_config' => [
                        'scale_min' => 5,
                        'scale_max' => 3,
                    ],
                ],
                [
                    'item_number' => 2,
                    'prompt' => 'Empty matrix',
                    'response_type' => 'likert_matrix',
                    'response_config' => [
                        'scale_min' => 1,
                        'scale_max' => 5,
                        'rows' => [],
                    ],
                ],
                [
                    'item_number' => 3,
                    'prompt' => 'Dependent on matrix parent',
                    'response_type' => 'multiple_choice',
                    'options' => "A\nB",
                    'is_conditional' => 1,
                    'condition_groups' => [
                        [
                            'rules' => [
                                [
                                    'parent_item_number' => 2,
                                    'trigger_values' => ['1'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $response->assertSessionHasErrors([
            'items.0.response_config.scale_max',
            'items.1.response_config.rows',
            'items.2.condition_groups.0.rules.0.parent_item_number',
        ]);
    }

    public function test_student_can_validate_draft_resume_submit_and_score_likert_scale_and_matrix_with_parts(): void
    {
        $this->openFirstYearSchedule();
        $category = QuestionCategory::create([
            'academic_year_id' => $this->academicYear->id,
            'year_level' => '1st',
            'name' => 'mixed_instrument',
            'display_name' => 'Mixed Assessment Instrument',
            'display_order' => 1,
            'instructions' => 'Complete all parts.',
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes', 'No'],
            'is_locked' => false,
        ]);

        CategoryYearLevel::create([
            'question_category_id' => $category->id,
            'academic_year_id' => $this->academicYear->id,
            'year_level' => '1st',
            'display_order' => 1,
        ]);

        $part1 = QuestionPart::create([
            'question_category_id' => $category->id,
            'title' => 'Part I: Screening',
            'description' => 'Answer Yes or No first.',
            'display_order' => 1,
        ]);

        $part2 = QuestionPart::create([
            'question_category_id' => $category->id,
            'title' => 'Part II: Coping Matrix',
            'description' => 'Rate each coping strategy from 1 to 5.',
            'display_order' => 2,
        ]);

        $q1 = QuestionItem::create([
            'question_category_id' => $category->id,
            'question_part_id' => $part1->id,
            'item_number' => 1,
            'prompt' => 'Do you experience academic stress?',
            'response_type' => 'multiple_choice',
            'options' => ['Yes', 'No'],
            'is_required' => true,
        ]);

        QuestionItem::create([
            'question_category_id' => $category->id,
            'question_part_id' => $part1->id,
            'item_number' => 2,
            'prompt' => 'Briefly note your main stressor.',
            'response_type' => 'text',
            'is_required' => true,
        ]);

        QuestionItem::create([
            'question_category_id' => $category->id,
            'question_part_id' => $part2->id,
            'item_number' => 3,
            'prompt' => 'Overall stress level (0-3)',
            'response_type' => 'likert_scale',
            'response_config' => [
                'scale_min' => 0,
                'scale_max' => 3,
                'scale_labels' => ['0' => 'None', '3' => 'Extreme'],
            ],
            'is_required' => true,
        ]);

        $q4 = QuestionItem::create([
            'question_category_id' => $category->id,
            'question_part_id' => $part2->id,
            'item_number' => 4,
            'prompt' => 'Rate your coping strategies:',
            'response_type' => 'likert_matrix',
            'response_config' => [
                'scale_min' => 1,
                'scale_max' => 5,
                'scale_labels' => ['1' => 'Never', '5' => 'Always'],
                'rows' => [
                    ['key' => 'r1', 'label' => 'I take structured study breaks.'],
                    ['key' => 'r2', 'label' => 'I talk to a counselor or friend.'],
                ],
            ],
            'is_required' => true,
        ]);

        // Make Q4 conditional on Q1 === 'Yes'
        QuestionItemCondition::create([
            'question_category_id' => $category->id,
            'dependent_item_id' => $q4->id,
            'parent_item_id' => $q1->id,
            'group_index' => 0,
            'operator' => 'in',
            'trigger_values' => ['Yes'],
        ]);

        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => $this->academicYear->label,
            'year_level' => '1st',
            'consent_given_at' => now(),
            'started_at' => now()->subMinutes(5),
        ]);

        // 1. Render student form and verify Part titles/descriptions & matrix statements appear
        $formPage = $this->actingAs($this->student)->get(route('inventory.index'));
        $formPage->assertOk();
        $formPage->assertSee('Part I: Screening');
        $formPage->assertSee('Part II: Coping Matrix');
        $formPage->assertSee('I take structured study breaks.');
        $formPage->assertSee('I talk to a counselor or friend.');

        // 2. Reject partial matrix submission (missing r2)
        $partialRes = $this->actingAs($this->student)->postJson(route('inventory.validate-section'), [
            'category' => 'mixed_instrument',
            'responses' => [
                'mixed_instrument' => [
                    1 => 'Yes',
                    2 => 'Exams',
                    3 => '2',
                    4 => ['r1' => '4'],
                ],
            ],
            'timings' => ['mixed_instrument' => [1 => 2000, 2 => 3000, 3 => 2000, 4 => 4000]],
        ]);
        $partialRes->assertStatus(422);

        // 3. Reject tampered unknown matrix row key
        $tamperedRes = $this->actingAs($this->student)->postJson(route('inventory.validate-section'), [
            'category' => 'mixed_instrument',
            'responses' => [
                'mixed_instrument' => [
                    1 => 'Yes',
                    2 => 'Exams',
                    3 => '2',
                    4 => ['r1' => '4', 'r2' => '3', 'hacked' => '5'],
                ],
            ],
            'timings' => ['mixed_instrument' => [1 => 2000, 2 => 3000, 3 => 2000, 4 => 4000]],
        ]);
        $tamperedRes->assertStatus(422);

        // 4. Reject out-of-range matrix scale value
        $outOfRangeRes = $this->actingAs($this->student)->postJson(route('inventory.validate-section'), [
            'category' => 'mixed_instrument',
            'responses' => [
                'mixed_instrument' => [
                    1 => 'Yes',
                    2 => 'Exams',
                    3 => '2',
                    4 => ['r1' => '4', 'r2' => '9'],
                ],
            ],
            'timings' => ['mixed_instrument' => [1 => 2000, 2 => 3000, 3 => 2000, 4 => 4000]],
        ]);
        $outOfRangeRes->assertStatus(422);

        // 5. Valid draft save via validate-section
        $validDraft = $this->actingAs($this->student)->postJson(route('inventory.validate-section'), [
            'category' => 'mixed_instrument',
            'responses' => [
                'mixed_instrument' => [
                    1 => 'Yes',
                    2 => 'Final exams',
                    3 => '2',
                    4 => ['r1' => '4', 'r2' => '5'],
                ],
            ],
            'timings' => ['mixed_instrument' => [1 => 2000, 2 => 3000, 3 => 2000, 4 => 4000]],
        ]);
        $validDraft->assertOk();

        $savedMatrixRow = InventoryResponse::where('inventory_submission_id', $submission->id)
            ->where('category', 'mixed_instrument')
            ->where('item_number', 4)
            ->firstOrFail();
        $this->assertSame(['r1' => '4', 'r2' => '5'], json_decode($savedMatrixRow->response_value, true));

        // 6. Final submit with valid draft & verify multiple_choice_unscored generates NO InventoryScore (neither likert_scale nor likert_matrix)
        $finalRes = $this->actingAs($this->student)->post(route('inventory.store'), [
            'consent_checkbox' => '1',
            'signature_type' => 'typed',
            'signature_data' => 'Juan Dela Cruz',
            'responses' => [
                'mixed_instrument' => [
                    1 => 'Yes',
                    2 => 'Final exams',
                    3 => '2',
                    4 => ['r1' => '4', 'r2' => '5'],
                ],
            ],
            'timings' => ['mixed_instrument' => [1 => 2000, 2 => 3000, 3 => 2000, 4 => 4000]],
        ]);
        $finalRes->assertOk();

        $submission->refresh();
        $this->assertNotNull($submission->submitted_at);

        $this->assertDatabaseMissing('inventory_scores', [
            'inventory_submission_id' => $submission->id,
            'category_name' => 'mixed_instrument',
        ]);

        // 7. Staff response viewer renders readable matrix statements & scale labels
        $staffShow = $this->actingAs($this->admin)->get(route('staff.inventory.show', $submission));
        $staffShow->assertOk();
        $staffShow->assertSee('I take structured study breaks.');
        $staffShow->assertSee('I talk to a counselor or friend.');
        $staffShow->assertSee('Always');

        // 8. Student history viewer also renders readable matrix statements & scale labels
        $studentHistory = $this->actingAs($this->student)->get(route('inventory.history.show', $submission->id));
        $studentHistory->assertOk();
        $studentHistory->assertSee('I take structured study breaks.');
        $studentHistory->assertSee('I talk to a counselor or friend.');
        $studentHistory->assertSee('Always');
    }

    public function test_conditional_likert_matrix_is_skipped_and_cleaned_up_when_hidden(): void
    {
        $this->openFirstYearSchedule();
        $category = QuestionCategory::create([
            'academic_year_id' => $this->academicYear->id,
            'year_level' => '1st',
            'name' => 'cond_matrix_cat',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes', 'No'],
            'is_locked' => false,
        ]);

        CategoryYearLevel::create([
            'question_category_id' => $category->id,
            'academic_year_id' => $this->academicYear->id,
            'year_level' => '1st',
            'display_order' => 1,
        ]);

        $q1 = QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => 1,
            'prompt' => 'Do you work part-time?',
            'response_type' => 'multiple_choice',
            'options' => ['Yes', 'No'],
            'is_required' => true,
        ]);

        $q2 = QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => 2,
            'prompt' => 'Rate your work-study balance:',
            'response_type' => 'likert_matrix',
            'response_config' => [
                'scale_min' => 1,
                'scale_max' => 5,
                'rows' => [
                    ['key' => 'r1', 'label' => 'My schedule is manageable.'],
                ],
            ],
            'is_required' => true,
        ]);

        QuestionItemCondition::create([
            'question_category_id' => $category->id,
            'dependent_item_id' => $q2->id,
            'parent_item_id' => $q1->id,
            'group_index' => 0,
            'operator' => 'in',
            'trigger_values' => ['Yes'],
        ]);

        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => $this->academicYear->label,
            'year_level' => '1st',
            'consent_given_at' => now(),
            'started_at' => now()->subMinutes(2),
        ]);

        // Pre-seed stale draft for Q2
        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'cond_matrix_cat',
            'item_number' => 2,
            'response_value' => '{"r1":"3"}',
        ]);

        // Answer Q1 = No => Q2 becomes hidden, validation passes without Q2, stale Q2 draft deleted
        $res = $this->actingAs($this->student)->postJson(route('inventory.validate-section'), [
            'category' => 'cond_matrix_cat',
            'responses' => [
                'cond_matrix_cat' => [
                    1 => 'No',
                ],
            ],
            'timings' => ['cond_matrix_cat' => [1 => 2000]],
        ]);
        $res->assertOk();

        $this->assertDatabaseMissing('inventory_responses', [
            'inventory_submission_id' => $submission->id,
            'category' => 'cond_matrix_cat',
            'item_number' => 2,
        ]);
    }

    public function test_numeric_scale_category_scores_likert_scale_and_excludes_likert_matrix_text_and_choices(): void
    {
        $category = QuestionCategory::create([
            'academic_year_id' => $this->academicYear->id,
            'year_level' => '1st',
            'name' => 'numeric_with_matrix_and_scale',
            'display_name' => 'Numeric Scale With Mixed Items',
            'display_order' => 1,
            'scale_type' => 'numeric_scale',
            'scale_min' => 1,
            'scale_max' => 5,
            'is_locked' => false,
        ]);

        CategoryYearLevel::create([
            'question_category_id' => $category->id,
            'academic_year_id' => $this->academicYear->id,
            'year_level' => '1st',
            'display_order' => 1,
        ]);

        QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => 1,
            'prompt' => 'Standard numeric scale item',
            'response_type' => null,
            'is_required' => true,
        ]);

        QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => 2,
            'prompt' => 'Explicit Likert scale item (0-3)',
            'response_type' => 'likert_scale',
            'response_config' => [
                'scale_min' => 0,
                'scale_max' => 3,
                'scale_labels' => ['0' => 'Never', '3' => 'Always'],
            ],
            'is_required' => true,
        ]);

        QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => 3,
            'prompt' => 'Likert matrix item (must not be summed)',
            'response_type' => 'likert_matrix',
            'response_config' => [
                'scale_min' => 1,
                'scale_max' => 5,
                'rows' => [
                    ['key' => 'r1', 'label' => 'Matrix statement A'],
                    ['key' => 'r2', 'label' => 'Matrix statement B'],
                ],
            ],
            'is_required' => true,
        ]);

        QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => 4,
            'prompt' => 'Short text note',
            'response_type' => 'text',
            'is_required' => true,
        ]);

        QuestionItem::create([
            'question_category_id' => $category->id,
            'item_number' => 5,
            'prompt' => 'Multiple choice item',
            'response_type' => 'multiple_choice',
            'options' => ['Yes', 'No'],
            'is_required' => true,
        ]);

        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => $this->academicYear->label,
            'year_level' => '1st',
            'consent_given_at' => now(),
            'started_at' => now()->subMinutes(5),
            'submitted_at' => now(),
        ]);

        InventoryResponse::create(['inventory_submission_id' => $submission->id, 'category' => 'numeric_with_matrix_and_scale', 'item_number' => 1, 'response_value' => '4']);
        InventoryResponse::create(['inventory_submission_id' => $submission->id, 'category' => 'numeric_with_matrix_and_scale', 'item_number' => 2, 'response_value' => '3']);
        InventoryResponse::create(['inventory_submission_id' => $submission->id, 'category' => 'numeric_with_matrix_and_scale', 'item_number' => 3, 'response_value' => '{"r1":"5","r2":"5"}']);
        InventoryResponse::create(['inventory_submission_id' => $submission->id, 'category' => 'numeric_with_matrix_and_scale', 'item_number' => 4, 'response_value' => '99']);
        InventoryResponse::create(['inventory_submission_id' => $submission->id, 'category' => 'numeric_with_matrix_and_scale', 'item_number' => 5, 'response_value' => 'Yes']);

        app(InventoryScoringService::class)->computeScores($submission);

        $score = InventoryScore::where('inventory_submission_id', $submission->id)
            ->where('category_name', 'numeric_with_matrix_and_scale')
            ->whereNull('subscale_name')
            ->firstOrFail();

        // Only Q1 (4) + Q2 likert_scale (3) = 7; Q3 matrix (5+5=10), Q4 text ("99"), Q5 choice excluded.
        $this->assertSame(7, (int) $score->raw_score);

        // Matrix response remains saved & readable
        $savedMatrix = InventoryResponse::where('inventory_submission_id', $submission->id)
            ->where('category', 'numeric_with_matrix_and_scale')
            ->where('item_number', 3)
            ->firstOrFail();
        $this->assertSame(['r1' => '5', 'r2' => '5'], json_decode($savedMatrix->response_value, true));
    }
}
