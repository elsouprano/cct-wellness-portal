<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AssessmentSchedule;
use App\Models\Department;
use App\Models\InventorySubmission;
use App\Models\Program;
use App\Models\QuestionCategory;
use App\Models\ResponseQualityAssessment;
use App\Models\StudentInformationSheet;
use App\Models\User;
use Database\Seeders\FirstYearQuestionBankSeeder;
use Database\Seeders\MockStudentResponseSeeder;
use Database\Seeders\UpperYearsQuestionBankSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentNoScheduleAndMockSeederTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $academicYear;
    private Department $department;
    private Program $program;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->academicYear = AcademicYear::create([
            'label' => '2026-2027',
            'is_current' => true,
        ]);

        $this->department = Department::create([
            'name' => 'School of Computer Studies',
        ]);

        $this->program = Program::create([
            'department_id' => $this->department->id,
            'name' => 'Bachelor of Science in Information Technology',
            'code' => 'BSIT',
        ]);

        User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->student = User::factory()->create([
            'role' => 'student',
            'year_level' => '4th',
            'year_level_confirmed' => true,
            'department_id' => $this->department->id,
            'program_id' => $this->program->id,
            'program' => 'BSIT',
            'section' => '4-1',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_dashboard_and_inventory_show_no_schedule_set_when_no_window_is_scheduled(): void
    {
        $dashResponse = $this->actingAs($this->student)->get(route('dashboard'));
        $dashResponse->assertOk();
        $dashResponse->assertSee('No Inventory Schedule Set');
        $dashResponse->assertSee('Not Scheduled');
        $dashResponse->assertSee('Awaiting Schedule');
        $dashResponse->assertSee('No schedule set yet');
        $dashResponse->assertDontSee('Student Individual Inventory Pending');
        $dashResponse->assertDontSee('Not Yet Open');

        $invResponse = $this->actingAs($this->student)->get(route('inventory.index'));
        $invResponse->assertOk();
        $invResponse->assertSee('No Open Assessment Right Now');
        $invResponse->assertSee('has not yet set an assessment schedule');
    }

    public function test_dashboard_and_inventory_preserve_scheduled_and_closed_states_when_upcoming_window_exists(): void
    {
        AssessmentSchedule::create([
            'academic_year_id' => $this->academicYear->id,
            'program_id' => $this->program->id,
            'year_level' => '4th',
            'open_date' => now()->addDays(3)->format('Y-m-d'),
            'open_time' => '08:00',
            'close_date' => now()->addDays(7)->format('Y-m-d'),
            'close_time' => '17:00',
        ]);

        $dashResponse = $this->actingAs($this->student)->get(route('dashboard'));
        $dashResponse->assertOk();
        $dashResponse->assertSee('Student Individual Inventory Scheduled');
        $dashResponse->assertSee('View Inventory');

        $invResponse = $this->actingAs($this->student)->get(route('inventory.index'));
        $invResponse->assertOk();
        $invResponse->assertSee('Assessment Closed');
    }

    public function test_mock_student_response_seeder_populates_realistic_submissions_across_year_levels(): void
    {
        $this->seed(FirstYearQuestionBankSeeder::class);
        $this->seed(UpperYearsQuestionBankSeeder::class);
        $this->seed(MockStudentResponseSeeder::class);

        $submissions = InventorySubmission::where('academic_year', '2026-2027')
            ->whereNotNull('submitted_at')
            ->with(['user', 'responses', 'scores', 'flags'])
            ->get();

        $this->assertGreaterThanOrEqual(11, $submissions->count());

        // Verify submissions exist for all four year levels
        $yearLevels = $submissions->pluck('user.year_level')->unique()->values()->all();
        $this->assertEqualsCanonicalizing(['1st', '2nd', '3rd', '4th'], $yearLevels);

        // Verify both ACCEPTABLE and FOR REVIEW quality classifications exist
        $this->assertGreaterThan(0, ResponseQualityAssessment::where('classification', 'ACCEPTABLE')->count());
        $this->assertGreaterThan(0, ResponseQualityAssessment::where('classification', 'FOR REVIEW')->count());

        // Verify scores and SIS records are populated for all seeded mock students
        $this->assertGreaterThanOrEqual(11, StudentInformationSheet::where('academic_year', '2026-2027')->whereNotNull('completed_at')->count());
        foreach ($submissions as $submission) {
            $this->assertGreaterThan(0, $submission->responses->count());
            $this->assertGreaterThan(0, $submission->scores->count());
        }

        // Verify 1st-year varied profile includes custom Others text and N/A items
        $juan = User::where('email', 'juan.delacruz@citycollegeoftagaytay.edu.ph')->firstOrFail();
        $juanSubmission = $submissions->firstWhere('user_id', $juan->id);
        $this->assertNotNull($juanSubmission);
        $juanProfileQ2 = $juanSubmission->responses->first(fn ($r) => $r->category === 'profile' && (int) $r->item_number === 2);
        $this->assertSame('Others: Mild asthma', $juanProfileQ2?->response_value);

        // Verify upper-year multi-select skills_inventory response stores comma-separated multiple choices
        $angela = User::where('email', 'angela.reyes@citycollegeoftagaytay.edu.ph')->firstOrFail();
        $angelaSubmission = $submissions->firstWhere('user_id', $angela->id);
        $skillsResp = $angelaSubmission?->responses->first(fn ($r) => $r->category === 'skills_inventory');
        $this->assertNotNull($skillsResp);
        $this->assertStringContainsString(',', $skillsResp->response_value);
    }
}
