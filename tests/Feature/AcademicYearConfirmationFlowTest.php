<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AssessmentSchedule;
use App\Models\InventoryResponse;
use App\Models\InventorySubmission;
use App\Models\QuestionCategory;
use App\Models\QuestionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcademicYearConfirmationFlowTest extends TestCase
{
    use RefreshDatabase;

    private function createFormForYearLevel(AcademicYear $ay, string $yearLevel, string $categoryName): void
    {
        $cat = QuestionCategory::create([
            'academic_year_id' => $ay->id,
            'year_level' => $yearLevel,
            'name' => $categoryName,
            'display_name' => "{$yearLevel} Year Inventory",
            'scale_type' => 'text',
            'display_order' => 1,
        ]);
        $cat->yearLevelAssignments()->create([
            'academic_year_id' => $ay->id,
            'year_level' => $yearLevel,
            'display_order' => 1,
        ]);

        QuestionItem::create([
            'question_category_id' => $cat->id,
            'item_number' => 1,
            'prompt' => "Sample {$yearLevel} question",
            'input_type' => 'text',
            'is_required' => true,
        ]);

        AssessmentSchedule::create([
            'academic_year_id' => $ay->id,
            'year_level' => $yearLevel,
            'program_id' => null,
            'open_date' => now()->subDay()->toDateString(),
            'open_time' => '00:00',
            'close_date' => now()->addDay()->toDateString(),
            'close_time' => '23:59',
        ]);
    }

    public function test_activating_new_academic_year_preserves_students_and_drafts_and_prompts_on_next_login(): void
    {
        $admin = User::factory()->create(['role' => 'system_admin']);
        $ay1 = AcademicYear::create(['label' => '2025-2026', 'is_current' => true]);
        $ay2 = AcademicYear::create(['label' => '2026-2027', 'is_current' => false]);

        $student = User::factory()->create([
            'role' => 'student',
            'year_level' => '2nd',
            'section' => '2-1',
            'is_irregular' => false,
            'inventory_year_level' => '2nd',
            'needs_section_confirmation' => false,
            'confirmed_academic_year_id' => $ay1->id,
        ]);

        $draft = InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $ay1->label,
            'year_level' => '2nd',
            'started_at' => now()->subHour(),
            'submitted_at' => null,
        ]);

        $this->actingAs($admin)
            ->patch(route('institution.academic-years.set-current', $ay2->id), [
                'confirmed' => '1',
                'confirm_password' => 'password',
            ])
            ->assertRedirect(route('institution.index'));

        $student->refresh();
        $this->assertSame('2nd', $student->year_level);
        $this->assertSame('2-1', $student->section);
        $this->assertFalse($student->is_irregular);
        $this->assertDatabaseHas('inventory_submissions', ['id' => $draft->id]);

        // Student cannot bypass prompt via direct URLs
        $this->actingAs($student)->get('/dashboard')->assertRedirect(route('student.section-confirmation.show'));
        $this->actingAs($student)->get('/inventory')->assertRedirect(route('student.section-confirmation.show'));
        $this->actingAs($student)->get(route('student.section-confirmation.show'))->assertOk();
    }

    public function test_regular_student_confirmation_assigns_entered_year_level_and_runs_once_per_year(): void
    {
        $ay1 = AcademicYear::create(['label' => '2025-2026', 'is_current' => false]);
        $ay2 = AcademicYear::create(['label' => '2026-2027', 'is_current' => true]);
        $ay3 = AcademicYear::create(['label' => '2027-2028', 'is_current' => false]);
        $this->createFormForYearLevel($ay2, '2nd', 'cat_2nd');

        $student = User::factory()->create([
            'role' => 'student',
            'year_level' => '1st',
            'section' => '1-1',
            'needs_section_confirmation' => false,
            'confirmed_academic_year_id' => $ay1->id,
        ]);

        $this->actingAs($student)
            ->post(route('student.section-confirmation.store'), [
                'is_irregular' => '0',
                'year_section' => '2-3',
            ])
            ->assertRedirect(route('dashboard'));

        $student->refresh();
        $this->assertSame('2nd', $student->year_level);
        $this->assertSame('2-3', $student->section);
        $this->assertFalse($student->is_irregular);
        $this->assertSame('2nd', $student->inventory_year_level);
        $this->assertSame($ay2->id, $student->confirmed_academic_year_id);

        // Not prompted again in same year, and inventory opens 2nd Year form
        $this->actingAs($student)->get('/dashboard')->assertOk();
        $this->actingAs($student)->get('/inventory')->assertOk()->assertSee('2nd Year Inventory');

        // Duplicate submission cannot overwrite or duplicate
        $this->actingAs($student)
            ->post(route('student.section-confirmation.store'), [
                'is_irregular' => '0',
                'year_section' => '4-1',
            ])
            ->assertRedirect(route('dashboard'));
        $this->assertSame('2nd', $student->fresh()->year_level);
        $this->assertSame('2-3', $student->fresh()->section);

        // Activating a 3rd academic year prompts again
        $ay2->update(['is_current' => false]);
        $ay3->update(['is_current' => true]);
        $this->actingAs($student->fresh())->get('/dashboard')->assertRedirect(route('student.section-confirmation.show'));
    }

    public function test_irregular_student_assigns_next_inventory_form_while_preserving_actual_year_level_and_null_section(): void
    {
        $ay1 = AcademicYear::create(['label' => '2025-2026', 'is_current' => false]);
        $ay2 = AcademicYear::create(['label' => '2026-2027', 'is_current' => true]);
        $this->createFormForYearLevel($ay2, '3rd', 'cat_3rd');

        $student = User::factory()->create([
            'role' => 'student',
            'year_level' => '2nd',
            'section' => '2-1',
            'confirmed_academic_year_id' => $ay1->id,
        ]);

        // Completed 2nd Year submission + an incomplete 3rd Year draft (must be ignored!)
        $completed = InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $ay1->label,
            'year_level' => '2nd',
            'started_at' => now()->subMonths(6),
            'submitted_at' => now()->subMonths(6)->addMinutes(10),
        ]);
        InventoryResponse::create([
            'inventory_submission_id' => $completed->id,
            'category' => 'cat_2nd',
            'item_number' => 1,
            'response_value' => 'Keep me intact',
        ]);

        $incompleteDraft = InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => '2025-2026-draft',
            'year_level' => '3rd',
            'started_at' => now()->subDays(5),
            'submitted_at' => null,
        ]);

        // Irregular student enters 2nd Year (no section required)
        $this->actingAs($student)
            ->post(route('student.section-confirmation.store'), [
                'is_irregular' => '1',
                'year_level' => '2nd',
            ])
            ->assertRedirect(route('dashboard'));

        $student->refresh();
        $this->assertSame('2nd', $student->year_level);
        $this->assertNull($student->section);
        $this->assertTrue($student->is_irregular);
        $this->assertSame('3rd', $student->inventory_year_level);

        // Profile shows actual academic year level (2nd + Irregular), while Inventory opens 3rd Year form
        $this->actingAs($student)->get('/profile')->assertOk()->assertSee('2nd (Irregular)');
        $this->actingAs($student)->get('/inventory')->assertOk()->assertSee('3rd Year Inventory');

        // Previous completed response & incomplete draft remain untouched
        $this->assertDatabaseHas('inventory_responses', ['response_value' => 'Keep me intact']);
        $this->assertDatabaseHas('inventory_submissions', ['id' => $incompleteDraft->id]);
    }

    public function test_irregular_student_without_completed_history_falls_back_to_entered_year_level(): void
    {
        $ay1 = AcademicYear::create(['label' => '2025-2026', 'is_current' => false]);
        $ay2 = AcademicYear::create(['label' => '2026-2027', 'is_current' => true]);
        $this->createFormForYearLevel($ay2, '2nd', 'cat_2nd');

        $student = User::factory()->create([
            'role' => 'student',
            'year_level' => '1st',
            'section' => '1-1',
            'confirmed_academic_year_id' => $ay1->id,
        ]);

        // Incomplete submission should NOT count as completed history
        InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $ay1->label,
            'year_level' => '2nd',
            'started_at' => now()->subMonth(),
            'submitted_at' => null,
        ]);

        $this->actingAs($student)
            ->post(route('student.section-confirmation.store'), [
                'is_irregular' => '1',
                'year_level' => '2nd',
            ])
            ->assertRedirect(route('dashboard'));

        $student->refresh();
        $this->assertSame('2nd', $student->year_level);
        $this->assertNull($student->section);
        $this->assertTrue($student->is_irregular);
        $this->assertSame('2nd', $student->inventory_year_level);
    }

    public function test_irregular_student_gets_clear_error_when_no_higher_or_configured_form_exists(): void
    {
        $ay1 = AcademicYear::create(['label' => '2025-2026', 'is_current' => false]);
        $ay2 = AcademicYear::create(['label' => '2026-2027', 'is_current' => true]);

        $student = User::factory()->create([
            'role' => 'student',
            'year_level' => '4th',
            'section' => '4-1',
            'confirmed_academic_year_id' => $ay1->id,
        ]);

        InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $ay1->label,
            'year_level' => '4th',
            'started_at' => now()->subMonths(3),
            'submitted_at' => now()->subMonths(3)->addMinutes(5),
        ]);

        $this->actingAs($student)
            ->post(route('student.section-confirmation.store'), [
                'is_irregular' => '1',
                'year_level' => '4th',
            ])
            ->assertSessionHasErrors('is_irregular');

        // Confirmation must NOT be marked complete
        $this->assertSame($ay1->id, $student->fresh()->confirmed_academic_year_id);
    }

    public function test_regular_student_rejects_invalid_year_section_formats(): void
    {
        $ay = AcademicYear::create(['label' => '2026-2027', 'is_current' => true]);
        $student = User::factory()->create([
            'role' => 'student',
            'year_level' => '1st',
            'section' => '1-1',
            'needs_section_confirmation' => true,
            'confirmed_academic_year_id' => null,
        ]);

        foreach (['2', '2nd', '5-1', '2-abc', 'abc-1', '2-1-1'] as $invalid) {
            $this->actingAs($student)
                ->post(route('student.section-confirmation.store'), [
                    'is_irregular' => '0',
                    'year_section' => $invalid,
                ])
                ->assertSessionHasErrors('year_section');
        }

        $this->assertNull($student->fresh()->confirmed_academic_year_id);
    }

    public function test_existing_irregular_student_can_change_to_regular_on_new_academic_year_confirmation(): void
    {
        $ay1 = AcademicYear::create(['label' => '2025-2026', 'is_current' => false]);
        $ay2 = AcademicYear::create(['label' => '2026-2027', 'is_current' => true]);
        $this->createFormForYearLevel($ay2, '3rd', 'cat_3rd');

        $student = User::factory()->create([
            'role' => 'student',
            'year_level' => '2nd',
            'section' => null,
            'is_irregular' => true,
            'inventory_year_level' => '2nd',
            'needs_section_confirmation' => true,
            'confirmed_academic_year_id' => $ay1->id,
        ]);

        $this->actingAs($student)
            ->post(route('student.section-confirmation.store'), [
                'is_irregular' => '0',
                'year_section' => '3-1',
            ])
            ->assertRedirect(route('dashboard'));

        $student->refresh();
        $this->assertFalse($student->is_irregular);
        $this->assertSame('3rd', $student->year_level);
        $this->assertSame('3-1', $student->section);
        $this->assertSame('3rd', $student->inventory_year_level);
        $this->assertSame($ay2->id, $student->confirmed_academic_year_id);
        $this->assertFalse($student->needs_section_confirmation);
    }

    public function test_missing_required_categories_prevent_irregular_confirmation_without_updating_fields(): void
    {
        $ay1 = AcademicYear::create(['label' => '2025-2026', 'is_current' => false]);
        $ay2 = AcademicYear::create(['label' => '2026-2027', 'is_current' => true]);
        // Only 2nd year configured in ay2; 3rd year is missing
        $this->createFormForYearLevel($ay2, '2nd', 'cat_2nd');

        $student = User::factory()->create([
            'role' => 'student',
            'year_level' => '2nd',
            'section' => '2-1',
            'is_irregular' => false,
            'inventory_year_level' => '2nd',
            'needs_section_confirmation' => true,
            'confirmed_academic_year_id' => $ay1->id,
        ]);

        InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $ay1->label,
            'year_level' => '2nd',
            'started_at' => now()->subMonths(6),
            'submitted_at' => now()->subMonths(6)->addMinutes(10),
        ]);

        $this->actingAs($student)
            ->post(route('student.section-confirmation.store'), [
                'is_irregular' => '1',
                'year_level' => '2nd',
            ])
            ->assertSessionHasErrors('is_irregular');

        $student->refresh();
        $this->assertTrue($student->needs_section_confirmation);
        $this->assertSame($ay1->id, $student->confirmed_academic_year_id);
        $this->assertFalse($student->is_irregular);
        $this->assertSame('2-1', $student->section);
        $this->assertSame('2nd', $student->inventory_year_level);
    }

    public function test_irregular_student_duplicate_confirmation_cannot_overwrite_completed_confirmation(): void
    {
        $ay1 = AcademicYear::create(['label' => '2025-2026', 'is_current' => false]);
        $ay2 = AcademicYear::create(['label' => '2026-2027', 'is_current' => true]);
        $this->createFormForYearLevel($ay2, '3rd', 'cat_3rd');
        $this->createFormForYearLevel($ay2, '4th', 'cat_4th');

        $student = User::factory()->create([
            'role' => 'student',
            'year_level' => '2nd',
            'section' => '2-1',
            'is_irregular' => false,
            'inventory_year_level' => '2nd',
            'needs_section_confirmation' => true,
            'confirmed_academic_year_id' => $ay1->id,
        ]);

        InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $ay1->label,
            'year_level' => '2nd',
            'started_at' => now()->subMonths(6),
            'submitted_at' => now()->subMonths(6)->addMinutes(10),
        ]);

        $this->actingAs($student)
            ->post(route('student.section-confirmation.store'), [
                'is_irregular' => '1',
                'year_level' => '2nd',
            ])
            ->assertRedirect(route('dashboard'));

        $student->refresh();
        $this->assertSame('2nd', $student->year_level);
        $this->assertNull($student->section);
        $this->assertTrue($student->is_irregular);
        $this->assertSame('3rd', $student->inventory_year_level);
        $this->assertSame($ay2->id, $student->confirmed_academic_year_id);

        // Second submission attempt must not overwrite with Regular or 4th Year
        $this->actingAs($student)
            ->post(route('student.section-confirmation.store'), [
                'is_irregular' => '0',
                'year_section' => '4-1',
            ])
            ->assertRedirect(route('dashboard'));

        $student->refresh();
        $this->assertSame('2nd', $student->year_level);
        $this->assertNull($student->section);
        $this->assertTrue($student->is_irregular);
        $this->assertSame('3rd', $student->inventory_year_level);
    }

    public function test_review_step_computes_server_assigned_year_without_saving_and_rejects_invalid_or_spoofed_assignments(): void
    {
        $ay1 = AcademicYear::create(['label' => '2025-2026', 'is_current' => false]);
        $ay2 = AcademicYear::create(['label' => '2026-2027', 'is_current' => true]);
        $this->createFormForYearLevel($ay2, '3rd', 'cat_3rd');

        $student = User::factory()->create([
            'role' => 'student',
            'year_level' => '2nd',
            'section' => '2-1',
            'is_irregular' => false,
            'inventory_year_level' => '2nd',
            'needs_section_confirmation' => true,
            'confirmed_academic_year_id' => $ay1->id,
        ]);

        InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $ay1->label,
            'year_level' => '2nd',
            'started_at' => now()->subMonths(6),
            'submitted_at' => now()->subMonths(6)->addMinutes(10),
        ]);

        // Confirmation page renders review modal controls and warning
        $this->actingAs($student)
            ->get(route('student.section-confirmation.show'))
            ->assertOk()
            ->assertSee('Review Details')
            ->assertSee('Go Back and Edit')
            ->assertSee('Confirm Details')
            ->assertSee('cannot be changed through this confirmation page');

        // Review endpoint ignores spoofed inventory_year_level and does NOT persist to DB
        $reviewResp = $this->actingAs($student)->postJson(route('student.section-confirmation.review'), [
            'is_irregular' => '1',
            'year_level' => '2nd',
            'inventory_year_level' => '1st',
        ]);

        $reviewResp->assertOk()->assertJson([
            'valid' => true,
            'summary' => [
                'academic_year' => '2026-2027',
                'is_irregular' => true,
                'classification' => 'Irregular',
                'actual_year_level' => '2nd',
                'actual_year_label' => '2nd Year',
                'section' => null,
                'section_display' => 'No fixed section',
                'assigned_inventory_year_level' => '3rd',
                'assigned_inventory_year_label' => '3rd Year Form',
            ],
        ]);

        // Database must remain unchanged until final Confirm Details submission
        $student->refresh();
        $this->assertTrue($student->needs_section_confirmation);
        $this->assertSame($ay1->id, $student->confirmed_academic_year_id);
        $this->assertFalse($student->is_irregular);
        $this->assertSame('2-1', $student->section);

        // Missing category for regular 1st year or 4th year irregular rejects in review too
        $this->actingAs($student)->postJson(route('student.section-confirmation.review'), [
            'is_irregular' => '0',
            'year_section' => 'invalid',
        ])->assertStatus(422);
    }
}
