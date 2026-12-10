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
use App\Models\QuestionCategory;
use App\Models\QuestionItem;
use App\Models\ResponseQualityAssessment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerificationAndFlaggedRedesignTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $student;
    private AcademicYear $academicYear;
    private Program $program;

    protected function setUp(): void
    {
        parent::setUp();

        $this->academicYear = AcademicYear::create([
            'label' => '2026-2027',
            'is_current' => true,
        ]);

        $dept = Department::create(['name' => 'School of Computer Studies']);
        $this->program = Program::create([
            'department_id' => $dept->id,
            'name' => 'Bachelor of Science in Information Technology',
            'code' => 'BSIT',
        ]);

        $this->admin = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->student = User::factory()->create([
            'role' => 'student',
            'first_name' => 'Test',
            'last_name' => 'Student',
            'student_id' => '2024999001',
            'department_id' => $dept->id,
            'program_id' => $this->program->id,
            'program' => 'BSIT',
            'year_level' => '4th',
            'year_level_confirmed' => true,
            'section' => '4-1',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_flagged_responses_consolidates_multiple_flags_into_one_submission_row_and_reviews_all(): void
    {
        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => '2026-2027',
            'started_at' => now()->subMinutes(5),
            'submitted_at' => now(),
            'quality_classification' => 'FOR REVIEW',
        ]);

        foreach (['ars30', 'big_five', 'bpaq', 'dass21'] as $cat) {
            InventoryFlag::create([
                'inventory_submission_id' => $submission->id,
                'flag_type' => 'straight_line',
                'category' => $cat,
                'severity' => 'mild',
                'is_reviewed' => false,
                'details' => ['percentage' => 100],
            ]);
        }

        InventoryFlag::create([
            'inventory_submission_id' => $submission->id,
            'flag_type' => 'speed',
            'severity' => 'mild',
            'is_reviewed' => false,
            'details' => ['avg_seconds_per_item' => 0.44],
        ]);

        $response = $this->actingAs($this->admin)->get(route('staff.flags.index'));
        $response->assertOk();

        // Exactly 1 submission row rendered for Student, Test despite 5 InventoryFlag rows
        $html = $response->getContent();
        $this->assertSame(1, substr_count($html, 'Student, Test'));

        // Category deep-link chips present inside that single consolidated row
        $response->assertSee('Fast Completion (0.44s/item)');
        $response->assertSee('Repetitive Answers (4 sections)');
        $response->assertSee('ARS-30');
        $response->assertSee('DASS-21');
        $response->assertSee('section=ars30', false);

        // Bulk review all flags on the submission without leaking private counselor notes in ActivityLog
        $secretNote = 'CONFIDENTIAL_SUBMISSION_REVIEW_NOTE';
        $reviewResponse = $this->actingAs($this->admin)->patch(route('staff.flags.review-submission', $submission), [
            'action' => 'review',
            'reviewer_notes' => $secretNote,
        ]);
        $reviewResponse->assertRedirect();

        $this->assertSame(0, InventoryFlag::where('inventory_submission_id', $submission->id)->where('is_reviewed', false)->count());
        $this->assertDatabaseMissing('activity_logs', [
            'description' => "Reviewed all flagged responses for Test Student (A.Y. 2026-2027). {$secretNote}",
        ]);
        $log = ActivityLog::where('action', 'flag.reviewed')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertStringNotContainsString($secretNote, json_encode($log->toArray()));

        // Toggle back to unreviewed
        $unreviewResponse = $this->actingAs($this->admin)->patch(route('staff.flags.review-submission', $submission), [
            'action' => 'unreview',
        ]);
        $unreviewResponse->assertRedirect();
        $this->assertSame(5, InventoryFlag::where('inventory_submission_id', $submission->id)->where('is_reviewed', false)->count());
    }

    public function test_verification_view_and_student_profile_display_counseling_guidance_and_master_detail_sections(): void
    {
        $ars = QuestionCategory::create([
            'academic_year_id' => $this->academicYear->id,
            'name' => 'ars30',
            'display_name' => 'Academic Resilience Scale (ARS-30)',
            'year_level' => '4th',
            'scale_type' => 'numeric_scale',
            'scale_min' => 1,
            'scale_max' => 5,
            'display_order' => 1,
        ]);

        QuestionItem::create([
            'question_category_id' => $ars->id,
            'item_number' => 1,
            'prompt' => 'ARS Prompt One',
        ]);

        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => '2026-2027',
            'started_at' => now()->subMinutes(15),
            'submitted_at' => now(),
            'quality_classification' => 'FOR REVIEW',
        ]);

        InventoryResponse::create([
            'inventory_submission_id' => $submission->id,
            'category' => 'ars30',
            'item_number' => 1,
            'response_value' => '5',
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
            'classification' => 'FOR REVIEW',
            'speed_status' => 'normal',
            'straight_line_status' => 'flagged',
            'contradiction_status' => 'normal',
            'flag_reasons' => ['Repetitive answers'],
            'metrics' => [
                'speed' => ['avg_seconds_per_item' => 4.2, 'total_duration_seconds' => 120],
                'straight_line' => ['categories' => []],
                'contradiction' => ['flagged_pairs' => []],
            ],
            'version' => 1,
            'assessed_at' => now(),
        ]);

        $verification = $this->actingAs($this->admin)->get(route('staff.inventory.show', [
            'submission' => $submission,
            'tab' => 'responses',
            'section' => 'ars30',
        ]));
        $verification->assertOk();
        $verification->assertSee('Counseling Interpretation &amp; Recommended Next Steps', false);
        $verification->assertSee('Priority Counseling Follow-up');
        $verification->assertSee('Schedule a priority individual counseling intake session');
        $verification->assertSee('Response Quality Assessment');
        $verification->assertSee('Original Student Responses');
        $verification->assertSee('Updated Flag Settings thresholds?');
        $verification->assertSee('ARS Prompt One');

        // Header removes redundant "A.Y. ... • Student" subtitle and uses distinct user + download SVG icons
        $verification->assertDontSee('A.Y. 2026-2027 &bull; Test Student', false);
        $verification->assertSee('M15.75 6a3.75 3.75', false);
        $verification->assertSee('M3 16.5v2.25A2.25 2.25', false);

        // Uninterpreted multi-subscale & single-score totals are grouped cleanly without "Recorded" badge clutter
        InventoryScore::create([
            'inventory_submission_id' => $submission->id,
            'category_name' => 'big_five',
            'subscale_name' => 'Extraversion',
            'raw_score' => 30,
        ]);
        InventoryScore::create([
            'inventory_submission_id' => $submission->id,
            'category_name' => 'big_five',
            'subscale_name' => 'Agreeableness',
            'raw_score' => 36,
        ]);

        $verificationWithGrouped = $this->actingAs($this->admin)->get(route('staff.inventory.show', $submission));
        $verificationWithGrouped->assertOk();
        $verificationWithGrouped->assertSee('Assessment Scores &amp; Interpretations', false);
        $verificationWithGrouped->assertSee('Depression Anxiety Stress Scales (DASS-21)');
        $verificationWithGrouped->assertSee('data-category="big_five"', false);
        $verificationWithGrouped->assertSee('data-subscale="Extraversion"', false);
        $verificationWithGrouped->assertDontSee('>Recorded<', false);
        $verificationWithGrouped->assertDontSee('Raw reference totals');
        $verificationWithGrouped->assertSee('max-w-[1440px]', false);
        $verificationWithGrouped->assertSee('overscroll-contain', false);
        $verificationWithGrouped->assertSee('lg:h-[calc(100dvh-14.25rem)]', false);
        $verificationWithGrouped->assertSee('Overview &amp; Guidance', false);

        // Verify 2-column grid DOM structure (no stray closing div breaking xl:col-span-5 / xl:col-span-7)
        $dom = new \DOMDocument();
        @$dom->loadHTML($verificationWithGrouped->getContent());
        $xpath = new \DOMXPath($dom);
        $col5 = $xpath->query("//div[contains(@class, 'xl:grid-cols-12')]/div[contains(@class, 'xl:col-span-5')]");
        $col7 = $xpath->query("//div[contains(@class, 'xl:grid-cols-12')]/div[contains(@class, 'xl:col-span-7')]");
        $responsesInWorkspace = $xpath->query("//div[contains(@x-data, 'activeMainTab')]//div[@id='student-responses']");
        $this->assertSame(1, $col5->length);
        $this->assertSame(1, $col7->length);
        $this->assertSame(1, $responsesInWorkspace->length);

        // Student Profile Overview & Responses tab also share wide layout, actionable guidance + unified response viewer
        $profile = $this->actingAs($this->admin)->get(route('staff.students.show', $this->student));
        $profile->assertOk();
        $profile->assertSee('max-w-[1440px]', false);
        $profile->assertSee('overscroll-contain', false);
        $profile->assertSee('Counseling Interpretation &amp; Recommended Next Steps', false);
        $profile->assertSee('Priority Counseling Follow-up');
        $profile->assertSee('Latest Scoring Results');
        $profile->assertSee('Student Questionnaire Responses');
        $profile->assertSee('ARS Prompt One');
    }

    public function test_mock_student_seeder_keeps_profile_answers_coherent_on_straightlined_profiles(): void
    {
        $this->seed(\Database\Seeders\FirstYearQuestionBankSeeder::class);
        $this->seed(\Database\Seeders\UpperYearsQuestionBankSeeder::class);
        $this->seed(\Database\Seeders\MockStudentResponseSeeder::class);

        $studentThree = User::where('email', 's3@cct.edu.ph')->first();
        $this->assertNotNull($studentThree);

        $submission = InventorySubmission::where('user_id', $studentThree->id)->latest('id')->first();
        $this->assertNotNull($submission);
        $this->assertSame('FOR REVIEW', $submission->quality_classification);

        $profileQ1 = InventoryResponse::where('inventory_submission_id', $submission->id)
            ->where('category', 'profile')
            ->where('item_number', 1)
            ->value('response_value');
        $profileQ2 = InventoryResponse::where('inventory_submission_id', $submission->id)
            ->where('category', 'profile')
            ->where('item_number', 2)
            ->value('response_value');

        $this->assertSame('No', $profileQ1);
        $this->assertSame('N/A', $profileQ2);
    }

    public function test_pdf_export_populates_meaningful_interpretations_without_na_for_all_instruments(): void
    {
        $this->seed(\Database\Seeders\FirstYearQuestionBankSeeder::class);
        $this->seed(\Database\Seeders\UpperYearsQuestionBankSeeder::class);
        $this->seed(\Database\Seeders\InterpretationRangeSeeder::class);
        $this->seed(\Database\Seeders\MockStudentResponseSeeder::class);

        $studentsToCheck = [
            's2@cct.edu.ph',
            'juan.delacruz@citycollegeoftagaytay.edu.ph',
        ];

        foreach ($studentsToCheck as $email) {
            $student = User::where('email', $email)->firstOrFail();
            $submission = InventorySubmission::with(['user.structuredProgram.department', 'scores', 'responses'])
                ->where('user_id', $student->id)
                ->latest('id')
                ->firstOrFail();

            // Verify controller streams real PDF cleanly
            $pdfToken = $this->confirmActionToken($this->admin, 'inventory.export_pdf');
            $pdfResponse = $this->actingAs($this->admin)->get(route('staff.inventory.export', ['submission' => $submission->id, 'confirm_token' => $pdfToken]));
            $pdfResponse->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('content-type'));

            // Verify rendered Blade HTML for Computed Scores contains zero N/A cells
            $ayModel = AcademicYear::where('label', $submission->academic_year)->first();
            $catNames = $submission->scores->pluck('category_name')->unique()->values()->all();
            $categories = QuestionCategory::with(['questionItems.subcategory', 'interpretationRanges'])
                ->where('academic_year_id', $ayModel->id)
                ->whereIn('name', $catNames)
                ->orderBy('display_order')
                ->get();
            $scoresByCategory = $submission->scores->groupBy('category_name');
            $responsesByCategory = $submission->responses->groupBy('category');

            $html = view('pdf.inventory-submission', compact('submission', 'scoresByCategory', 'responsesByCategory', 'categories'))->render();
            $computedScoresPart = explode('Assessment Results &amp; Scores', $html, 2)[1] ?? '';

            $this->assertNotSame('', $computedScoresPart);
            $this->assertStringNotContainsString('>N/A<', preg_replace('/\s+/', '', $computedScoresPart));
            $this->assertStringNotContainsString('worried_cluster', $computedScoresPart);
            $this->assertStringNotContainsString('liked_cluster', $computedScoresPart);
            $this->assertStringContainsString('Composite Sum', $computedScoresPart);
            $this->assertStringContainsString('Preference', $computedScoresPart);

            if ($email === 's2@cct.edu.ph') {
                $this->assertStringContainsString('Worried Cluster', $computedScoresPart);
                $this->assertStringContainsString('Liked Cluster', $computedScoresPart);
                $this->assertStringContainsString('Range', $computedScoresPart);
            } else {
                $this->assertStringContainsString('Screening Cutoff', $computedScoresPart);
            }
        }
    }

    public function test_verification_view_scopes_categories_by_year_level_and_renders_inline_flag_context_and_paging(): void
    {
        // Seed 1st-year DASS-21 first (lower ID / display_order=3) and 4th-year DASS-21 (display_order=13)
        $firstYearDass = QuestionCategory::create([
            'academic_year_id' => $this->academicYear->id,
            'name' => 'dass21',
            'display_name' => 'Depression Anxiety Stress Scales (DASS-21)',
            'year_level' => '1st',
            'scale_type' => 'numeric_scale',
            'scale_min' => 0,
            'scale_max' => 3,
            'display_order' => 3,
        ]);
        QuestionItem::create([
            'question_category_id' => $firstYearDass->id,
            'item_number' => 1,
            'prompt' => 'WRONG FIRST YEAR DASS PROMPT',
        ]);

        $fourthYearDass = QuestionCategory::create([
            'academic_year_id' => $this->academicYear->id,
            'name' => 'dass21',
            'display_name' => 'Depression Anxiety Stress Scales (DASS-21)',
            'year_level' => '4th',
            'scale_type' => 'numeric_scale',
            'scale_min' => 0,
            'scale_max' => 3,
            'scale_labels' => [
                0 => 'Did not apply to me at all',
                1 => 'Applied to me to some degree',
                2 => 'Applied to me to a considerable degree',
                3 => 'Applied to me very much',
            ],
            'display_order' => 13,
        ]);
        for ($i = 1; $i <= 8; $i++) {
            QuestionItem::create([
                'question_category_id' => $fourthYearDass->id,
                'item_number' => $i,
                'prompt' => "Correct Fourth Year DASS Item {$i}",
            ]);
        }

        $submission = InventorySubmission::create([
            'user_id' => $this->student->id,
            'academic_year' => '2026-2027',
            'started_at' => now()->subMinutes(10),
            'submitted_at' => now(),
            'quality_classification' => 'FOR REVIEW',
        ]);

        for ($i = 1; $i <= 8; $i++) {
            InventoryResponse::create([
                'inventory_submission_id' => $submission->id,
                'category' => 'dass21',
                'item_number' => $i,
                'response_value' => '3',
            ]);
        }

        InventoryFlag::create([
            'inventory_submission_id' => $submission->id,
            'flag_type' => 'straight_line',
            'category' => 'dass21',
            'severity' => 'mild',
            'is_reviewed' => false,
            'details' => ['repeated_value' => '3', 'max_frequency' => 8, 'total_items' => 8, 'percentage' => 100],
        ]);

        ResponseQualityAssessment::create([
            'inventory_submission_id' => $submission->id,
            'classification' => 'FOR REVIEW',
            'speed_status' => 'normal',
            'straight_line_status' => 'flagged',
            'contradiction_status' => 'normal',
            'flag_reasons' => ['Repetitive answers in DASS-21'],
            'metrics' => [
                'speed' => ['avg_seconds_per_item' => 3.5, 'total_duration_seconds' => 28],
                'straight_line' => [
                    'categories' => [
                        'dass21' => [
                            'repeated_value' => '3',
                            'max_frequency' => 8,
                            'total_items' => 8,
                            'percentage' => 100,
                            'threshold' => 80,
                        ],
                    ],
                ],
                'contradiction' => ['flagged_pairs' => []],
            ],
            'version' => 1,
            'assessed_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)->get(route('staff.inventory.show', [
            'submission' => $submission,
            'tab' => 'responses',
            'section' => 'dass21',
        ]));

        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('hidden="until-found"', $html);
        $this->assertStringContainsString('Correct Fourth Year DASS Item 1', $html);
        $this->assertStringNotContainsString('WRONG FIRST YEAR DASS PROMPT', $html);
        $this->assertStringContainsString('Applied to me to a considerable degree', $html);
        $this->assertStringContainsString('Flagged Section:', $html);
        $this->assertStringContainsString('Repetitive answers (&quot;3&quot; on 8/8 items, 100%)', $html);
        $this->assertStringContainsString('View all', $html);

        // Student profile questionnaire tab also resolves 4th year categories without picking 1st year duplicate
        $profileResponse = $this->actingAs($this->admin)->get(route('staff.students.show', [
            'student' => $this->student,
            'tab' => 'responses',
        ]));
        $profileResponse->assertOk();
        $profileResponse->assertSee('Correct Fourth Year DASS Item 1');
        $profileResponse->assertDontSee('WRONG FIRST YEAR DASS PROMPT');
    }
}
