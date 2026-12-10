<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AssessmentSchedule;
use App\Models\Department;
use App\Models\InventoryFlag;
use App\Models\InventorySubmission;
use App\Models\Program;
use App\Models\ResponseQualityAssessment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhaseOneLanguageClarityTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $academicYear;
    private Department $dept;
    private Program $program;
    private User $admin;
    private User $counselor;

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
    }

    public function test_students_without_completed_submissions_and_with_unfinished_drafts_display_not_yet_submitted(): void
    {
        $unsubmittedStudent = User::factory()->create([
            'role' => 'student',
            'department_id' => $this->dept->id,
            'program_id' => $this->program->id,
            'program' => 'BSIT',
            'year_level' => '1st',
            'inventory_year_level' => '1st',
            'section' => '1-1',
            'year_level_confirmed' => true,
            'confirmed_academic_year_id' => $this->academicYear->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $draftStudent = User::factory()->create([
            'role' => 'student',
            'department_id' => $this->dept->id,
            'program_id' => $this->program->id,
            'program' => 'BSIT',
            'year_level' => '1st',
            'inventory_year_level' => '1st',
            'section' => '1-1',
            'year_level_confirmed' => true,
            'confirmed_academic_year_id' => $this->academicYear->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // Create an unfinished draft (submitted_at = null)
        InventorySubmission::create([
            'user_id' => $draftStudent->id,
            'academic_year' => $this->academicYear->label,
            'year_level' => '1st',
            'status' => 'in_progress',
            'started_at' => now()->subMinutes(5),
            'submitted_at' => null,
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

        // Staff dashboard uses Not Yet Submitted
        $dashResponse = $this->actingAs($this->admin)->get(route('dashboard'));
        $dashResponse->assertOk();
        $dashResponse->assertSee('Not Yet Submitted');

        // Student Profiles directory shows Not Yet Submitted for both unsubmitted and draft-only students
        $profilesResponse = $this->actingAs($this->counselor)->get(route('staff.students.index'));
        $profilesResponse->assertOk();
        $profilesResponse->assertSee($unsubmittedStudent->student_id);
        $profilesResponse->assertSee($draftStudent->student_id);
        $profilesResponse->assertSee('Not Yet Submitted');

        // Student dashboard shows Not Yet Completed (not Pending) when open and draft-only
        $studentDash = $this->actingAs($draftStudent)->get(route('dashboard'));
        $studentDash->assertOk();
        $studentDash->assertSee('Not Yet Completed');
    }

    public function test_student_awaiting_academic_confirmation_displays_clear_status_and_updated_confirmation_copy(): void
    {
        $student = User::factory()->create([
            'role' => 'student',
            'department_id' => $this->dept->id,
            'program_id' => $this->program->id,
            'program' => 'BSIT',
            'year_level' => '1st',
            'inventory_year_level' => '1st',
            'section' => '1-1',
            'year_level_confirmed' => false,
            'needs_section_confirmation' => true,
            'confirmed_academic_year_id' => null,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $profileResponse = $this->actingAs($this->admin)->get(route('staff.students.show', $student));
        $profileResponse->assertOk();
        $profileResponse->assertSee('Awaiting Student Confirmation');

        $confirmPage = $this->actingAs($student)->get(route('student.section-confirmation.show'));
        $confirmPage->assertOk();
        $confirmPage->assertSee('Please confirm whether you are a Regular or Irregular student, along with your current year level and section where applicable, before continuing.');
    }

    public function test_quality_review_badges_and_straightlining_labels_reflect_standardized_terminology(): void
    {
        $studentClean = User::factory()->create([
            'role' => 'student',
            'department_id' => $this->dept->id,
            'program_id' => $this->program->id,
            'program' => 'BSIT',
            'year_level' => '1st',
            'year_level_confirmed' => true,
            'confirmed_academic_year_id' => $this->academicYear->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $studentFlagged = User::factory()->create([
            'role' => 'student',
            'department_id' => $this->dept->id,
            'program_id' => $this->program->id,
            'program' => 'BSIT',
            'year_level' => '1st',
            'year_level_confirmed' => true,
            'confirmed_academic_year_id' => $this->academicYear->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $cleanSubmission = InventorySubmission::create([
            'user_id' => $studentClean->id,
            'academic_year' => $this->academicYear->label,
            'year_level' => '1st',
            'status' => 'completed',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
            'quality_classification' => 'ACCEPTABLE',
        ]);
        ResponseQualityAssessment::create([
            'inventory_submission_id' => $cleanSubmission->id,
            'classification' => 'ACCEPTABLE',
            'version' => 1,
            'assessed_at' => now(),
        ]);

        $flaggedSubmission = InventorySubmission::create([
            'user_id' => $studentFlagged->id,
            'academic_year' => $this->academicYear->label,
            'year_level' => '1st',
            'status' => 'completed',
            'started_at' => now()->subMinutes(2),
            'submitted_at' => now(),
            'quality_classification' => 'FOR REVIEW',
        ]);
        ResponseQualityAssessment::create([
            'inventory_submission_id' => $flaggedSubmission->id,
            'classification' => 'FOR REVIEW',
            'flag_reasons' => ['Same option selected repeatedly across DASS-21 items'],
            'version' => 1,
            'assessed_at' => now(),
        ]);
        InventoryFlag::create([
            'inventory_submission_id' => $flaggedSubmission->id,
            'flag_type' => 'straight_line',
            'category' => 'dass21',
            'details' => ['percentage' => 95],
            'is_reviewed' => false,
        ]);

        // Flagged submission detail page shows Needs Quality Review and non-diagnostic note
        $flaggedView = $this->actingAs($this->counselor)->get(route('staff.inventory.show', $flaggedSubmission));
        $flaggedView->assertOk();
        $flaggedView->assertSee('Needs Quality Review');
        $flaggedView->assertDontSee('No Quality Flags Detected');
        $flaggedView->assertSee('not a psychological diagnosis');

        // Clean submission detail page shows No Quality Flags Detected
        $cleanView = $this->actingAs($this->counselor)->get(route('staff.inventory.show', $cleanSubmission));
        $cleanView->assertOk();
        $cleanView->assertSee('No Quality Flags Detected');
        $cleanView->assertDontSee('Needs Quality Review');

        // Flagged responses page uses Same Answer Repeatedly instead of Straightlining
        $flagsPage = $this->actingAs($this->counselor)->get(route('staff.flags.index'));
        $flagsPage->assertOk();
        $flagsPage->assertSee('Same Answer Repeatedly');
        $flagsPage->assertDontSee('Straightlining');
    }

    public function test_deactivating_student_account_prevents_login_and_reactivating_restores_login(): void
    {
        $student = User::factory()->create([
            'role' => 'student',
            'department_id' => $this->dept->id,
            'program_id' => $this->program->id,
            'program' => 'BSIT',
            'year_level' => '1st',
            'year_level_confirmed' => true,
            'confirmed_academic_year_id' => $this->academicYear->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $profileBefore = $this->actingAs($this->admin)->get(route('staff.students.show', $student));
        $profileBefore->assertSee('Deactivate Account');
        $profileBefore->assertDontSee('Archive Student');

        // Deactivate account
        $this->actingAs($this->admin)
            ->patch(route('staff.students.archive', $student), ['confirm_password' => 'password'])
            ->assertRedirect();

        $student->refresh();
        $this->assertFalse((bool) $student->is_active);

        // Cannot log in while deactivated
        auth()->logout();
        $loginFail = $this->post('/login', [
            'identifier' => $student->email,
            'password' => 'password',
        ]);
        $this->assertGuest();
        $loginFail->assertSessionHasErrors('identifier');

        // Profile shows Account Deactivated and Reactivate Account
        $profileAfter = $this->actingAs($this->admin)->get(route('staff.students.show', $student));
        $profileAfter->assertSee('Account Deactivated');
        $profileAfter->assertSee('Reactivate Account');
        $profileAfter->assertDontSee('Unarchive Student');

        // Reactivate account
        $this->actingAs($this->admin)
            ->patch(route('staff.students.unarchive', $student))
            ->assertRedirect();

        $student->refresh();
        $this->assertTrue((bool) $student->is_active);

        // Login succeeds after reactivation
        auth()->logout();
        $this->post('/login', [
            'identifier' => $student->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($student);
    }
}
