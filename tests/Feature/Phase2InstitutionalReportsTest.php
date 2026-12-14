<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\InventoryFlag;
use App\Models\InventoryResponse;
use App\Models\InventoryScore;
use App\Models\InventorySubmission;
use App\Models\Program;
use App\Models\User;
use App\Services\DashboardStatsService;
use App\Services\InstitutionalReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase2InstitutionalReportsTest extends TestCase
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

    public function test_assessment_summary_report_matches_phase1_metrics_and_excludes_pii(): void
    {
        // 3 active students in Dept A: s1 submitted (Visual), s2 submitted (Tied Visual/Auditory), s3 in-progress draft
        // Plus 1 deactivated current-year student (must be excluded)
        $s1 = $this->createStudent($this->progA, '3rd', '3A', 'SecretFirstOne', 'SecretLastOne', '2026-9901', 'secret1@cct.edu.ph');
        $s2 = $this->createStudent($this->progA, '3rd', '3B', 'SecretFirstTwo', 'SecretLastTwo', '2026-9902', 'secret2@cct.edu.ph');
        $s3 = $this->createStudent($this->progA, '3rd', '3A', 'SecretFirstThree', 'SecretLastThree', '2026-9903', 'secret3@cct.edu.ph');
        $deactivated = User::factory()->create([
            'role' => 'student',
            'first_name' => 'DeactivatedUser',
            'last_name' => 'HiddenLast',
            'student_id' => '2026-9999',
            'email' => 'deactivated@cct.edu.ph',
            'program_id' => $this->progA->id,
            'program' => 'BSIT',
            'year_level' => '3rd',
            'section' => '3A',
            'is_active' => false,
            'deactivated_at' => now(),
            'email_verified_at' => now(),
        ]);

        $sub1 = $this->createSubmitted($s1, $this->currentAy->label, '3rd', 'ACCEPTABLE');
        $sub2 = $this->createSubmitted($s2, $this->currentAy->label, '3rd', 'FOR REVIEW');
        $subDeact = $this->createSubmitted($deactivated, $this->currentAy->label, '3rd', 'FOR REVIEW');

        InventorySubmission::create([
            'user_id' => $s3->id,
            'academic_year' => $this->currentAy->label,
            'year_level' => '3rd',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => null,
            'consent_version' => '1.0',
        ]);

        InventoryResponse::create([
            'inventory_submission_id' => $sub1->id,
            'category' => 'profile',
            'item_number' => 1,
            'response_value' => 'ConfidentialFreeTextResponseXYZ',
        ]);

        InventoryFlag::create([
            'inventory_submission_id' => $sub2->id,
            'flag_type' => 'speed',
            'is_reviewed' => false,
            'details' => ['avg_seconds_per_item' => 0.4],
        ]);

        // DASS-21 scores (mixed casing for Depression)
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
            'raw_score' => 12,
            'scaled_score' => 24,
            'severity_label' => 'Severe',
        ]);
        InventoryScore::create([
            'inventory_submission_id' => $subDeact->id,
            'category_name' => 'dass21',
            'subscale_name' => 'Depression',
            'raw_score' => 16,
            'scaled_score' => 32,
            'severity_label' => 'Extremely Severe',
        ]);

        // Learning Style (s1 = Visual, s2 = Tie -> Multimodal)
        foreach ([
            [$sub1, 'Visual', 10], [$sub1, 'Auditory', 2], [$sub1, 'Kinesthetic', 1],
            [$sub2, 'Visual', 8], [$sub2, 'Auditory', 8], [$sub2, 'Kinesthetic', 2],
        ] as [$sub, $style, $raw]) {
            InventoryScore::create([
                'inventory_submission_id' => $sub->id,
                'category_name' => 'learning_style',
                'subscale_name' => $style,
                'raw_score' => $raw,
            ]);
        }

        // CAT scored instrument
        InventoryScore::create([
            'inventory_submission_id' => $sub1->id,
            'category_name' => 'cat',
            'subscale_name' => null,
            'raw_score' => 25,
        ]);

        DashboardStatsService::clearCache();

        // 1. Export CSV
        $csvToken = $this->confirmActionToken($this->director, 'reports.export_csv');
        $csvResp = $this->actingAs($this->director)->get(route('reports.export.csv', [
            'reportType' => InstitutionalReportService::REPORT_ASSESSMENT_SUMMARY,
            'academic_year' => $this->currentAy->label,
            'confirm_token' => $csvToken,
        ]));
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('content-type'));

        ob_start();
        $csvResp->sendContent();
        $csvContent = ob_get_clean();

        // Verify metadata, disclaimer, and Phase 1 consistent metrics
        $this->assertStringContainsString('Institutional Assessment Summary Report', $csvContent);
        $this->assertStringContainsString('2026-2027', $csvContent);
        $this->assertStringContainsString('Guidance Director', $csvContent);
        $this->assertStringContainsString('do not constitute clinical or psychological diagnoses', $csvContent);
        $this->assertStringContainsString('"Submitted Students",2', $csvContent);
        $this->assertStringContainsString('"In-Progress Drafts",1', $csvContent);
        $this->assertStringContainsString('Depression,0,1,0,1,0,2', $csvContent);
        $this->assertStringContainsString('Visual,1,50%', $csvContent);
        $this->assertStringContainsString('"Multimodal (Tied)",1,50%', $csvContent);

        // Verify ZERO PII / individual response leakage
        foreach (['SecretFirstOne', 'SecretLastOne', '2026-9901', 'secret1@cct.edu.ph', 'ConfidentialFreeTextResponseXYZ', 'DeactivatedUser'] as $pii) {
            $this->assertStringNotContainsString($pii, $csvContent);
        }

        // Verify ActivityLog entry created
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'report.institutional_exported',
            'module' => 'Reports',
            'actor_id' => $this->director->id,
        ]);

        // 2. Export PDF
        $pdfToken = $this->confirmActionToken($this->director, 'reports.export_pdf');
        $pdfResp = $this->actingAs($this->director)->get(route('reports.export.pdf', [
            'reportType' => InstitutionalReportService::REPORT_ASSESSMENT_SUMMARY,
            'academic_year' => $this->currentAy->label,
            'confirm_token' => $pdfToken,
        ]));
        $pdfResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $pdfResp->getContent());

        // 3. Verify rendered PDF Blade HTML contains required metadata & disclaimer and zero PII
        $service = app(InstitutionalReportService::class);
        $report = $service->buildReport(InstitutionalReportService::REPORT_ASSESSMENT_SUMMARY, $this->director, [
            'academic_year' => $this->currentAy->label,
            'year_level' => null,
            'department_id' => null,
            'program_id' => null,
            'section' => null,
            'date_from' => null,
            'date_to' => null,
            '_unauthorized_scope' => false,
        ]);
        $html = view('pdf.reports.institutional', ['report' => $report])->render();
        $this->assertStringContainsString('Non-Diagnostic Screening Notice', $html);
        $this->assertStringContainsString('Guidance Director', $html);
        $this->assertStringContainsString('All Schools (Institutional Scope)', $html);
        $this->assertStringNotContainsString('SecretFirstOne', $html);
        $this->assertStringNotContainsString('ConfidentialFreeTextResponseXYZ', $html);
    }

    public function test_participation_report_discloses_unavailable_historical_denominator(): void
    {
        $student = $this->createStudent($this->progA, '2nd', '2A');
        $this->createSubmitted($student, $this->historicalAy->label, '1st');

        $csvToken = $this->confirmActionToken($this->director, 'reports.export_csv');
        $csvResp = $this->actingAs($this->director)->get(route('reports.export.csv', [
            'reportType' => InstitutionalReportService::REPORT_PARTICIPATION_COMPLETION,
            'academic_year' => $this->historicalAy->label,
            'confirm_token' => $csvToken,
        ]));
        $csvResp->assertOk();

        ob_start();
        $csvResp->sendContent();
        $csv = ob_get_clean();

        $this->assertStringContainsString('Historical Enrollment Disclosure', $csv);
        $this->assertStringContainsString('Unavailable', $csv);
        $this->assertStringContainsString('1st,Unavailable,1,0,Unavailable,Unavailable', $csv);
    }

    public function test_comparison_report_and_csv_formula_injection_sanitization(): void
    {
        $evilProgram = Program::create([
            'department_id' => $this->deptA->id,
            'name' => '=SUM(1,2)',
            'code' => 'EVIL',
        ]);

        $student = $this->createStudent($evilProgram, '3rd', '+CMD(1)');
        $sub = $this->createSubmitted($student, $this->currentAy->label, '3rd');

        InventoryScore::create([
            'inventory_submission_id' => $sub->id,
            'category_name' => 'dass21',
            'subscale_name' => 'Anxiety',
            'raw_score' => 10,
            'scaled_score' => 20,
            'severity_label' => 'Extremely Severe',
        ]);

        $csvToken = $this->confirmActionToken($this->director, 'reports.export_csv');
        $csvResp = $this->actingAs($this->director)->get(route('reports.export.csv', [
            'reportType' => InstitutionalReportService::REPORT_COMPARISON,
            'academic_year' => $this->currentAy->label,
            'confirm_token' => $csvToken,
        ]));
        $csvResp->assertOk();

        ob_start();
        $csvResp->sendContent();
        $csv = ob_get_clean();

        $this->assertStringContainsString("'=SUM(1,2)", $csv);
        $this->assertStringContainsString("'+CMD(1)", $csv);
        $this->assertStringContainsString('SECTION: COMPARISON BY PROGRAM', $csv);
        $this->assertStringContainsString('SECTION: COMPARISON BY YEAR LEVEL', $csv);
        $this->assertStringContainsString('SECTION: COMPARISON BY SECTION', $csv);
    }

    public function test_counselor_scoping_student_isolation_password_confirmation_and_invalid_type(): void
    {
        $studentA = $this->createStudent($this->progA, '3rd', '3A');
        $studentB = $this->createStudent($this->progB, '3rd', '3B');

        $subA = $this->createSubmitted($studentA, $this->currentAy->label, '3rd');
        $subB = $this->createSubmitted($studentB, $this->currentAy->label, '3rd');

        InventoryScore::create([
            'inventory_submission_id' => $subA->id,
            'category_name' => 'dass21',
            'subscale_name' => 'Stress',
            'raw_score' => 5,
            'scaled_score' => 10,
            'severity_label' => 'Normal',
        ]);
        InventoryScore::create([
            'inventory_submission_id' => $subB->id,
            'category_name' => 'dass21',
            'subscale_name' => 'Stress',
            'raw_score' => 16,
            'scaled_score' => 32,
            'severity_label' => 'Extremely Severe',
        ]);

        // 1. Student is blocked (403)
        $this->actingAs($studentA)->get(route('reports.export.pdf', ['reportType' => InstitutionalReportService::REPORT_ASSESSMENT_SUMMARY]))->assertStatus(403);
        $this->actingAs($studentA)->get(route('reports.export.csv', ['reportType' => InstitutionalReportService::REPORT_ASSESSMENT_SUMMARY]))->assertStatus(403);

        // 2. Missing password confirmation token is blocked
        $noTokenResp = $this->actingAs($this->director)->get(route('reports.export.csv', [
            'reportType' => InstitutionalReportService::REPORT_ASSESSMENT_SUMMARY,
        ]));
        $this->assertNotEquals(200, $noTokenResp->getStatusCode());

        // 3. Unknown report type returns 404 even with valid token
        $badTypeToken = $this->confirmActionToken($this->director, 'reports.export_csv');
        $this->actingAs($this->director)->get(route('reports.export.csv', [
            'reportType' => 'unknown_report',
            'confirm_token' => $badTypeToken,
        ]))->assertStatus(404);

        // 4. Counselor A cannot see Dept B data, even when tampering with department_id
        $counselorToken = $this->confirmActionToken($this->counselorA, 'reports.export_csv');
        $tamperedResp = $this->actingAs($this->counselorA)->get(route('reports.export.csv', [
            'reportType' => InstitutionalReportService::REPORT_COMPARISON,
            'academic_year' => $this->currentAy->label,
            'department_id' => $this->deptB->id,
            'confirm_token' => $counselorToken,
        ]));
        $tamperedResp->assertOk();

        ob_start();
        $tamperedResp->sendContent();
        $tamperedCsv = ob_get_clean();

        $this->assertStringNotContainsString($this->progB->name, $tamperedCsv);
        $this->assertStringNotContainsString('3B', $tamperedCsv);
        $this->assertStringContainsString('Guidance Counselor', $tamperedCsv);
        $this->assertStringContainsString($this->deptA->name, $tamperedCsv);

        // Verify activity log recorded for counselor export
        $this->assertTrue(
            ActivityLog::where('action', 'report.institutional_exported')
                ->where('actor_id', $this->counselorA->id)
                ->exists()
        );
    }

    public function test_tampered_unauthorized_program_id_does_not_leak_program_name_in_pdf_or_csv_metadata(): void
    {
        $studentB = $this->createStudent($this->progB, '3rd', '3B');
        $this->createSubmitted($studentB, $this->currentAy->label, '3rd');

        // Counselor A tampers with program_id belonging to Dept B
        $csvToken = $this->confirmActionToken($this->counselorA, 'reports.export_csv');
        $csvResp = $this->actingAs($this->counselorA)->get(route('reports.export.csv', [
            'reportType' => InstitutionalReportService::REPORT_ASSESSMENT_SUMMARY,
            'academic_year' => $this->currentAy->label,
            'program_id' => $this->progB->id,
            'confirm_token' => $csvToken,
        ]));
        $csvResp->assertOk();

        ob_start();
        $csvResp->sendContent();
        $csv = ob_get_clean();

        // Unauthorized program name must NOT appear anywhere in CSV metadata or body
        $this->assertStringNotContainsString($this->progB->name, $csv);
        $this->assertStringContainsString('"Filtered Submitted Inventories",0', $csv);

        // Verify PDF HTML also omits unauthorized program name
        $service = app(InstitutionalReportService::class);
        $request = \Illuminate\Http\Request::create('/manage/reports/assessment_summary/pdf', 'GET', [
            'academic_year' => $this->currentAy->label,
            'program_id' => $this->progB->id,
        ]);
        $filters = $service->parseFilters($request, $this->counselorA);
        $this->assertNull($filters['program_id']);
        $this->assertTrue($filters['_unauthorized_scope']);

        $report = $service->buildReport(InstitutionalReportService::REPORT_ASSESSMENT_SUMMARY, $this->counselorA, $filters);
        $html = view('pdf.reports.institutional', ['report' => $report])->render();
        $this->assertStringNotContainsString($this->progB->name, $html);
        $this->assertSame(0, $report['quality']['total_submitted']);
    }

    public function test_participation_date_window_distinguishes_outside_window_submissions_from_not_started_and_drafts(): void
    {
        // 5 active students in BSIT (current AY):
        // sBefore: submitted BEFORE date_from (2026-10-01)
        // sWithin: submitted WITHIN [2026-10-10, 2026-10-20] (2026-10-15)
        // sAfter:  submitted AFTER date_to (2026-10-25)
        // sDraft:  in-progress draft (submitted_at = null)
        // sNever:  truly Not Started (no submission row at all)
        $sBefore = $this->createStudent($this->progA, '3rd', '3A');
        $sWithin = $this->createStudent($this->progA, '3rd', '3A');
        $sAfter = $this->createStudent($this->progA, '3rd', '3A');
        $sDraft = $this->createStudent($this->progA, '3rd', '3A');
        $this->createStudent($this->progA, '3rd', '3A'); // sNever

        InventorySubmission::create([
            'user_id' => $sBefore->id,
            'academic_year' => $this->currentAy->label,
            'year_level' => '3rd',
            'started_at' => '2026-10-01 08:00:00',
            'submitted_at' => '2026-10-01 09:00:00',
            'consent_version' => '1.0',
        ]);
        InventorySubmission::create([
            'user_id' => $sWithin->id,
            'academic_year' => $this->currentAy->label,
            'year_level' => '3rd',
            'started_at' => '2026-10-15 08:00:00',
            'submitted_at' => '2026-10-15 09:00:00',
            'consent_version' => '1.0',
        ]);
        InventorySubmission::create([
            'user_id' => $sAfter->id,
            'academic_year' => $this->currentAy->label,
            'year_level' => '3rd',
            'started_at' => '2026-10-25 08:00:00',
            'submitted_at' => '2026-10-25 09:00:00',
            'consent_version' => '1.0',
        ]);
        InventorySubmission::create([
            'user_id' => $sDraft->id,
            'academic_year' => $this->currentAy->label,
            'year_level' => '3rd',
            'started_at' => '2026-10-16 08:00:00',
            'submitted_at' => null,
            'consent_version' => '1.0',
        ]);

        // Verify structured service output (used identically by PDF and CSV)
        $service = app(InstitutionalReportService::class);
        $request = \Illuminate\Http\Request::create('/manage/reports/participation_completion/csv', 'GET', [
            'academic_year' => $this->currentAy->label,
            'date_from' => '2026-10-10',
            'date_to' => '2026-10-20',
        ]);
        $filters = $service->parseFilters($request, $this->director);
        $report = $service->buildReport(InstitutionalReportService::REPORT_PARTICIPATION_COMPLETION, $this->director, $filters);

        $this->assertTrue($report['meta']['has_date_filter']);
        $progRow = collect($report['by_program'])->firstWhere('label', $this->progA->name);
        $this->assertNotNull($progRow);
        $this->assertSame(5, $progRow['registered']);
        $this->assertSame(1, $progRow['submitted']);                // sWithin
        $this->assertSame(2, $progRow['submitted_outside_window']); // sBefore + sAfter
        $this->assertSame(1, $progRow['in_progress']);              // sDraft
        $this->assertSame(1, $progRow['not_started']);              // sNever ONLY (not 3!)
        $this->assertEquals(20.0, $progRow['completion_percentage']);

        // Verify CSV output includes the Submitted (Outside Window) column and exact counts
        $csvToken = $this->confirmActionToken($this->director, 'reports.export_csv');
        $csvResp = $this->actingAs($this->director)->get(route('reports.export.csv', [
            'reportType' => InstitutionalReportService::REPORT_PARTICIPATION_COMPLETION,
            'academic_year' => $this->currentAy->label,
            'date_from' => '2026-10-10',
            'date_to' => '2026-10-20',
            'confirm_token' => $csvToken,
        ]));
        $csvResp->assertOk();

        ob_start();
        $csvResp->sendContent();
        $csv = ob_get_clean();

        $this->assertStringContainsString('Submitted (In Window)', $csv);
        $this->assertStringContainsString('Submitted (Outside Window)', $csv);
        $this->assertStringContainsString('"' . $this->progA->name . '",5,1,2,1,1,20%', $csv);

        // Verify rendered PDF HTML contains the exact same date-windowed columns
        $html = view('pdf.reports.institutional', ['report' => $report])->render();
        $this->assertStringContainsString('Submitted (In Window)', $html);
        $this->assertStringContainsString('Submitted (Outside Window)', $html);
    }

    private function createStudent(
        Program $program,
        string $yearLevel,
        string $section,
        string $firstName = 'Test',
        string $lastName = 'Student',
        ?string $studentId = null,
        ?string $email = null
    ): User {
        return User::factory()->create(array_filter([
            'role' => 'student',
            'first_name' => $firstName,
            'last_name' => $lastName,
            'student_id' => $studentId,
            'email' => $email,
            'program_id' => $program->id,
            'program' => $program->code,
            'year_level' => $yearLevel,
            'section' => $section,
            'is_active' => true,
            'email_verified_at' => now(),
        ], fn ($v) => $v !== null));
    }

    private function createSubmitted(
        User $student,
        string $academicYear,
        string $yearLevel,
        string $quality = 'ACCEPTABLE'
    ): InventorySubmission {
        return InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $academicYear,
            'year_level' => $yearLevel,
            'started_at' => now()->subMinutes(15),
            'submitted_at' => now(),
            'consent_version' => '1.0',
            'quality_classification' => $quality,
        ]);
    }
}
