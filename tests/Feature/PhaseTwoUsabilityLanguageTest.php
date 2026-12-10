<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AssessmentSchedule;
use App\Models\Department;
use App\Models\FlagSetting;
use App\Models\InventorySubmission;
use App\Models\Program;
use App\Models\QuestionCategory;
use App\Models\User;
use App\Models\YearLevelAuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhaseTwoUsabilityLanguageTest extends TestCase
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

    public function test_flag_settings_displays_plain_language_and_preserves_configuration_behavior(): void
    {
        $response = $this->actingAs($this->admin)->get(route('flag-settings.index'));

        $response->assertOk();
        $response->assertSee('Automatic Response Checking Active');
        $response->assertSee('automated checking rules');
        $response->assertSee('Recommended Default');
        $response->assertSee('Adjust Checking Settings');
        $response->assertSee('Active Response Checks');
        $response->assertSee('not a psychological diagnosis');
        $response->assertDontSee('Automatic Engine Active');
        $response->assertDontSee('Baseline Value');
        $response->assertDontSee('Customize Thresholds');

        $speedSetting = FlagSetting::where('flag_type', 'speed')->firstOrFail();

        $this->actingAs($this->admin)
            ->put(route('flag-settings.update'), [
                'confirm_password' => 'password',
                'settings' => [
                    $speedSetting->id => '2.0',
                ],
            ])
            ->assertRedirect();

        $this->assertEquals('2.0', $speedSetting->fresh()->setting_value);
    }

    public function test_question_bank_uses_question_library_wording_and_preserves_assignments(): void
    {
        $category = QuestionCategory::create([
            'academic_year_id' => $this->academicYear->id,
            'name' => 'dass21',
            'label' => 'Depression Anxiety Stress Scales (DASS-21)',
            'scale_type' => 'numeric_scale',
            'scale_min' => 0,
            'scale_max' => 3,
            'display_order' => 1,
        ]);

        $response = $this->actingAs($this->admin)->get(route('question-bank.index'));

        $response->assertOk();
        $response->assertSee('Question Library');
        $response->assertSee('Questions by Year Level');
        $response->assertSee('completed historical submissions');
        $response->assertDontSee('Centralized Question Repository');
        $response->assertDontSee('Centralized Category &amp; Question Repository', false);

        // Assignment behavior remains intact
        $this->actingAs($this->admin)
            ->post(route('question-bank.assign-year-level'), [
                'category_id' => $category->id,
                'year_level' => '1st',
            ])
            ->assertRedirect();

        $this->assertTrue($category->fresh()->isAssignedToYearLevel('1st'));
    }

    public function test_year_level_management_and_audit_distinguish_actual_vs_inventory_form_year(): void
    {
        $irregularStudent = User::factory()->create([
            'role' => 'student',
            'department_id' => $this->dept->id,
            'program_id' => $this->program->id,
            'program' => 'BSIT',
            'is_irregular' => true,
            'year_level' => '3rd',
            'inventory_year_level' => '1st',
            'section' => null,
            'year_level_confirmed' => true,
            'confirmed_academic_year_id' => $this->academicYear->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $indexResponse = $this->actingAs($this->admin)->get(route('year-levels.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Adjust Student Academic Information');
        $indexResponse->assertSee('Actual Year Level');
        $indexResponse->assertSee('Inventory Form Year');
        $indexResponse->assertSee('Manual Adjustment');
        $indexResponse->assertSee('Inventory Form: 1st Year');
        $indexResponse->assertDontSee('Individual Override');

        YearLevelAuditLog::create([
            'user_id' => $irregularStudent->id,
            'actor_id' => $this->admin->id,
            'action' => 'bulk_promote',
            'old_year_level' => '2nd',
            'new_year_level' => '3rd',
        ]);

        YearLevelAuditLog::create([
            'user_id' => $irregularStudent->id,
            'actor_id' => $this->admin->id,
            'action' => 'manual_override',
            'old_year_level' => '1st',
            'new_year_level' => '2nd',
        ]);

        $auditResponse = $this->actingAs($this->admin)->get(route('year-levels.audit'));
        $auditResponse->assertOk();
        $auditResponse->assertSee('Batch Advance All Eligible Students');
        $auditResponse->assertSee('Manual Adjustment');
        $auditResponse->assertDontSee('Bulk Promote');
        $auditResponse->assertDontSee('Manual Override');
    }

    public function test_assessment_schedules_use_closed_while_academic_years_retain_archived(): void
    {
        AssessmentSchedule::create([
            'academic_year_id' => $this->academicYear->id,
            'department_id' => $this->dept->id,
            'program_id' => $this->program->id,
            'year_level' => '1st',
            'open_date' => now()->subDays(10)->toDateString(),
            'open_time' => '08:00:00',
            'close_date' => now()->subDays(2)->toDateString(),
            'close_time' => '17:00:00',
        ]);

        $closedResponse = $this->actingAs($this->admin)->get(route('schedules.index', ['archived' => 1]));
        $closedResponse->assertOk();
        $closedResponse->assertSee('Closed Schedules');
        $closedResponse->assertSee('Closed (1)');
        $closedResponse->assertSee('These assessment schedules have reached their closing date and are no longer accepting submissions.');

        // Academic year archiving remains distinct
        AcademicYear::create([
            'label' => '2024-2025',
            'is_current' => false,
            'archived_at' => now()->subMonth(),
        ]);

        $instResponse = $this->actingAs($this->admin)->get(route('institution.index', ['archived' => 1]));
        $instResponse->assertOk();
        $instResponse->assertSee('2024-2025');
        $instResponse->assertSee('Archived');
        $instResponse->assertSee('View Records');
    }

    public function test_navigation_and_page_headings_are_consistent_and_preserve_drafts(): void
    {
        // Admin Student Submissions heading
        $submissionsPage = $this->actingAs($this->admin)->get(route('staff.inventory.index'));
        $submissionsPage->assertOk();
        $submissionsPage->assertSee('Student Submissions');
        $submissionsPage->assertDontSee('Counselor Review Dashboard');

        // Counselor My Activity navigation and heading
        $myActivityPage = $this->actingAs($this->counselor)->get(route('my-activity.index'));
        $myActivityPage->assertOk();
        $myActivityPage->assertSee('My Activity');
        $myActivityPage->assertDontSee('>My activity<', false);

        // Student closed page uses Return to Dashboard and preserves unfinished draft
        $student = User::factory()->create([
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

        $draft = InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $this->academicYear->label,
            'year_level' => '1st',
            'status' => 'in_progress',
            'started_at' => now()->subMinutes(5),
            'submitted_at' => null,
        ]);

        $closedStudentPage = $this->actingAs($student)->get(route('inventory.index'));
        $closedStudentPage->assertOk();
        $closedStudentPage->assertSee('Return to Dashboard');
        $closedStudentPage->assertDontSee('Return to Home');
        $this->assertNull($draft->fresh()->submitted_at);
    }
}
