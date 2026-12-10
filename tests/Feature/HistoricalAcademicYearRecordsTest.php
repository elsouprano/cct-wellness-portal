<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Department;
use App\Models\InventoryResponse;
use App\Models\InventoryScore;
use App\Models\InventorySubmission;
use App\Models\Program;
use App\Models\StudentInformationSheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HistoricalAcademicYearRecordsTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_admin_and_counselor_can_view_archived_year_records_without_restoring_and_unauthorized_are_blocked(): void
    {
        $deptA = Department::create(['name' => 'SOC', 'code' => 'SOC']);
        $deptB = Department::create(['name' => 'SBM', 'code' => 'SBM']);
        $progA = Program::create(['department_id' => $deptA->id, 'name' => 'BSIT', 'code' => 'BSIT']);
        $progB = Program::create(['department_id' => $deptB->id, 'name' => 'BSBA', 'code' => 'BSBA']);

        $archivedAy = AcademicYear::create([
            'label' => '2024-2025',
            'is_current' => false,
            'archived_at' => now()->subMonths(3),
        ]);
        $activeAy = AcademicYear::create([
            'label' => '2026-2027',
            'is_current' => true,
        ]);

        $admin = User::factory()->create(['role' => 'system_admin', 'is_active' => true]);
        $counselorA = User::factory()->create([
            'role' => 'guidance_counselor',
            'department_id' => $deptA->id,
            'is_active' => true,
        ]);
        $counselorA->assignedDepartments()->sync([$deptA->id]);

        $studentA = User::factory()->create([
            'role' => 'student',
            'first_name' => 'Alice',
            'last_name' => 'Reyes',
            'program_id' => $progA->id,
            'program' => 'BSIT',
            'year_level' => '3rd',
            'section' => null,
            'is_irregular' => true,
            'needs_section_confirmation' => false,
            'confirmed_academic_year_id' => $activeAy->id,
        ]);

        $studentB = User::factory()->create([
            'role' => 'student',
            'first_name' => 'Bob',
            'last_name' => 'Cruz',
            'program_id' => $progB->id,
            'program' => 'BSBA',
            'year_level' => '2nd',
            'section' => '2-1',
            'is_irregular' => false,
        ]);

        $subA = InventorySubmission::create([
            'user_id' => $studentA->id,
            'academic_year' => $archivedAy->label,
            'year_level' => '1st',
            'started_at' => now()->subYear(),
            'submitted_at' => now()->subYear()->addMinutes(10),
        ]);
        InventoryResponse::create([
            'inventory_submission_id' => $subA->id,
            'category' => 'DASS21',
            'item_number' => 1,
            'response_value' => '2',
        ]);
        InventoryScore::create([
            'inventory_submission_id' => $subA->id,
            'category_name' => 'DASS21',
            'subscale_name' => 'Anxiety',
            'raw_score' => 6,
            'scaled_score' => 12,
            'severity_label' => 'Moderate',
        ]);
        StudentInformationSheet::create([
            'user_id' => $studentA->id,
            'academic_year' => $archivedAy->label,
            'data' => ['nickname' => 'Ali'],
            'completed_at' => now()->subYear(),
        ]);

        $subB = InventorySubmission::create([
            'user_id' => $studentB->id,
            'academic_year' => $archivedAy->label,
            'year_level' => '1st',
            'started_at' => now()->subYear(),
            'submitted_at' => now()->subYear()->addMinutes(10),
        ]);

        // Submission in active year for another student must NOT appear in 2024-2025 records
        $studentActiveOnly = User::factory()->create([
            'role' => 'student',
            'first_name' => 'Charlie',
            'last_name' => 'Diaz',
            'program_id' => $progA->id,
            'program' => 'BSIT',
            'year_level' => '2nd',
        ]);
        InventorySubmission::create([
            'user_id' => $studentActiveOnly->id,
            'academic_year' => $activeAy->label,
            'year_level' => '2nd',
            'started_at' => now()->subHour(),
            'submitted_at' => now(),
        ]);

        // Institution archived view shows View Records link beside archived year
        $this->actingAs($admin)
            ->get(route('institution.index', ['archived' => 1]))
            ->assertOk()
            ->assertSee('View Records')
            ->assertSee(route('institution.academic-years.records', $archivedAy->id));

        // Admin views historical list & filters
        $this->actingAs($admin)
            ->get(route('institution.academic-years.records', $archivedAy->id))
            ->assertOk()
            ->assertSee('Read-Only Archive View')
            ->assertSee('Reyes, Alice')
            ->assertSee('Cruz, Bob')
            ->assertDontSee('Diaz, Charlie');

        $this->actingAs($admin)
            ->get(route('institution.academic-years.records', [
                'academic_year' => $archivedAy->id,
                'classification' => 'irregular',
            ]))
            ->assertOk()
            ->assertSee('Reyes, Alice')
            ->assertDontSee('Cruz, Bob');

        // Admin opens individual historical submission (responses, scores, SIS)
        $this->actingAs($admin)
            ->get(route('institution.academic-years.records.show', [$archivedAy->id, $subA->id]))
            ->assertOk()
            ->assertSee('Read-Only Historical Record')
            ->assertSee('1st Year Form')
            ->assertSee('Moderate')
            ->assertSee('Ali');

        // Counselor A sees studentA, cannot see or open studentB
        $this->actingAs($counselorA)
            ->get(route('institution.academic-years.records', $archivedAy->id))
            ->assertOk()
            ->assertSee('Reyes, Alice')
            ->assertDontSee('Cruz, Bob');
        $this->actingAs($counselorA)
            ->get(route('institution.academic-years.records.show', [$archivedAy->id, $subB->id]))
            ->assertNotFound();

        // Student gets 403
        $this->actingAs($studentA)
            ->get(route('institution.academic-years.records', $archivedAy->id))
            ->assertStatus(403);

        // Archived year was NOT restored or activated; student flags & active year untouched
        $this->assertNotNull($archivedAy->fresh()->archived_at);
        $this->assertFalse((bool) $archivedAy->fresh()->is_current);
        $this->assertTrue((bool) $activeAy->fresh()->is_current);
        $this->assertFalse((bool) $studentA->fresh()->needs_section_confirmation);
        $this->assertSame($activeAy->id, $studentA->fresh()->confirmed_academic_year_id);
        $this->assertSame('3rd', $studentA->fresh()->year_level);

        // Historical responses & scores remain unchanged and no qualityAssessment was auto-created
        $this->assertDatabaseHas('inventory_responses', ['inventory_submission_id' => $subA->id, 'response_value' => '2']);
        $this->assertDatabaseHas('inventory_scores', ['inventory_submission_id' => $subA->id, 'raw_score' => 6]);
        $this->assertNull($subA->fresh()->qualityAssessment);

        // Read-only enforcement: mutating methods are not permitted on historical routes
        $this->actingAs($admin)
            ->delete(route('institution.academic-years.records.show', [$archivedAy->id, $subA->id]))
            ->assertStatus(405);
        $this->actingAs($admin)
            ->put(route('institution.academic-years.records.show', [$archivedAy->id, $subA->id]))
            ->assertStatus(405);
    }

    public function test_restoring_archived_year_preserves_submissions_and_confirmations_and_legacy_null_fields_render_safely(): void
    {
        $archivedAy = AcademicYear::create([
            'label' => '2023-2024',
            'is_current' => false,
            'archived_at' => now()->subYear(),
        ]);
        $activeAy = AcademicYear::create([
            'label' => '2026-2027',
            'is_current' => true,
        ]);

        $admin = User::factory()->create(['role' => 'system_admin', 'is_active' => true]);

        $student = User::factory()->create([
            'role' => 'student',
            'year_level' => '3rd',
            'section' => '3-1',
            'is_irregular' => false,
            'needs_section_confirmation' => false,
            'confirmed_academic_year_id' => $activeAy->id,
        ]);

        // Legacy submission with NULL year_level, no scores, no SIS, no quality assessment
        $legacySub = InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $archivedAy->label,
            'year_level' => null,
            'started_at' => now()->subYears(2),
            'submitted_at' => now()->subYears(2)->addMinutes(5),
        ]);

        // Viewing legacy record does not fail or fabricate values
        $this->actingAs($admin)
            ->get(route('institution.academic-years.records', $archivedAy->id))
            ->assertOk()
            ->assertSee('Not recorded (Legacy)');

        $this->actingAs($admin)
            ->get(route('institution.academic-years.records.show', [$archivedAy->id, $legacySub->id]))
            ->assertOk()
            ->assertSee('Not recorded (Legacy)')
            ->assertSee('No stored scores recorded');

        // Restoring archived academic year must not duplicate submissions or reset student confirmations
        $this->actingAs($admin)
            ->patch(route('institution.academic-years.restore', $archivedAy->id))
            ->assertRedirect(route('institution.index', ['archived' => 1]));

        $this->assertNull($archivedAy->fresh()->archived_at);
        $this->assertFalse((bool) $archivedAy->fresh()->is_current);
        $this->assertSame(1, InventorySubmission::where('user_id', $student->id)->where('academic_year', $archivedAy->label)->count());
        $this->assertFalse((bool) $student->fresh()->needs_section_confirmation);
        $this->assertSame($activeAy->id, $student->fresh()->confirmed_academic_year_id);
        $this->assertSame('3rd', $student->fresh()->year_level);
        $this->assertSame('3-1', $student->fresh()->section);
    }
}
