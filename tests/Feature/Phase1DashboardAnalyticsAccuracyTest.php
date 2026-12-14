<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Department;
use App\Models\InventoryFlag;
use App\Models\InventoryScore;
use App\Models\InventorySubmission;
use App\Models\Program;
use App\Models\User;
use App\Services\DashboardStatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase1DashboardAnalyticsAccuracyTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $historicalAy;
    private AcademicYear $currentAy;
    private Department $deptA;
    private Department $deptB;
    private Program $progA;
    private Program $progB;
    private User $director;
    private User $counselorA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->historicalAy = AcademicYear::create([
            'label' => '2025-2026',
            'is_current' => false,
        ]);

        $this->currentAy = AcademicYear::create([
            'label' => '2026-2027',
            'is_current' => true,
        ]);

        $this->deptA = Department::create(['name' => 'School of Computer Studies']);
        $this->deptB = Department::create(['name' => 'School of Business Management']);

        $this->progA = Program::create([
            'department_id' => $this->deptA->id,
            'name' => 'Bachelor of Science in Information Technology',
            'code' => 'BSIT',
        ]);

        $this->progB = Program::create([
            'department_id' => $this->deptB->id,
            'name' => 'Bachelor of Science in Business Administration',
            'code' => 'BSBA',
        ]);

        $this->director = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->counselorA = User::factory()->create([
            'role' => 'guidance_counselor',
            'department_id' => $this->deptA->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->counselorA->assignedDepartments()->attach($this->deptA->id);
    }

    public function test_dashboard_inventory_and_analytics_use_consistent_definitions_and_distinguish_drafts(): void
    {
        // 3 active students in Dept A:
        // s1: submitted + quality_classification FOR REVIEW (no InventoryFlag row)
        // s2: in-progress draft (submitted_at = null)
        // s3: not started
        $s1 = $this->createStudent($this->progA, '3rd', '3A');
        $s2 = $this->createStudent($this->progA, '3rd', '3A');
        $s3 = $this->createStudent($this->progA, '3rd', '3B');

        InventorySubmission::create([
            'user_id' => $s1->id,
            'academic_year' => $this->currentAy->label,
            'year_level' => '3rd',
            'started_at' => now()->subMinutes(15),
            'submitted_at' => now(),
            'consent_version' => '1.0',
            'quality_classification' => 'FOR REVIEW',
        ]);

        InventorySubmission::create([
            'user_id' => $s2->id,
            'academic_year' => $this->currentAy->label,
            'year_level' => '3rd',
            'started_at' => now()->subMinutes(5),
            'submitted_at' => null,
            'consent_version' => '1.0',
        ]);

        DashboardStatsService::clearCache();

        $dash = $this->actingAs($this->director)->get(route('dashboard'));
        $dash->assertOk();
        $dash->assertViewHas('registeredStudentsCount', 3);
        $dash->assertViewHas('submittedCount', 1);
        $dash->assertViewHas('inProgressCount', 1);
        $dash->assertViewHas('notStartedCount', 1);
        $dash->assertViewHas('pendingCount', 2);
        $dash->assertViewHas('flaggedResponsesCount', 1);
        $dash->assertViewHas('completionPercentage', 33.3);
        $dash->assertSee('In Progress (Draft)');
        $dash->assertSee('Not Started');

        $inv = $this->actingAs($this->director)->get(route('staff.inventory.index', ['academic_year' => $this->currentAy->label]));
        $inv->assertOk();
        $inv->assertViewHas('totalSubmissions', 1);
        $inv->assertViewHas('submittedCount', 1);
        $inv->assertViewHas('inProgressCount', 1);
        $inv->assertViewHas('notStartedCount', 1);
        $inv->assertViewHas('totalFlagged', 1);
        $inv->assertViewHas('completionPercentage', 33.3);

        $analytics = $this->actingAs($this->director)->get(route('analytics.index', ['academic_year' => $this->currentAy->label]));
        $analytics->assertOk();
        $summary = $analytics->viewData('participationSummary');
        $this->assertTrue($summary['isCurrentAcademicYear']);
        $this->assertSame(1, $summary['submittedCount']);
        $this->assertSame(1, $summary['inProgressCount']);
        $this->assertSame(1, $summary['notStartedCount']);
        $this->assertSame(33.3, $summary['completionPercentage']);
    }

    public function test_historical_academic_year_does_not_use_current_enrollment_or_submitted_as_denominator(): void
    {
        // Create 4 current active students, only 1 submitted in historical AY 2025-2026
        $s1 = $this->createStudent($this->progA, '2nd', '2A');
        $this->createStudent($this->progA, '1st', '1A');
        $this->createStudent($this->progA, '1st', '1B');
        $this->createStudent($this->progB, '1st', '1C');

        InventorySubmission::create([
            'user_id' => $s1->id,
            'academic_year' => $this->historicalAy->label,
            'year_level' => '1st',
            'started_at' => now()->subYear(),
            'submitted_at' => now()->subYear()->addMinutes(10),
            'consent_version' => '1.0',
        ]);

        DashboardStatsService::clearCache();

        $inv = $this->actingAs($this->director)->get(route('staff.inventory.index', [
            'academic_year' => $this->historicalAy->label,
        ]));
        $inv->assertOk();
        $inv->assertViewHas('isCurrentAcademicYear', false);
        $inv->assertViewHas('submittedCount', 1);
        $inv->assertViewHas('denominatorStudentsCount', null);
        $inv->assertViewHas('completionPercentage', null);
        $inv->assertSee('Completion % unavailable (historical A.Y.)');

        $analytics = $this->actingAs($this->director)->get(route('analytics.index', [
            'academic_year' => $this->historicalAy->label,
        ]));
        $analytics->assertOk();
        $summary = $analytics->viewData('participationSummary');
        $this->assertFalse($summary['isCurrentAcademicYear']);
        $this->assertSame(1, $summary['submittedCount']);
        $this->assertNull($summary['denominatorStudentsCount']);
        $this->assertNull($summary['completionPercentage']);
        $analytics->assertSee('Historical completion % unavailable');
    }

    public function test_promoted_student_is_filtered_by_historical_submission_year_level_in_analytics(): void
    {
        // Student was 1st Year in 2025-2026, now promoted to 2nd Year
        $promotedStudent = $this->createStudent($this->progA, '2nd', '2A');

        $histSubmission = InventorySubmission::create([
            'user_id' => $promotedStudent->id,
            'academic_year' => $this->historicalAy->label,
            'year_level' => '1st',
            'started_at' => now()->subYear(),
            'submitted_at' => now()->subYear()->addMinutes(20),
            'consent_version' => '1.0',
        ]);

        InventoryScore::create([
            'inventory_submission_id' => $histSubmission->id,
            'category_name' => 'dass21',
            'subscale_name' => 'Depression',
            'raw_score' => 10,
            'scaled_score' => 20,
            'severity_label' => 'Moderate',
        ]);

        // Filtering 2025-2026 by 1st Year MUST include the promoted student
        $resp1st = $this->actingAs($this->director)->get(route('analytics.index', [
            'academic_year' => $this->historicalAy->label,
            'year_level' => '1st',
        ]));
        $resp1st->assertOk();
        $dass1st = $resp1st->viewData('dass21Data');
        $this->assertCount(1, $dass1st);
        $this->assertSame(1, (int) $dass1st->first()->count);

        // Filtering 2025-2026 by 2nd Year MUST NOT include the promoted student's 1st-year submission
        $resp2nd = $this->actingAs($this->director)->get(route('analytics.index', [
            'academic_year' => $this->historicalAy->label,
            'year_level' => '2nd',
        ]));
        $resp2nd->assertOk();
        $this->assertCount(0, $resp2nd->viewData('dass21Data'));
    }

    public function test_student_with_multiple_submission_records_across_years_and_multiple_flags_is_counted_accurately(): void
    {
        $student = $this->createStudent($this->progA, '3rd', '3A');

        // Student submitted in 2025-2026 (2nd Year) AND again in 2026-2027 (3rd Year)
        $histSub = InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $this->historicalAy->label,
            'year_level' => '2nd',
            'started_at' => now()->subYear(),
            'submitted_at' => now()->subYear()->addMinutes(20),
            'consent_version' => '1.0',
        ]);
        $currentSub = InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $this->currentAy->label,
            'year_level' => '3rd',
            'started_at' => now()->subMinutes(30),
            'submitted_at' => now(),
            'consent_version' => '1.0',
            'quality_classification' => 'FOR REVIEW',
        ]);

        // Two separate flags on the same current-year submission
        InventoryFlag::create([
            'inventory_submission_id' => $currentSub->id,
            'flag_type' => 'speed',
            'is_reviewed' => false,
            'details' => ['avg_seconds_per_item' => 0.4],
        ]);
        InventoryFlag::create([
            'inventory_submission_id' => $currentSub->id,
            'flag_type' => 'straight_line',
            'is_reviewed' => false,
            'details' => ['identical_response_rate' => 0.95],
        ]);

        InventoryScore::create([
            'inventory_submission_id' => $histSub->id,
            'category_name' => 'dass21',
            'subscale_name' => 'Depression',
            'raw_score' => 5,
            'scaled_score' => 10,
            'severity_label' => 'Mild',
        ]);
        InventoryScore::create([
            'inventory_submission_id' => $currentSub->id,
            'category_name' => 'dass21',
            'subscale_name' => 'Depression',
            'raw_score' => 12,
            'scaled_score' => 24,
            'severity_label' => 'Severe',
        ]);

        DashboardStatsService::clearCache();

        // Current AY Dashboard: 1 submitted student, 1 flagged student (not 2), 2 unreviewed flag items
        $dash = $this->actingAs($this->director)->get(route('dashboard'));
        $dash->assertViewHas('submittedCount', 1);
        $dash->assertViewHas('flaggedResponsesCount', 1);
        $dash->assertViewHas('unreviewedFlagsCount', 2);

        // Current AY Inventory Index matches Dashboard identically
        $inv = $this->actingAs($this->director)->get(route('staff.inventory.index', ['academic_year' => $this->currentAy->label]));
        $inv->assertViewHas('totalSubmissions', 1);
        $inv->assertViewHas('totalFlagged', 1);
        $inv->assertViewHas('totalUnreviewedFlags', 2);
        $inv->assertViewHas('dass21SeverePlus', 1);

        // Analytics filtered to current AY counts only the current AY submission (Severe = 1)
        $analyticsCurrent = $this->actingAs($this->director)->get(route('analytics.index', ['academic_year' => $this->currentAy->label]));
        $dassCurrent = $analyticsCurrent->viewData('dass21Data');
        $this->assertCount(1, $dassCurrent);
        $this->assertSame('Severe', $dassCurrent->first()->severity_label);
        $this->assertSame(1, (int) $dassCurrent->first()->count);

        // Analytics with All Years includes both distinct academic-year submissions (Mild = 1, Severe = 1)
        $analyticsAll = $this->actingAs($this->director)->get(route('analytics.index', ['academic_year' => '']));
        $dassAll = $analyticsAll->viewData('dass21Data');
        $this->assertCount(2, $dassAll);
    }

    public function test_learning_style_counts_students_by_dominant_preference_including_ties(): void
    {
        // Student 1: clearly Visual (Visual=10, Auditory=2, Kinesthetic=1)
        $s1 = $this->createStudent($this->progA, '3rd', '3A');
        // Student 2: clearly Auditory (Visual=1, Auditory=20, Kinesthetic=1) — high raw score must still count as 1 student
        $s2 = $this->createStudent($this->progA, '3rd', '3A');
        // Student 3: Tie between Visual=8 and Kinesthetic=8 -> Multimodal (Tied)
        $s3 = $this->createStudent($this->progA, '3rd', '3A');

        $sub1 = $this->createSubmitted($s1, $this->currentAy->label, '3rd');
        $sub2 = $this->createSubmitted($s2, $this->currentAy->label, '3rd');
        $sub3 = $this->createSubmitted($s3, $this->currentAy->label, '3rd');

        foreach ([
            [$sub1, 'Visual', 10], [$sub1, 'Auditory', 2], [$sub1, 'Kinesthetic', 1],
            [$sub2, 'Visual', 1], [$sub2, 'Auditory', 20], [$sub2, 'Kinesthetic', 1],
            [$sub3, 'Visual', 8], [$sub3, 'Auditory', 3], [$sub3, 'Kinesthetic', 8],
        ] as [$sub, $style, $raw]) {
            InventoryScore::create([
                'inventory_submission_id' => $sub->id,
                'category_name' => 'learning_style',
                'subscale_name' => $style,
                'raw_score' => $raw,
            ]);
        }

        $resp = $this->actingAs($this->director)->get(route('analytics.index', ['academic_year' => $this->currentAy->label]));
        $resp->assertOk();

        $ls = $resp->viewData('learningStyleData')->keyBy('subscale_name');
        $this->assertSame(1, (int) $ls['Visual']->student_count);
        $this->assertSame(1, (int) $ls['Auditory']->student_count);
        $this->assertSame(1, (int) $ls['Multimodal (Tied)']->student_count);
        $this->assertFalse($ls->has('Kinesthetic'));
    }

    public function test_dass21_subscale_casing_is_normalized_and_program_and_section_comparisons_are_separate(): void
    {
        $s1 = $this->createStudent($this->progA, '3rd', '3A');
        $s2 = $this->createStudent($this->progA, '3rd', '3B');

        $sub1 = $this->createSubmitted($s1, $this->currentAy->label, '3rd');
        $sub2 = $this->createSubmitted($s2, $this->currentAy->label, '3rd');

        // Different casing for Depression
        InventoryScore::create([
            'inventory_submission_id' => $sub1->id,
            'category_name' => 'dass21',
            'subscale_name' => 'depression',
            'raw_score' => 6,
            'scaled_score' => 12,
            'severity_label' => 'Mild',
        ]);
        InventoryScore::create([
            'inventory_submission_id' => $sub2->id,
            'category_name' => 'DASS-21',
            'subscale_name' => 'Depression',
            'raw_score' => 10,
            'scaled_score' => 20,
            'severity_label' => 'Mild',
        ]);

        // Unfiltered analytics: normalized Depression count = 2; Program has 1 group (BSIT avg=8.0), Section has 2 groups (3A=6.0, 3B=10.0)
        $resp = $this->actingAs($this->director)->get(route('analytics.index', ['academic_year' => $this->currentAy->label]));
        $resp->assertOk();
        $resp->assertSee('Average DASS-21 Scores by Program');
        $resp->assertSee('Average DASS-21 Scores by Section');
        $resp->assertSee('name="section"', false);

        $dassData = $resp->viewData('dass21Data');
        $this->assertCount(1, $dassData);
        $this->assertSame('Depression', $dassData->first()->subscale_name);
        $this->assertSame(2, (int) $dassData->first()->count);

        $progComp = $resp->viewData('programComparisonData');
        $this->assertCount(1, $progComp);
        $this->assertSame($this->progA->name, $progComp->first()->group_name);
        $this->assertEquals(8.0, (float) $progComp->first()->avg_score);

        $secComp = $resp->viewData('sectionComparisonData')->keyBy('group_name');
        $this->assertCount(2, $secComp);
        $this->assertEquals(6.0, (float) $secComp['3A']->avg_score);
        $this->assertEquals(10.0, (float) $secComp['3B']->avg_score);

        // Filtering by section=3A returns only 3A
        $filtered = $this->actingAs($this->director)->get(route('analytics.index', [
            'academic_year' => $this->currentAy->label,
            'section' => '3A',
        ]));
        $filtered->assertOk();
        $this->assertCount(1, $filtered->viewData('sectionComparisonData'));
        $this->assertSame('3A', $filtered->viewData('sectionComparisonData')->first()->group_name);
    }

    public function test_counselor_scoping_and_student_isolation_are_enforced(): void
    {
        $studentA = $this->createStudent($this->progA, '3rd', '3A');
        $studentB = $this->createStudent($this->progB, '3rd', '3B');

        $subA = $this->createSubmitted($studentA, $this->currentAy->label, '3rd');
        $subB = $this->createSubmitted($studentB, $this->currentAy->label, '3rd');

        InventoryScore::create([
            'inventory_submission_id' => $subA->id,
            'category_name' => 'dass21',
            'subscale_name' => 'Anxiety',
            'raw_score' => 6,
            'scaled_score' => 12,
            'severity_label' => 'Moderate',
        ]);
        InventoryScore::create([
            'inventory_submission_id' => $subB->id,
            'category_name' => 'dass21',
            'subscale_name' => 'Anxiety',
            'raw_score' => 12,
            'scaled_score' => 24,
            'severity_label' => 'Extremely Severe',
        ]);

        // Student cannot access analytics or export
        $this->actingAs($studentA)->get(route('analytics.index'))->assertStatus(403);
        $this->actingAs($studentA)->get(route('analytics.export'))->assertStatus(403);
        $this->actingAs($studentA)->get(route('staff.inventory.index'))->assertStatus(403);

        // Counselor A cannot see Dept B data even when tampering with program_id or section
        $counselorResp = $this->actingAs($this->counselorA)->get(route('analytics.index', [
            'academic_year' => $this->currentAy->label,
            'program_id' => $this->progB->id,
        ]));
        $counselorResp->assertOk();
        $this->assertCount(0, $counselorResp->viewData('dass21Data'));

        // Counselor A's section dropdown must NOT include Dept B's section '3B'
        $counselorDefault = $this->actingAs($this->counselorA)->get(route('analytics.index', [
            'academic_year' => $this->currentAy->label,
        ]));
        $counselorDefault->assertOk();
        $this->assertTrue($counselorDefault->viewData('sections')->contains('3A'));
        $this->assertFalse($counselorDefault->viewData('sections')->contains('3B'));
    }

    public function test_deactivated_current_year_student_is_excluded_consistently_while_historical_is_preserved(): void
    {
        $activeStudent = $this->createStudent($this->progA, '3rd', '3A');
        $deactivatedStudent = User::factory()->create([
            'role' => 'student',
            'program_id' => $this->progA->id,
            'program' => $this->progA->code,
            'year_level' => '3rd',
            'section' => '3A',
            'is_active' => false,
            'deactivated_at' => now(),
            'email_verified_at' => now(),
        ]);

        // Both students submitted in the current AY
        $activeCurrentSub = $this->createSubmitted($activeStudent, $this->currentAy->label, '3rd');
        $activeCurrentSub->update(['quality_classification' => 'ACCEPTABLE']);

        $deactivatedCurrentSub = $this->createSubmitted($deactivatedStudent, $this->currentAy->label, '3rd');
        $deactivatedCurrentSub->update(['quality_classification' => 'FOR REVIEW']);

        // Deactivated student also submitted in the historical AY
        $deactivatedHistSub = $this->createSubmitted($deactivatedStudent, $this->historicalAy->label, '2nd');
        $deactivatedHistSub->update(['quality_classification' => 'ACCEPTABLE']);

        InventoryScore::create([
            'inventory_submission_id' => $activeCurrentSub->id,
            'category_name' => 'dass21',
            'subscale_name' => 'Depression',
            'raw_score' => 6,
            'scaled_score' => 12,
            'severity_label' => 'Mild',
        ]);
        // Null severity_label score on active student should be excluded identically from Chart 1 and CSV export
        InventoryScore::create([
            'inventory_submission_id' => $activeCurrentSub->id,
            'category_name' => 'dass21',
            'subscale_name' => 'Stress',
            'raw_score' => 4,
            'scaled_score' => 8,
            'severity_label' => null,
        ]);
        InventoryScore::create([
            'inventory_submission_id' => $deactivatedCurrentSub->id,
            'category_name' => 'dass21',
            'subscale_name' => 'Depression',
            'raw_score' => 14,
            'scaled_score' => 28,
            'severity_label' => 'Extremely Severe',
        ]);
        InventoryScore::create([
            'inventory_submission_id' => $deactivatedHistSub->id,
            'category_name' => 'dass21',
            'subscale_name' => 'Anxiety',
            'raw_score' => 8,
            'scaled_score' => 16,
            'severity_label' => 'Severe',
        ]);

        DashboardStatsService::clearCache();
        \App\Http\Controllers\Staff\AnalyticsController::clearCache();

        // 1. Current AY Dashboard excludes deactivated student
        $dash = $this->actingAs($this->director)->get(route('dashboard'));
        $dash->assertOk();
        $dash->assertViewHas('registeredStudentsCount', 1);
        $dash->assertViewHas('submittedCount', 1);
        $dash->assertViewHas('flaggedResponsesCount', 0);

        // 2. Current AY Inventory Index (both KPI cards and secondary $summaryCounts bar) excludes deactivated student
        $invCurrent = $this->actingAs($this->director)->get(route('staff.inventory.index', [
            'academic_year' => $this->currentAy->label,
        ]));
        $invCurrent->assertOk();
        $invCurrent->assertViewHas('totalSubmissions', 1);
        $invCurrent->assertViewHas('submittedCount', 1);
        $invCurrent->assertViewHas('totalAssessed', 1);
        $invCurrent->assertViewHas('totalAcceptable', 1);
        $invCurrent->assertViewHas('totalFlaggedForReview', 0);
        $invCurrent->assertViewHas('totalFlagged', 0);
        $invCurrent->assertViewHas('dass21SeverePlus', 0);

        // 3. Current AY Analytics charts exclude deactivated student AND null severity_label; scope label clarifies full AY when sub-filtered
        $analyticsCurrent = $this->actingAs($this->director)->get(route('analytics.index', [
            'academic_year' => $this->currentAy->label,
            'section' => '3A',
        ]));
        $analyticsCurrent->assertOk();
        $analyticsCurrent->assertSee('Full Academic Year', false);
        $analyticsCurrent->assertSee('charts below reflect active filters');
        $dassCurrent = $analyticsCurrent->viewData('dass21Data');
        $this->assertCount(1, $dassCurrent);
        $this->assertSame('Depression', $dassCurrent->first()->subscale_name);
        $this->assertSame('Mild', $dassCurrent->first()->severity_label);
        $this->assertSame(1, (int) $dassCurrent->first()->count);

        // 4. Current AY CSV export matches Chart 1 identically (excludes deactivated student & null severity_label)
        $exportToken = $this->confirmActionToken($this->director, 'analytics.export_csv');
        $exportResp = $this->actingAs($this->director)->get(route('analytics.export', [
            'academic_year' => $this->currentAy->label,
            'confirm_token' => $exportToken,
        ]));
        $exportResp->assertOk();
        ob_start();
        $exportResp->sendContent();
        $csvContent = ob_get_clean();
        $this->assertStringContainsString('Depression,Mild,1', $csvContent);
        $this->assertStringNotContainsString('Extremely Severe', $csvContent);
        $this->assertStringNotContainsString('Unclassified', $csvContent);

        // 5. Historical AY still preserves the deactivated student's historical record
        $invHist = $this->actingAs($this->director)->get(route('staff.inventory.index', [
            'academic_year' => $this->historicalAy->label,
        ]));
        $invHist->assertOk();
        $invHist->assertViewHas('submittedCount', 1);
        $invHist->assertViewHas('totalAssessed', 1);
        $invHist->assertViewHas('completionPercentage', null);

        $analyticsHist = $this->actingAs($this->director)->get(route('analytics.index', [
            'academic_year' => $this->historicalAy->label,
        ]));
        $analyticsHist->assertOk();
        $dassHist = $analyticsHist->viewData('dass21Data');
        $this->assertCount(1, $dassHist);
        $this->assertSame('Anxiety', $dassHist->first()->subscale_name);
        $this->assertSame('Severe', $dassHist->first()->severity_label);
    }

    private function createStudent(Program $program, string $yearLevel, string $section): User
    {
        return User::factory()->create([
            'role' => 'student',
            'program_id' => $program->id,
            'program' => $program->code,
            'year_level' => $yearLevel,
            'section' => $section,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    private function createSubmitted(User $student, string $academicYear, string $yearLevel): InventorySubmission
    {
        return InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $academicYear,
            'year_level' => $yearLevel,
            'started_at' => now()->subMinutes(15),
            'submitted_at' => now(),
            'consent_version' => '1.0',
        ]);
    }
}
