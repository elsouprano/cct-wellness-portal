<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AssessmentSchedule;
use App\Models\Department;
use App\Models\InventoryResponse;
use App\Models\InventoryScore;
use App\Models\InventorySubmission;
use App\Models\InterpretationRange;
use App\Models\Program;
use App\Models\QuestionCategory;
use App\Models\QuestionItem;
use App\Models\User;
use App\Services\InventoryScoringService;
use App\Services\ResponseQualityAssessmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IrregularAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private function createAcademicSetup(string $label = '2026-2027'): array
    {
        $ay = AcademicYear::create([
            'label' => $label,
            'is_current' => true,
        ]);

        $dept = Department::create([
            'name' => 'School of Computing',
            'code' => 'SOC',
        ]);

        $program = Program::create([
            'department_id' => $dept->id,
            'name' => 'BS Information Technology',
            'code' => 'BSIT',
        ]);

        return [$ay, $dept, $program];
    }

    private function createCategoryWithItems(
        AcademicYear $ay,
        string $yearLevel,
        string $name = 'DASS21',
        int $itemCount = 2
    ): QuestionCategory {
        $cat = QuestionCategory::create([
            'academic_year_id' => $ay->id,
            'year_level' => $yearLevel,
            'name' => $name,
            'display_name' => $name . ' (' . $yearLevel . ')',
            'display_order' => 1,
            'scale_type' => 'numeric_scale',
            'scale_min' => 0,
            'scale_max' => 3,
        ]);

        for ($i = 1; $i <= $itemCount; $i++) {
            QuestionItem::create([
                'question_category_id' => $cat->id,
                'item_number' => $i,
                'prompt' => "{$yearLevel} question {$i}",
                'is_required' => true,
            ]);
        }

        InterpretationRange::create([
            'question_category_id' => $cat->id,
            'subscale_name' => null,
            'min_score' => 0,
            'max_score' => 100,
            'label' => "Normal ({$yearLevel})",
            'color_tag' => 'green',
            'severity_label' => 'Normal',
            'interpretation' => "Normal ({$yearLevel})",
        ]);

        return $cat;
    }

    private function validSisPayload(array $overrides = []): array
    {
        return array_merge([
            'nickname' => 'Alex',
            'sex' => 'Male',
            'place_of_birth' => 'Tagaytay City',
            'birthdate' => '2005-05-10',
            'civil_status' => 'Single',
            'address_line1' => '123 Main St',
            'city' => 'Tagaytay City',
            'province' => 'Cavite',
            'citizenship' => 'Filipino',
            'religion' => 'Catholic',
            'course' => 'BS Information Technology',
            'student_number' => '2025-0001',
            'section' => '',
            'type_of_student' => 'Old Student',
            'school_year_admitted' => '2025-2026',
            'phone' => '09171234567',
            'personal_email' => 'alex.personal@example.com',
            'school_email' => 'alex@cct.edu.ph',
            'is_working_student' => 'No',
            'employment_status' => 'N/A',
            'company_name' => 'N/A',
            'company_address' => 'N/A',
            'elementary_school' => 'Tagaytay Elem',
            'elementary_year_graduated' => '2017',
            'secondary_school' => 'Tagaytay High',
            'secondary_year_graduated' => '2023',
            'attended_als' => 'No',
            'als_school' => 'N/A',
            'als_year_graduated' => 'N/A',
            'tertiary_school' => 'N/A',
            'tertiary_last_year_attended' => 'N/A',
            'course_choice' => 'First Choice',
            'special_status' => 'Not Applicable',
            'disability_type' => 'Not Applicable',
            'hospitalized_before' => 'No',
            'hospitalization_cause' => 'N/A',
            'family_medical_conditions' => ['None that I know of.'],
            'smoking_frequency' => 'Never',
            'liquor_frequency' => 'Never',
            'coffee_frequency' => 'Seldom',
            'prohibited_drugs_frequency' => 'Never',
            'psych_consultation_before' => 'No',
            'psych_consultation_date' => 'N/A',
            'psych_consultation_reason' => 'N/A',
            'residence_nature' => "Parents' house",
            'residence_ownership' => 'Owned',
            'boarding_house_address' => 'N/A',
            'family_setup' => 'Living with both parents',
            'one_parent_reason' => 'N/A',
            'living_with_relatives_relation' => 'N/A',
            'father_name' => 'Father Name',
            'father_age' => '50',
            'father_contact' => '09171111111',
            'father_email' => '',
            'father_education' => 'College',
            'father_occupation' => 'Engineer',
            'mother_name' => 'Mother Name',
            'mother_age' => '48',
            'mother_contact' => '09172222222',
            'mother_email' => '',
            'mother_education' => 'College',
            'mother_occupation' => 'Teacher',
            'emergency_contact_name' => 'Mother Name',
            'emergency_relationship' => 'Mother',
            'emergency_contact_number' => '09172222222',
            'emergency_email' => 'mother@example.com',
            'emergency_address' => '123 Main St',
            'siblings_names' => 'None',
            'siblings_ages' => 'N/A',
            'siblings_education_occupation' => 'N/A',
            'family_monthly_income' => 'PhP 20,001- 30,000',
            'interests_hobbies_skills' => 'Reading',
            'awards_recognitions' => 'None',
            'cct_org_member' => 'No',
            'cct_org_name' => 'N/A',
            'strengths_traits' => 'Diligent',
            'traits_to_change' => 'Procrastination',
            'personal_goals' => 'Graduate',
            'happiness_source' => 'Family',
            'worries_difficulties' => 'None',
            'college_success_plan' => 'Study consistently',
            'close_friend_name' => 'Sam',
            'guidance_concerns' => ['Academics'],
            'guidance_concerns_explanation' => 'Study habits',
            'residence_google_maps_link' => 'https://maps.google.com/?q=tagaytay',
        ], $overrides);
    }

    public function test_irregular_student_can_submit_sis_without_section_and_keeps_null_section(): void
    {
        [$ay, , $program] = $this->createAcademicSetup();
        $this->createCategoryWithItems($ay, '3rd');

        $student = User::factory()->create([
            'role' => 'student',
            'program_id' => $program->id,
            'program' => $program->code,
            'year_level' => '2nd',
            'section' => null,
            'is_irregular' => true,
            'inventory_year_level' => '3rd',
            'confirmed_academic_year_id' => $ay->id,
            'needs_section_confirmation' => false,
        ]);

        AssessmentSchedule::create([
            'academic_year_id' => $ay->id,
            'year_level' => '3rd',
            'program_id' => $program->id,
            'open_date' => now()->subDay()->toDateString(),
            'open_time' => '00:00',
            'close_date' => now()->addDay()->toDateString(),
            'close_time' => '23:59',
        ]);

        $this->actingAs($student)->get(route('inventory.index'))->assertOk()->assertDontSee('name="sis[', false);

        $response = $this->actingAs($student)->postJson(route('inventory.validate-section'), [
            'category' => 'consent',
            'consent_checkbox' => 'on',
            'signature_type' => 'typed',
            'signature_data' => $student->first_name . ' ' . $student->last_name,
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        $student->refresh();
        $this->assertNull($student->section);
        $this->assertTrue($student->is_irregular);
    }

    public function test_regular_student_completes_inventory_without_sis_and_preserves_section(): void
    {
        [$ay, , $program] = $this->createAcademicSetup();
        $this->createCategoryWithItems($ay, '2nd');

        $student = User::factory()->create([
            'role' => 'student',
            'program_id' => $program->id,
            'program' => $program->code,
            'year_level' => '2nd',
            'section' => '2-1',
            'is_irregular' => false,
            'inventory_year_level' => '2nd',
            'confirmed_academic_year_id' => $ay->id,
            'needs_section_confirmation' => false,
        ]);

        AssessmentSchedule::create([
            'academic_year_id' => $ay->id,
            'year_level' => '2nd',
            'program_id' => $program->id,
            'open_date' => now()->subDay()->toDateString(),
            'open_time' => '00:00',
            'close_date' => now()->addDay()->toDateString(),
            'close_time' => '23:59',
        ]);

        $this->actingAs($student)->get(route('inventory.index'))->assertOk()->assertDontSee('name="sis[', false);

        $sisRemovedResponse = $this->actingAs($student)->postJson(route('inventory.validate-section'), [
            'category' => 'student_information_sheet',
            'sis' => $this->validSisPayload(['section' => '']),
        ]);

        $sisRemovedResponse->assertStatus(400);
        $this->assertSame('2-1', $student->fresh()->section);
    }

    public function test_old_draft_with_responses_is_preserved_and_not_mixed_with_new_inventory_year(): void
    {
        [$ay, , $program] = $this->createAcademicSetup();
        $this->createCategoryWithItems($ay, '2nd', 'DASS21');
        $this->createCategoryWithItems($ay, '3rd', 'ERQ');

        $student = User::factory()->create([
            'role' => 'student',
            'program_id' => $program->id,
            'program' => $program->code,
            'year_level' => '2nd',
            'section' => null,
            'is_irregular' => true,
            'inventory_year_level' => '3rd',
            'confirmed_academic_year_id' => $ay->id,
            'needs_section_confirmation' => false,
        ]);

        AssessmentSchedule::create([
            'academic_year_id' => $ay->id,
            'year_level' => '3rd',
            'program_id' => $program->id,
            'open_date' => now()->subDay()->toDateString(),
            'open_time' => '00:00',
            'close_date' => now()->addDay()->toDateString(),
            'close_time' => '23:59',
        ]);

        $draft = InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $ay->label,
            'year_level' => '2nd',
            'started_at' => now()->subHour(),
            'submitted_at' => null,
        ]);

        $draftResponse = InventoryResponse::create([
            'inventory_submission_id' => $draft->id,
            'category' => 'DASS21',
            'item_number' => 1,
            'response_value' => '2',
        ]);

        $page = $this->actingAs($student)->get(route('inventory.index'));
        $page->assertOk();
        $page->assertSee('unfinished 2nd Year inventory draft', false);

        $saveResponse = $this->actingAs($student)->postJson(route('inventory.validate-section'), [
            'category' => 'ERQ',
            'responses' => ['ERQ' => [1 => '1']],
            'timings' => ['ERQ' => [1 => 1000]],
        ]);
        $saveResponse->assertStatus(409);

        $draft->refresh();
        $this->assertEquals('2nd', $draft->year_level);
        $this->assertDatabaseHas('inventory_responses', ['id' => $draftResponse->id, 'category' => 'DASS21']);
    }

    public function test_scoring_and_quality_assessment_use_submitted_form_year_level(): void
    {
        [$ay, , $program] = $this->createAcademicSetup();
        $this->createCategoryWithItems($ay, '2nd', 'SharedScale', 2);
        $this->createCategoryWithItems($ay, '3rd', 'SharedScale', 2);

        $student = User::factory()->create([
            'role' => 'student',
            'program_id' => $program->id,
            'program' => $program->code,
            'year_level' => '2nd',
            'section' => null,
            'is_irregular' => true,
            'inventory_year_level' => '3rd',
            'confirmed_academic_year_id' => $ay->id,
            'needs_section_confirmation' => false,
        ]);

        $submission = InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $ay->label,
            'year_level' => '3rd',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
        ]);

        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'SharedScale',
            'item_number' => 1,
            'response_value' => '1',
        ]);
        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'SharedScale',
            'item_number' => 2,
            'response_value' => '2',
        ]);

        app(InventoryScoringService::class)->computeScores($submission);
        $assessment = app(ResponseQualityAssessmentService::class)->assess($submission);

        $this->assertDatabaseHas('inventory_scores', [
            'inventory_submission_id' => $submission->id,
            'category_name' => 'SharedScale',
            'severity_label' => 'Normal (3rd)',
        ]);
        $this->assertNotNull($assessment);
    }

    public function test_staff_profile_pdf_history_and_filters_use_submission_year_level_and_keep_legacy_null_compatible(): void
    {
        [$ay, $dept, $program] = $this->createAcademicSetup();
        $this->createCategoryWithItems($ay, '3rd', 'ERQ', 1);

        $admin = User::factory()->create([
            'role' => 'system_admin',
            'first_name' => 'AuditAdmin',
            'last_name' => 'DeterministicAdmin',
            'department_id' => $dept->id,
            'is_active' => true,
        ]);

        $student = User::factory()->create([
            'role' => 'student',
            'first_name' => 'IrregularStudent',
            'last_name' => 'DeterministicIrregZeta',
            'program_id' => $program->id,
            'program' => $program->code,
            'year_level' => '2nd',
            'section' => null,
            'is_irregular' => true,
            'inventory_year_level' => '3rd',
            'confirmed_academic_year_id' => $ay->id,
            'needs_section_confirmation' => false,
        ]);

        $submission = InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $ay->label,
            'year_level' => '3rd',
            'started_at' => now()->subMinutes(5),
            'submitted_at' => now(),
        ]);

        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'ERQ',
            'item_number' => 1,
            'response_value' => '2',
        ]);

        InventoryScore::create([
            'inventory_submission_id' => $submission->id,
            'category_name' => 'ERQ',
            'raw_score' => 2,
            'severity_label' => 'Normal',
            'interpretation_label' => 'Normal (3rd)',
        ]);

        // History page shows 3rd Year (submission year), not 2nd Year (actual year)
        $historyResp = $this->actingAs($student)->get(route('inventory.history'));
        $historyResp->assertOk();
        $historyResp->assertSee('3rd Year');
        $historyResp->assertDontSee('2nd Year');

        // Staff profile shows 3rd Year submission questions while keeping actual 2nd Year visible
        $staffProfile = $this->actingAs($admin)->get(route('staff.students.show', $student));
        $staffProfile->assertOk();
        $staffProfile->assertSee('3rd question 1');

        // Staff submission detail shows 3rd Year Form + Actual: 2nd Year, Irregular
        $staffSub = $this->actingAs($admin)->get(route('staff.inventory.show', $submission));
        $staffSub->assertOk();
        $staffSub->assertSee('3rd Year Form');

        // PDF export renders cleanly with 3rd Year
        $pdfToken = $this->confirmActionToken($admin, 'inventory.export_pdf');
        $pdfResp = $this->actingAs($admin)->get(route('staff.inventory.export', ['submission' => $submission->id, 'confirm_token' => $pdfToken]));
        $pdfResp->assertOk();

        // Filter by form year 3rd includes the submission; filtering by 2nd excludes it
        $this->actingAs($admin)
            ->get(route('staff.inventory.index', ['academic_year' => $ay->label, 'year_level' => '3rd']))
            ->assertOk()
            ->assertSee($student->last_name);

        $this->actingAs($admin)
            ->get(route('staff.inventory.index', ['academic_year' => $ay->label, 'year_level' => '2nd']))
            ->assertOk()
            ->assertDontSee($student->last_name);

        // Legacy submission with NULL year_level remains compatible and falls back to users.year_level
        $legacyStudent = User::factory()->create([
            'role' => 'student',
            'program_id' => $program->id,
            'program' => $program->code,
            'year_level' => '1st',
            'section' => '1-1',
            'is_irregular' => false,
            'inventory_year_level' => '1st',
            'confirmed_academic_year_id' => $ay->id,
            'needs_section_confirmation' => false,
        ]);

        InventorySubmission::create([
            'user_id' => $legacyStudent->id,
            'academic_year' => $ay->label,
            'year_level' => null,
            'started_at' => now()->subMinutes(5),
            'submitted_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('staff.inventory.index', ['academic_year' => $ay->label, 'year_level' => '1st']))
            ->assertOk()
            ->assertSee($legacyStudent->last_name);
    }

    public function test_manual_promotion_preserves_irregular_inventory_assignment_and_renders_null_section_cleanly(): void
    {
        [, $dept, $program] = $this->createAcademicSetup();

        $admin = User::factory()->create([
            'role' => 'system_admin',
            'department_id' => $dept->id,
            'is_active' => true,
        ]);

        $irregular = User::factory()->create([
            'role' => 'student',
            'program_id' => $program->id,
            'program' => 'BSIT',
            'year_level' => '2nd',
            'section' => null,
            'is_irregular' => true,
            'inventory_year_level' => '4th',
            'year_level_confirmed' => true,
        ]);

        $this->actingAs($admin)->post(route('year-levels.bulk-promote'), [
            'confirm_password' => 'password',
        ])->assertRedirect();

        $irregular->refresh();
        $this->assertEquals('3rd', $irregular->year_level);
        $this->assertEquals('4th', $irregular->inventory_year_level);
        $this->assertNull($irregular->section);

        $indexResp = $this->actingAs($admin)->get(route('year-levels.index'));
        $indexResp->assertOk();
        $indexResp->assertSee('(Irregular)');
        $indexResp->assertDontSee('BSIT - <span', false);
    }

    public function test_empty_draft_without_responses_updates_assigned_inventory_year_level(): void
    {
        [$ay, , $program] = $this->createAcademicSetup();
        $this->createCategoryWithItems($ay, '3rd', 'ERQ', 1);

        $student = User::factory()->create([
            'role' => 'student',
            'program_id' => $program->id,
            'program' => $program->code,
            'year_level' => '2nd',
            'section' => null,
            'is_irregular' => true,
            'inventory_year_level' => '3rd',
            'confirmed_academic_year_id' => $ay->id,
            'needs_section_confirmation' => false,
        ]);

        AssessmentSchedule::create([
            'academic_year_id' => $ay->id,
            'year_level' => '3rd',
            'program_id' => $program->id,
            'open_date' => now()->subDay()->toDateString(),
            'open_time' => '00:00',
            'close_date' => now()->addDay()->toDateString(),
            'close_time' => '23:59',
        ]);

        $emptyDraft = InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $ay->label,
            'year_level' => '2nd',
            'started_at' => now()->subHour(),
            'submitted_at' => null,
            'consent_given_at' => null,
        ]);

        $this->actingAs($student)->get(route('inventory.index'))->assertOk();

        $emptyDraft->refresh();
        $this->assertSame('3rd', $emptyDraft->year_level);
        $this->assertNull($emptyDraft->submitted_at);
    }

    public function test_non_empty_mismatched_draft_blocks_post_inventory_submission_and_preserves_draft(): void
    {
        [$ay, , $program] = $this->createAcademicSetup();
        $this->createCategoryWithItems($ay, '2nd', 'DASS21', 1);
        $this->createCategoryWithItems($ay, '3rd', 'ERQ', 1);

        $student = User::factory()->create([
            'role' => 'student',
            'program_id' => $program->id,
            'program' => $program->code,
            'year_level' => '2nd',
            'section' => null,
            'is_irregular' => true,
            'inventory_year_level' => '3rd',
            'confirmed_academic_year_id' => $ay->id,
            'needs_section_confirmation' => false,
        ]);

        AssessmentSchedule::create([
            'academic_year_id' => $ay->id,
            'year_level' => '3rd',
            'program_id' => $program->id,
            'open_date' => now()->subDay()->toDateString(),
            'open_time' => '00:00',
            'close_date' => now()->addDay()->toDateString(),
            'close_time' => '23:59',
        ]);

        $draft = InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $ay->label,
            'year_level' => '2nd',
            'started_at' => now()->subHour(),
            'submitted_at' => null,
        ]);

        $draftResponse = InventoryResponse::create([
            'inventory_submission_id' => $draft->id,
            'category' => 'DASS21',
            'item_number' => 1,
            'response_value' => '2',
        ]);

        $postResp = $this->actingAs($student)->post(route('inventory.store'), [
            'consent_checkbox' => '1',
            'signature_type' => 'typed',
            'signature_data' => 'Alex Student',
            'responses' => ['ERQ' => [1 => '1']],
            'timings' => ['ERQ' => [1 => 1500]],
        ]);

        $postResp->assertRedirect(route('inventory.index'));
        $postResp->assertSessionHas('error');

        $draft->refresh();
        $this->assertNull($draft->submitted_at);
        $this->assertSame('2nd', $draft->year_level);
        $this->assertDatabaseHas('inventory_responses', ['id' => $draftResponse->id, 'category' => 'DASS21', 'response_value' => '2']);
        $this->assertDatabaseMissing('inventory_responses', ['inventory_submission_id' => $draft->id, 'category' => 'ERQ']);
    }
}
