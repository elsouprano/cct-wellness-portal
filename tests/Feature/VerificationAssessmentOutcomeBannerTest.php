<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Department;
use App\Models\InventoryFlag;
use App\Models\InventoryResponse;
use App\Models\InventoryScore;
use App\Models\InventorySubmission;
use App\Models\Program;
use App\Models\ResponseQualityAssessment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerificationAssessmentOutcomeBannerTest extends TestCase
{
    use RefreshDatabase;

    private User $director;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        AcademicYear::create([
            'label' => '2026-2027',
            'is_current' => true,
        ]);

        $dept = Department::create(['name' => 'School of Computer Studies']);
        $program = Program::create([
            'department_id' => $dept->id,
            'name' => 'Bachelor of Science in Information Technology',
            'code' => 'BSIT',
        ]);

        $this->director = User::factory()->create([
            'role' => 'system_admin',
            'first_name' => 'Ma. Kimberlei Fae',
            'last_name' => 'Besmonte',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->student = User::factory()->create([
            'role' => 'student',
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'student_id' => '2026000101',
            'department_id' => $dept->id,
            'program_id' => $program->id,
            'program' => 'BSIT',
            'year_level' => '1st',
            'year_level_confirmed' => true,
            'section' => '1-1',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_no_counseling_referral_indicated_when_normal_and_verification_complete(): void
    {
        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => '2026-2027',
            'year_level' => '1st',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
            'quality_classification' => 'FOR REVIEW',
        ]);

        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'dass21',
            'item_number' => 1,
            'response_value' => '0',
        ]);

        InventoryScore::create([
            'inventory_submission_id' => $submission->id,
            'category_name' => 'dass21',
            'subscale_name' => 'depression',
            'raw_score' => 2,
            'scaled_score' => 4,
            'severity_label' => 'Normal',
        ]);

        ResponseQualityAssessment::create([
            'inventory_submission_id' => $submission->id,
            'classification' => 'FOR REVIEW',
            'speed_status' => 'flagged',
            'straight_line_status' => 'normal',
            'contradiction_status' => 'normal',
            'flag_reasons' => ['Fast completion'],
            'metrics' => ['speed' => ['avg_seconds_per_item' => 0.8, 'total_duration_seconds' => 30]],
            'version' => 1,
            'assessed_at' => now(),
        ]);

        InventoryFlag::create([
            'inventory_submission_id' => $submission->id,
            'flag_type' => 'speed',
            'severity' => 'mild',
            'is_reviewed' => true,
            'reviewed_by' => $this->director->id,
            'reviewed_at' => now(),
            'reviewer_notes' => 'Confirmed genuine answers during check-in.',
        ]);

        $response = $this->actingAs($this->director)->get(route('staff.inventory.show', $submission));
        $response->assertOk();
        $response->assertSee('data-outcome-state="no_referral"', false);
        $response->assertSee('No Counseling Referral Indicated');
        $response->assertSee('data-verification-state="verified"', false);
        $response->assertSee('Quality Verification Completed');
        $response->assertSee('final counseling decisions always rest with counselor professional judgment');
    }

    public function test_counseling_followup_recommended_when_concern_detected(): void
    {
        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => '2026-2027',
            'year_level' => '1st',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
            'quality_classification' => 'ACCEPTABLE',
        ]);

        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'dass21',
            'item_number' => 1,
            'response_value' => '3',
        ]);

        InventoryScore::create([
            'inventory_submission_id' => $submission->id,
            'category_name' => 'dass21',
            'subscale_name' => 'anxiety',
            'raw_score' => 9,
            'scaled_score' => 18,
            'severity_label' => 'Severe',
        ]);

        ResponseQualityAssessment::create([
            'inventory_submission_id' => $submission->id,
            'classification' => 'ACCEPTABLE',
            'speed_status' => 'normal',
            'straight_line_status' => 'normal',
            'contradiction_status' => 'normal',
            'flag_reasons' => [],
            'metrics' => ['speed' => ['avg_seconds_per_item' => 4.0, 'total_duration_seconds' => 120]],
            'version' => 1,
            'assessed_at' => now(),
        ]);

        $response = $this->actingAs($this->director)->get(route('staff.inventory.show', $submission));
        $response->assertOk();
        $response->assertSee('data-outcome-state="follow_up_recommended"', false);
        $response->assertSee('Counseling Follow-up Recommended');
        $response->assertSee('DASS-21 Anxiety (Severe)');
        $response->assertSee('data-verification-state="clear"', false);
        $response->assertSee('No Quality Flags Detected');
    }

    public function test_response_verification_pending_when_scores_normal_but_quality_flag_unreviewed(): void
    {
        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => '2026-2027',
            'year_level' => '1st',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
            'quality_classification' => 'FOR REVIEW',
        ]);

        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'dass21',
            'item_number' => 1,
            'response_value' => '0',
        ]);

        InventoryScore::create([
            'inventory_submission_id' => $submission->id,
            'category_name' => 'dass21',
            'subscale_name' => 'stress',
            'raw_score' => 1,
            'scaled_score' => 2,
            'severity_label' => 'Normal',
        ]);

        ResponseQualityAssessment::create([
            'inventory_submission_id' => $submission->id,
            'classification' => 'FOR REVIEW',
            'speed_status' => 'flagged',
            'straight_line_status' => 'normal',
            'contradiction_status' => 'normal',
            'flag_reasons' => ['Fast completion'],
            'metrics' => ['speed' => ['avg_seconds_per_item' => 0.7, 'total_duration_seconds' => 20]],
            'version' => 1,
            'assessed_at' => now(),
        ]);

        InventoryFlag::create([
            'inventory_submission_id' => $submission->id,
            'flag_type' => 'speed',
            'severity' => 'mild',
            'is_reviewed' => false,
        ]);

        $response = $this->actingAs($this->director)->get(route('staff.inventory.show', $submission));
        $response->assertOk();
        $response->assertSee('data-outcome-state="verification_pending"', false);
        $response->assertSee('Response Verification Pending');
        $response->assertSee('overall review is not yet finalized');
        $response->assertSee('data-verification-state="pending"', false);
        $response->assertSee('Quality flags are not psychological diagnoses.');
        $response->assertDontSee('No Counseling Referral Indicated');
    }

    public function test_assessment_incomplete_and_uninterpreted_zero_score_cannot_receive_green_outcome(): void
    {
        // Case A: Unsubmitted draft -> Assessment Incomplete
        $draft = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => '2026-2027',
            'year_level' => '1st',
            'started_at' => now()->subMinutes(5),
            'submitted_at' => null,
        ]);

        $draftRes = $this->actingAs($this->director)->get(route('staff.inventory.show', $draft));
        $draftRes->assertOk();
        $draftRes->assertSee('data-outcome-state="incomplete"', false);
        $draftRes->assertSee('Assessment Incomplete');
        $draftRes->assertDontSee('No Counseling Referral Indicated');

        // Case B: Submitted with raw_score = 0 but NO severity/interpretation label -> Assessment Review Required (never Green)
        $draft->update([
            'submitted_at' => now(),
            'quality_classification' => 'ACCEPTABLE',
        ]);

        ResponseQualityAssessment::create([
            'inventory_submission_id' => $draft->id,
            'classification' => 'ACCEPTABLE',
            'speed_status' => 'normal',
            'straight_line_status' => 'normal',
            'contradiction_status' => 'normal',
            'flag_reasons' => [],
            'metrics' => [],
            'version' => 1,
            'assessed_at' => now(),
        ]);

        InventoryScore::create([
            'inventory_submission_id' => $draft->id,
            'category_name' => 'custom_uninterpreted_scale',
            'subscale_name' => null,
            'raw_score' => 0,
            'severity_label' => null,
        ]);

        $zeroRes = $this->actingAs($this->director)->get(route('staff.inventory.show', $draft));
        $zeroRes->assertOk();
        $zeroRes->assertSee('data-outcome-state="review_required"', false);
        $zeroRes->assertSee('Assessment Review Required');
        $zeroRes->assertDontSee('No Counseling Referral Indicated');
    }

    public function test_separates_quality_flags_and_counseling_concerns_and_evaluates_multiple_instruments(): void
    {
        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => '2026-2027',
            'year_level' => '1st',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
            'quality_classification' => 'FOR REVIEW',
        ]);

        // DASS-21 is Normal, but a second instrument (EAT) is High + unreviewed quality flag exists
        InventoryScore::create([
            'inventory_submission_id' => $submission->id,
            'category_name' => 'dass21',
            'subscale_name' => 'depression',
            'raw_score' => 2,
            'scaled_score' => 4,
            'severity_label' => 'Normal',
        ]);

        InventoryScore::create([
            'inventory_submission_id' => $submission->id,
            'category_name' => 'eat',
            'subscale_name' => null,
            'raw_score' => 28,
            'severity_label' => 'High Concern',
        ]);

        InventoryScore::create([
            'inventory_submission_id' => $submission->id,
            'category_name' => 'learning_style',
            'subscale_name' => 'Visual',
            'raw_score' => 9,
        ]);

        ResponseQualityAssessment::create([
            'inventory_submission_id' => $submission->id,
            'classification' => 'FOR REVIEW',
            'speed_status' => 'normal',
            'straight_line_status' => 'flagged',
            'contradiction_status' => 'normal',
            'flag_reasons' => ['Repetitive answers'],
            'metrics' => ['speed' => ['avg_seconds_per_item' => 3.5, 'total_duration_seconds' => 110]],
            'version' => 1,
            'assessed_at' => now(),
        ]);

        InventoryFlag::create([
            'inventory_submission_id' => $submission->id,
            'flag_type' => 'straight_line',
            'category' => 'eat',
            'severity' => 'mild',
            'is_reviewed' => false,
        ]);

        $response = $this->actingAs($this->director)->get(route('staff.inventory.show', $submission));
        $response->assertOk();

        // Outcome reflects elevated EAT concern while response verification remains a distinct Pending indicator
        $response->assertSee('data-outcome-state="follow_up_recommended"', false);
        $response->assertSee('Counseling Follow-up Recommended');
        $response->assertSee('High Concern');
        $response->assertSee('data-verification-state="pending"', false);
        $response->assertSee('Verification Pending (1 unreviewed)');
    }

    public function test_headsss_item_8_alone_does_not_trigger_red_and_preserves_original_answers(): void
    {
        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => '2026-2027',
            'year_level' => '1st',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
            'quality_classification' => 'ACCEPTABLE',
        ]);

        InventoryScore::create([
            'inventory_submission_id' => $submission->id,
            'category_name' => 'dass21',
            'subscale_name' => 'depression',
            'raw_score' => 1,
            'scaled_score' => 2,
            'severity_label' => 'Normal',
        ]);

        // Informational profile + HEADSSS Item 8 = Oo only
        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'profile',
            'item_number' => 1,
            'response_value' => 'No',
        ]);

        $headsss8 = InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'rapid_headsss',
            'item_number' => 8,
            'response_value' => 'Oo',
        ]);

        ResponseQualityAssessment::create([
            'inventory_submission_id' => $submission->id,
            'classification' => 'ACCEPTABLE',
            'speed_status' => 'normal',
            'straight_line_status' => 'normal',
            'contradiction_status' => 'normal',
            'flag_reasons' => [],
            'metrics' => [],
            'version' => 1,
            'assessed_at' => now(),
        ]);

        $response = $this->actingAs($this->director)->get(route('staff.inventory.show', $submission));
        $response->assertOk();
        $response->assertSee('data-outcome-state="no_referral"', false);
        $response->assertSee('No Counseling Referral Indicated');
        $response->assertDontSee('Counseling Follow-up Recommended');

        // Original response remains untouched
        $this->assertSame('Oo', $headsss8->fresh()->response_value);
    }

    public function test_headsss_items_7_and_9_trigger_assessment_review_required_not_red(): void
    {
        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => '2026-2027',
            'year_level' => '1st',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
            'quality_classification' => 'ACCEPTABLE',
        ]);

        InventoryScore::create([
            'inventory_submission_id' => $submission->id,
            'category_name' => 'dass21',
            'subscale_name' => 'anxiety',
            'raw_score' => 1,
            'scaled_score' => 2,
            'severity_label' => 'Normal',
        ]);

        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'rapid_headsss',
            'item_number' => 7,
            'response_value' => 'Oo',
        ]);

        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'rapid_headsss',
            'item_number' => 9,
            'response_value' => 'Oo',
        ]);

        ResponseQualityAssessment::create([
            'inventory_submission_id' => $submission->id,
            'classification' => 'ACCEPTABLE',
            'speed_status' => 'normal',
            'straight_line_status' => 'normal',
            'contradiction_status' => 'normal',
            'flag_reasons' => [],
            'metrics' => [],
            'version' => 1,
            'assessed_at' => now(),
        ]);

        $response = $this->actingAs($this->director)->get(route('staff.inventory.show', $submission));
        $response->assertOk();
        $response->assertSee('data-outcome-state="review_required"', false);
        $response->assertSee('Assessment Review Required');
        $response->assertSee('Item #7, Item #9');
        $response->assertSee('does not indicate that a counseling concern has been detected');
        $response->assertDontSee('Counseling Follow-up Recommended');
        $response->assertDontSee('No Counseling Referral Indicated');
    }

    public function test_approved_headsss_concern_indicator_still_triggers_counseling_followup(): void
    {
        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => '2026-2027',
            'year_level' => '1st',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
            'quality_classification' => 'ACCEPTABLE',
        ]);

        InventoryScore::create([
            'inventory_submission_id' => $submission->id,
            'category_name' => 'dass21',
            'subscale_name' => 'depression',
            'raw_score' => 0,
            'scaled_score' => 0,
            'severity_label' => 'Normal',
        ]);

        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'rapid_headsss',
            'item_number' => 4,
            'response_value' => 'Oo',
        ]);

        ResponseQualityAssessment::create([
            'inventory_submission_id' => $submission->id,
            'classification' => 'ACCEPTABLE',
            'speed_status' => 'normal',
            'straight_line_status' => 'normal',
            'contradiction_status' => 'normal',
            'flag_reasons' => [],
            'metrics' => [],
            'version' => 1,
            'assessed_at' => now(),
        ]);

        $response = $this->actingAs($this->director)->get(route('staff.inventory.show', $submission));
        $response->assertOk();
        $response->assertSee('data-outcome-state="follow_up_recommended"', false);
        $response->assertSee('Counseling Follow-up Recommended');
        $response->assertSee('Rapid HEADSSS (1 concern-indicator');
    }

    public function test_normal_dass21_plus_uninterpreted_custom_instrument_produces_assessment_review_required(): void
    {
        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => '2026-2027',
            'year_level' => '1st',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
            'quality_classification' => 'ACCEPTABLE',
        ]);

        InventoryScore::create([
            'inventory_submission_id' => $submission->id,
            'category_name' => 'dass21',
            'subscale_name' => 'depression',
            'raw_score' => 1,
            'scaled_score' => 2,
            'severity_label' => 'Normal',
        ]);

        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'counselor_burnout_matrix',
            'item_number' => 1,
            'response_value' => '{"r1":"4","r2":"5"}',
        ]);

        ResponseQualityAssessment::create([
            'inventory_submission_id' => $submission->id,
            'classification' => 'ACCEPTABLE',
            'speed_status' => 'normal',
            'straight_line_status' => 'normal',
            'contradiction_status' => 'normal',
            'flag_reasons' => [],
            'metrics' => [],
            'version' => 1,
            'assessed_at' => now(),
        ]);

        $response = $this->actingAs($this->director)->get(route('staff.inventory.show', $submission));
        $response->assertOk();
        $response->assertSee('data-outcome-state="review_required"', false);
        $response->assertSee('Assessment Review Required');
        $response->assertSee('Counselor Burnout Matrix');
        $response->assertSee('data-verification-state="clear"', false);
        $response->assertDontSee('Response Verification Pending');
        $response->assertDontSee('No Counseling Referral Indicated');
    }

    public function test_summarize_aligns_with_resolve_assessment_outcome_on_headsss_item_8_and_unclassified_items(): void
    {
        // Case 1: Normal DASS-21 + Rapid HEADSSS Item 8 ('Oo') only -> summarize() stays Routine Monitoring
        $subItem8 = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => '2026-2027',
            'year_level' => '1st',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
            'quality_classification' => 'ACCEPTABLE',
        ]);
        InventoryScore::create([
            'inventory_submission_id' => $subItem8->id,
            'category_name' => 'dass21',
            'subscale_name' => 'depression',
            'raw_score' => 0,
            'scaled_score' => 0,
            'severity_label' => 'Normal',
        ]);
        InventoryResponse::create([
            'inventory_submission_id' => $subItem8->id,
            'category' => 'rapid_headsss',
            'item_number' => 8,
            'response_value' => 'Oo',
        ]);

        $summary8 = \App\Support\CounselingGuidanceHelper::summarize($subItem8);
        $this->assertSame('routine', $summary8['priority']);
        $this->assertSame('Routine Monitoring', $summary8['badge_label']);
        $this->assertSame('no_referral', $summary8['assessment_outcome']['state']);

        // Case 2: Normal DASS-21 + Rapid HEADSSS Items 7 & 9 ('Oo', unclassified) -> NOT Priority Counseling Follow-up (danger)
        $student2 = User::factory()->create([
            'role' => 'student',
            'program_id' => $this->student->program_id,
            'year_level' => '1st',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $sub79 = InventorySubmission::create([
            'user_id' => $student2->id,
            'academic_year' => '2026-2027',
            'year_level' => '1st',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
            'quality_classification' => 'ACCEPTABLE',
        ]);
        InventoryScore::create([
            'inventory_submission_id' => $sub79->id,
            'category_name' => 'dass21',
            'subscale_name' => 'depression',
            'raw_score' => 0,
            'scaled_score' => 0,
            'severity_label' => 'Normal',
        ]);
        InventoryResponse::create([
            'inventory_submission_id' => $sub79->id,
            'category' => 'rapid_headsss',
            'item_number' => 7,
            'response_value' => 'Oo',
        ]);
        InventoryResponse::create([
            'inventory_submission_id' => $sub79->id,
            'category' => 'rapid_headsss',
            'item_number' => 9,
            'response_value' => 'Oo',
        ]);

        $summary79 = \App\Support\CounselingGuidanceHelper::summarize($sub79);
        $this->assertSame('check_in', $summary79['priority']);
        $this->assertSame('warning', $summary79['badge_variant']);
        $this->assertNotSame('Priority Counseling Follow-up', $summary79['badge_label']);
        $this->assertSame('review_required', $summary79['assessment_outcome']['state']);

        // Case 3: Two configured concern items (Items 4 & 12) -> Priority Counseling Follow-up + follow_up_recommended
        $student3 = User::factory()->create([
            'role' => 'student',
            'program_id' => $this->student->program_id,
            'year_level' => '1st',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $sub412 = InventorySubmission::create([
            'user_id' => $student3->id,
            'academic_year' => '2026-2027',
            'year_level' => '1st',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
            'quality_classification' => 'ACCEPTABLE',
        ]);
        InventoryResponse::create([
            'inventory_submission_id' => $sub412->id,
            'category' => 'rapid_headsss',
            'item_number' => 4,
            'response_value' => 'Oo',
        ]);
        InventoryResponse::create([
            'inventory_submission_id' => $sub412->id,
            'category' => 'rapid_headsss',
            'item_number' => 12,
            'response_value' => 'Oo',
        ]);

        $summary412 = \App\Support\CounselingGuidanceHelper::summarize($sub412);
        $this->assertSame('priority', $summary412['priority']);
        $this->assertSame('Priority Counseling Follow-up', $summary412['badge_label']);
        $this->assertSame('follow_up_recommended', $summary412['assessment_outcome']['state']);
    }
}
