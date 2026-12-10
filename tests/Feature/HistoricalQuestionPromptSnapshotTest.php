<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AssessmentSchedule;
use App\Models\Department;
use App\Models\InventoryResponse;
use App\Models\InventoryScore;
use App\Models\InventorySubmission;
use App\Models\Program;
use App\Models\QuestionCategory;
use App\Models\QuestionItem;
use App\Models\ResponseQualityAssessment;
use App\Models\User;
use Database\Seeders\MockStudentResponseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HistoricalQuestionPromptSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $academicYear;
    private Department $dept;
    private Program $program;
    private User $admin;
    private User $counselor;
    private User $student;
    private QuestionCategory $category;
    private QuestionItem $item1;
    private QuestionItem $item2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->academicYear = AcademicYear::create([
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
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->counselor = User::factory()->create([
            'role' => 'guidance_counselor',
            'department_id' => $this->dept->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->student = User::factory()->create([
            'role' => 'student',
            'department_id' => $this->dept->id,
            'program_id' => $this->program->id,
            'program' => 'BSIT',
            'is_irregular' => false,
            'year_level' => '1st',
            'inventory_year_level' => '1st',
            'section' => '1-1',
            'year_level_confirmed' => true,
            'confirmed_academic_year_id' => $this->academicYear->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        AssessmentSchedule::create([
            'academic_year_id' => $this->academicYear->id,
            'department_id' => $this->dept->id,
            'program_id' => $this->program->id,
            'year_level' => '1st',
            'open_date' => now()->subDay()->toDateString(),
            'open_time' => '00:00:00',
            'close_date' => now()->addDays(7)->toDateString(),
            'close_time' => '23:59:59',
        ]);

        $this->category = QuestionCategory::create([
            'academic_year_id' => $this->academicYear->id,
            'name' => 'dass21',
            'label' => 'Depression Anxiety Stress Scales (DASS-21)',
            'scale_type' => 'numeric_scale',
            'scale_min' => 0,
            'scale_max' => 3,
            'display_order' => 1,
        ]);

        $this->category->yearLevelAssignments()->create([
            'year_level' => '1st',
            'display_order' => 1,
        ]);

        $this->item1 = QuestionItem::create([
            'question_category_id' => $this->category->id,
            'item_number' => 1,
            'prompt' => 'Original prompt one presented to student',
        ]);

        $this->item2 = QuestionItem::create([
            'question_category_id' => $this->category->id,
            'item_number' => 2,
            'prompt' => 'Original prompt two presented to student',
        ]);
    }

    public function test_draft_and_completed_responses_capture_and_preserve_original_prompt_after_question_edit(): void
    {
        // Step 1: Student visits inventory to create a draft, then autosaves section
        $this->actingAs($this->student)->get(route('inventory.index'))->assertOk();

        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'dass21',
                'responses' => [
                    'dass21' => [
                        1 => '1',
                        2 => '2',
                    ],
                ],
                'timings' => [
                    'dass21' => [
                        1 => 2500,
                        2 => 3000,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $draft = InventorySubmission::where('user_id', $this->student->id)->firstOrFail();
        $this->assertNull($draft->submitted_at);

        $resp1 = InventoryResponse::where('inventory_submission_id', $draft->id)->where('item_number', 1)->firstOrFail();
        $this->assertSame('Original prompt one presented to student', $resp1->question_prompt);
        $this->assertFalse($resp1->prompt_is_reconstructed);

        // Step 2: Admin edits the Question Library prompts while draft is still open
        $this->item1->update(['prompt' => 'Edited question one in Question Library']);
        $this->item2->update(['prompt' => 'Edited question two in Question Library']);

        // Step 3: Student updates draft answer for item 1 and submits inventory
        $this->actingAs($this->student)
            ->post(route('inventory.store'), [
                'consent_checkbox' => '1',
                'signature_type' => 'typed',
                'signature_data' => 'Test Student',
                'responses' => [
                    'dass21' => [
                        1 => '3',
                        2 => '2',
                    ],
                ],
                'timings' => [
                    'dass21' => [
                        1 => 2500,
                        2 => 3000,
                    ],
                ],
            ])
            ->assertOk()
            ->assertSee('Thank You');

        $submission = $draft->fresh();
        $this->assertNotNull($submission->submitted_at);

        $savedResp1 = InventoryResponse::where('inventory_submission_id', $submission->id)->where('item_number', 1)->firstOrFail();
        $this->assertSame('3', $savedResp1->response_value);
        // Original captured snapshot is preserved despite answer update and Question Library edit
        $this->assertSame('Original prompt one presented to student', $savedResp1->question_prompt);
        $this->assertFalse($savedResp1->prompt_is_reconstructed);

        // Student history view shows captured snapshot without reconstructed badge
        $studentHistory = $this->actingAs($this->student)->get(route('inventory.history.show', $submission->id));
        $studentHistory->assertOk();
        $studentHistory->assertSee('Original prompt one presented to student');
        $studentHistory->assertDontSee('Edited question one in Question Library');
        $studentHistory->assertDontSee('Reconstructed from Question Library');

        // Staff submission verification view shows captured snapshot
        $staffReview = $this->actingAs($this->counselor)->get(route('staff.inventory.show', $submission->id));
        $staffReview->assertOk();
        $staffReview->assertSee('Original prompt one presented to student');
        $staffReview->assertDontSee('Edited question one in Question Library');
        $staffReview->assertDontSee('Reconstructed from Question Library');

        // Staff student profile view shows captured snapshot
        $staffStudent = $this->actingAs($this->counselor)->get(route('staff.students.show', ['student' => $this->student->id, 'tab' => 'responses']));
        $staffStudent->assertOk();
        $staffStudent->assertSee('Original prompt one presented to student');
        $staffStudent->assertDontSee('Edited question one in Question Library');

        // Historical academic year records view shows captured snapshot
        $histView = $this->actingAs($this->admin)->get(route('institution.academic-years.records.show', [
            'academic_year' => $this->academicYear->id,
            'submission' => $submission->id,
        ]));
        $histView->assertOk();
        $histView->assertSee('Original prompt one presented to student');
        $histView->assertDontSee('Edited question one in Question Library');
        $histView->assertDontSee('Reconstructed from Question Library');

        // PDF view renders cleanly with stored scores
        $pdfHtml = view('pdf.inventory-submission', [
            'submission' => $submission->load(['user.structuredProgram.department', 'scores']),
            'scoresByCategory' => $submission->scores->groupBy('category_name'),
            'categories' => collect([$this->category]),
        ])->render();
        $this->assertStringContainsString('Assessment Results &amp; Scores', $pdfHtml);
    }

    public function test_legacy_and_reconstructed_responses_render_safely_and_are_distinguishable(): void
    {
        $legacySubmission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => $this->academicYear->label,
            'year_level' => '1st',
            'status' => 'completed',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
        ]);

        // Legacy row with NULL snapshot
        $nullPromptResp = InventoryResponse::create([
            'inventory_submission_id' => $legacySubmission->id,
            'category' => 'dass21',
            'item_number' => 1,
            'response_value' => '1',
            'question_prompt' => null,
            'prompt_is_reconstructed' => false,
        ]);

        // Reconstructed row flagged as prompt_is_reconstructed = true
        $reconstructedResp = InventoryResponse::create([
            'inventory_submission_id' => $legacySubmission->id,
            'category' => 'dass21',
            'item_number' => 2,
            'response_value' => '2',
            'question_prompt' => 'Reconstructed wording for item two',
            'prompt_is_reconstructed' => true,
        ]);

        $resolvedNull = $nullPromptResp->resolvePrompt($this->item1->prompt);
        $this->assertSame('Original prompt one presented to student', $resolvedNull['prompt']);
        $this->assertFalse($resolvedNull['is_snapshot']);
        $this->assertTrue($resolvedNull['is_reconstructed']);

        $resolvedReconstructed = $reconstructedResp->resolvePrompt($this->item2->prompt);
        $this->assertSame('Reconstructed wording for item two', $resolvedReconstructed['prompt']);
        $this->assertFalse($resolvedReconstructed['is_snapshot']);
        $this->assertTrue($resolvedReconstructed['is_reconstructed']);

        // Staff and historical views display the fallback/reconstructed text with provenance indicator
        $histView = $this->actingAs($this->admin)->get(route('institution.academic-years.records.show', [
            'academic_year' => $this->academicYear->id,
            'submission' => $legacySubmission->id,
        ]));
        $histView->assertOk();
        $histView->assertSee('Original prompt one presented to student');
        $histView->assertSee('Reconstructed wording for item two');
        $histView->assertSee('Reconstructed from Question Library');

        $staffReview = $this->actingAs($this->counselor)->get(route('staff.inventory.show', $legacySubmission->id));
        $staffReview->assertOk();
        $staffReview->assertSee('Reconstructed from Question Library');

        $studentHistory = $this->actingAs($this->student)->get(route('inventory.history.show', $legacySubmission->id));
        $studentHistory->assertOk();
        $studentHistory->assertSee('Reconstructed from Question Library');
    }

    public function test_mock_seeder_captures_prompt_snapshots(): void
    {
        $this->seed(MockStudentResponseSeeder::class);

        $seededWithPrompt = InventoryResponse::whereNotNull('question_prompt')
            ->where('prompt_is_reconstructed', false)
            ->count();

        $this->assertGreaterThan(0, $seededWithPrompt);
    }

    public function test_repeated_draft_autosave_and_draft_restoration_preserve_original_snapshot(): void
    {
        $this->actingAs($this->student)->get(route('inventory.index'))->assertOk();

        // First autosave captures original prompt
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'dass21',
                'responses' => [
                    'dass21' => [
                        1 => '1',
                        2 => '2',
                    ],
                ],
                'timings' => [
                    'dass21' => [
                        1 => 2000,
                        2 => 2500,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $draft = InventorySubmission::where('user_id', $this->student->id)->firstOrFail();
        $firstResp = InventoryResponse::where('inventory_submission_id', $draft->id)
            ->where('item_number', 1)
            ->firstOrFail();

        $this->assertSame('Original prompt one presented to student', $firstResp->question_prompt);
        $this->assertFalse($firstResp->prompt_is_reconstructed);

        // Edit Question Library prompt between autosaves
        $this->item1->update(['prompt' => 'Updated prompt one after first autosave']);

        // Second autosave updates answer value without overwriting original prompt snapshot
        $this->actingAs($this->student)
            ->postJson(route('inventory.validate-section'), [
                'category' => 'dass21',
                'responses' => [
                    'dass21' => [
                        1 => '3',
                        2 => '0',
                    ],
                ],
                'timings' => [
                    'dass21' => [
                        1 => 2200,
                        2 => 2600,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $secondResp = $firstResp->fresh();
        $this->assertSame('3', $secondResp->response_value);
        $this->assertSame('Original prompt one presented to student', $secondResp->question_prompt);
        $this->assertFalse($secondResp->prompt_is_reconstructed);

        // Restoring draft via GET /inventory preserves stored snapshot
        $this->actingAs($this->student)->get(route('inventory.index'))->assertOk();

        $restoredResp = $firstResp->fresh();
        $this->assertSame('3', $restoredResp->response_value);
        $this->assertSame('Original prompt one presented to student', $restoredResp->question_prompt);
        $this->assertFalse($restoredResp->prompt_is_reconstructed);
    }

    public function test_legacy_response_with_missing_or_deleted_question_item_renders_fallback_without_reconstructed_badge(): void
    {
        $legacySubmission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => $this->academicYear->label,
            'year_level' => '1st',
            'status' => 'completed',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
        ]);

        // Legacy response referencing a deleted/nonexistent question item (99)
        $orphanResp = InventoryResponse::create([
            'inventory_submission_id' => $legacySubmission->id,
            'category' => 'dass21',
            'item_number' => 99,
            'response_value' => '2',
            'question_prompt' => null,
            'prompt_is_reconstructed' => false,
        ]);

        $resolved = $orphanResp->resolvePrompt(null, 'Question prompt unavailable');
        $this->assertSame('Question prompt unavailable', $resolved['prompt']);
        $this->assertFalse($resolved['is_snapshot']);
        $this->assertFalse($resolved['is_reconstructed']);

        $histView = $this->actingAs($this->admin)->get(route('institution.academic-years.records.show', [
            'academic_year' => $this->academicYear->id,
            'submission' => $legacySubmission->id,
        ]));
        $histView->assertOk();
        $histView->assertSee('Item #99');
        $histView->assertSee('2');
        $histView->assertDontSee('Reconstructed from Question Library');

        $staffReview = $this->actingAs($this->counselor)->get(route('staff.inventory.show', $legacySubmission->id));
        $staffReview->assertOk();
        $staffReview->assertSee('Question prompt not found');
        $staffReview->assertDontSee('Reconstructed from Question Library');

        $studentHistory = $this->actingAs($this->student)->get(route('inventory.history.show', $legacySubmission->id));
        $studentHistory->assertOk();
        $studentHistory->assertSee('Question prompt unavailable');
        $studentHistory->assertDontSee('Reconstructed from Question Library');
    }

    public function test_editing_question_library_prompt_does_not_alter_stored_scores_quality_assessments_or_responses(): void
    {
        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => $this->academicYear->label,
            'year_level' => '1st',
            'status' => 'completed',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
            'quality_classification' => 'ACCEPTABLE',
        ]);

        $resp1 = InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'dass21',
            'item_number' => 1,
            'response_value' => '2',
            'question_prompt' => 'Original prompt one presented to student',
            'prompt_is_reconstructed' => false,
        ]);

        $score = InventoryScore::create([
            'inventory_submission_id' => $submission->id,
            'category_name' => 'dass21',
            'subscale_name' => 'depression',
            'raw_score' => 10,
            'scaled_score' => 20,
            'severity_label' => 'Moderate',
        ]);

        $assessment = ResponseQualityAssessment::create([
            'inventory_submission_id' => $submission->id,
            'classification' => 'ACCEPTABLE',
            'flag_reasons' => [],
            'metrics' => ['speed' => ['avg_seconds_per_item' => 4.2]],
            'version' => 1,
            'assessed_at' => now(),
        ]);

        // Edit Question Library prompts and view historical/review pages
        $this->item1->update(['prompt' => 'Changed prompt one in Question Library']);
        $this->item2->update(['prompt' => 'Changed prompt two in Question Library']);

        $this->actingAs($this->counselor)->get(route('staff.inventory.show', $submission->id))->assertOk();
        $this->actingAs($this->student)->get(route('inventory.history.show', $submission->id))->assertOk();
        $this->actingAs($this->admin)->get(route('institution.academic-years.records.show', [
            'academic_year' => $this->academicYear->id,
            'submission' => $submission->id,
        ]))->assertOk();

        // Database records remain completely unchanged
        $freshScore = $score->fresh();
        $this->assertSame(10, $freshScore->raw_score);
        $this->assertSame(20, $freshScore->scaled_score);
        $this->assertSame('Moderate', $freshScore->severity_label);

        $freshAssessment = $assessment->fresh();
        $this->assertSame('ACCEPTABLE', $freshAssessment->classification);
        $this->assertSame([], $freshAssessment->flag_reasons);
        $this->assertSame(['speed' => ['avg_seconds_per_item' => 4.2]], $freshAssessment->metrics);
        $this->assertSame(1, $freshAssessment->version);

        $freshResp = $resp1->fresh();
        $this->assertSame('2', $freshResp->response_value);
        $this->assertSame('Original prompt one presented to student', $freshResp->question_prompt);
        $this->assertFalse($freshResp->prompt_is_reconstructed);
    }
}
