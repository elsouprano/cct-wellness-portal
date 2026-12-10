<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\InventorySubmission;
use App\Models\Program;
use App\Models\QuestionCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhaseThreeLanguagePolishTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $academicYear;
    private Department $dept;
    private Program $program;
    private User $admin;
    private User $counselor;
    private User $student;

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
            'is_irregular' => true,
            'year_level' => '3rd',
            'inventory_year_level' => '1st',
            'section' => null,
            'year_level_confirmed' => true,
            'confirmed_academic_year_id' => $this->academicYear->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_student_closed_and_history_pages_use_plain_language(): void
    {
        $closedResponse = $this->actingAs($this->student)->get(route('inventory.index'));
        $closedResponse->assertOk();
        $closedResponse->assertSee('No Open Assessment Right Now');
        $closedResponse->assertSee('Return to Dashboard');
        $closedResponse->assertDontSee('No Inventory Schedule Set');

        $historyEmpty = $this->actingAs($this->student)->get(route('inventory.history'));
        $historyEmpty->assertOk();
        $historyEmpty->assertSee('Your completed Student Individual Inventory records will appear here once submitted.');
        $historyEmpty->assertDontSee('Completed psychological inventories');

        InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => $this->academicYear->label,
            'year_level' => '1st',
            'status' => 'completed',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
        ]);

        $historyResponse = $this->actingAs($this->student)->get(route('inventory.history'));
        $historyResponse->assertOk();
        $historyResponse->assertSee('Inventory Form Year');
        $historyResponse->assertSee('Completed and Submitted');
    }

    public function test_pdf_template_displays_plain_language_headers_and_irregular_section_label(): void
    {
        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => $this->academicYear->label,
            'year_level' => '1st',
            'status' => 'completed',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
        ]);

        $html = view('pdf.inventory-submission', [
            'submission' => $submission->load('user.structuredProgram.department'),
            'scoresByCategory' => collect(),
            'categories' => collect(),
        ])->render();

        $this->assertStringContainsString('Inventory Form Year:', $html);
        $this->assertStringContainsString('Irregular (No Fixed Section)', $html);
        $this->assertStringContainsString('Assessment Results &amp; Scores', $html);
        $this->assertStringNotContainsString('Computed Scores', $html);
    }

    public function test_analytics_page_uses_non_diagnostic_plain_language(): void
    {
        $response = $this->actingAs($this->admin)->get(route('analytics.index'));
        $response->assertOk();
        $response->assertSee('Summary of submitted Student Individual Inventories for counseling reference (not individual diagnoses).');
        $response->assertSee('Response-Quality Flag Breakdown');
        $response->assertDontSee('Population-level insights');
    }

    public function test_remaining_phase_2_wording_cleanup_in_question_bank_and_activity_show(): void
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

        $assignment = $category->yearLevelAssignments()->create([
            'year_level' => '1st',
            'display_order' => 1,
        ]);

        $removeResponse = $this->actingAs($this->admin)
            ->delete(route('question-bank.remove-year-level', $assignment));

        $removeResponse->assertRedirect();
        $removeResponse->assertSessionHas('success', "Removed 'dass21' from 1st Year. The category and its questions remain safe in the Question Library.");

        $this->actingAs($this->counselor);
        $log = app(\App\Services\ActivityLogService::class)->log(
            action: 'schedule.created',
            module: 'Schedules',
            description: 'Created schedule',
        );

        $showResponse = $this->actingAs($this->counselor)->get(route('my-activity.show', $log));
        $showResponse->assertOk();
        $showResponse->assertSee('Back to My Activity');
        $showResponse->assertDontSee('Back to My activity');
    }
}
