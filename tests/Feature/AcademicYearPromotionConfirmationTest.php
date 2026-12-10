<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Department;
use App\Models\Program;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcademicYearPromotionConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private AcademicYear $activeYear;
    private AcademicYear $futureYear;
    private AcademicYear $pastYear;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => 'system_admin',
            'email_verified_at' => now(),
        ]);

        $this->pastYear = AcademicYear::create([
            'label' => '2024-2025',
            'is_current' => false,
        ]);

        $this->activeYear = AcademicYear::create([
            'label' => '2025-2026',
            'is_current' => true,
        ]);

        $this->futureYear = AcademicYear::create([
            'label' => '2026-2027',
            'is_current' => false,
        ]);
    }

    public function test_setting_active_academic_year_fails_without_confirmed_parameter(): void
    {
        $response = $this->actingAs($this->admin)
            ->patch(route('institution.academic-years.set-current', $this->futureYear->id), [
                'confirm_password' => 'password',
            ]);

        $response->assertSessionHasErrors('confirmed');
        $this->assertTrue($this->activeYear->fresh()->is_current);
        $this->assertFalse($this->futureYear->fresh()->is_current);
    }

    public function test_setting_active_academic_year_succeeds_with_confirmed_and_promotes_properly(): void
    {
        $dept = Department::create(['name' => 'School of Computer Studies']);
        $prog = Program::create(['name' => 'BSIT', 'code' => 'BSIT', 'department_id' => $dept->id]);

        $student1st = User::factory()->create([
            'role' => 'student',
            'program_id' => $prog->id,
            'year_level' => '1st',
            'section' => '1-A',
            'is_active' => true,
        ]);

        $student3rd = User::factory()->create([
            'role' => 'student',
            'program_id' => $prog->id,
            'year_level' => '3rd',
            'section' => '3-B',
            'is_active' => true,
        ]);

        $student4th = User::factory()->create([
            'role' => 'student',
            'program_id' => $prog->id,
            'year_level' => '4th',
            'section' => '4-A',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin)
            ->patch(route('institution.academic-years.set-current', $this->futureYear->id), [
                'confirmed' => '1',
                'confirm_password' => 'password',
            ]);

        $response->assertRedirect(route('institution.index'));
        $response->assertSessionHas('status');

        $this->assertFalse($this->activeYear->fresh()->is_current);
        $this->assertTrue($this->futureYear->fresh()->is_current);

        // Year levels and sections are preserved; students are flagged for confirmation on next login
        $this->assertEquals('1st', $student1st->fresh()->year_level);
        $this->assertEquals('1-A', $student1st->fresh()->section);
        $this->assertTrue((bool) $student1st->fresh()->needs_section_confirmation);

        $this->assertEquals('3rd', $student3rd->fresh()->year_level);
        $this->assertEquals('3-B', $student3rd->fresh()->section);
        $this->assertTrue((bool) $student3rd->fresh()->needs_section_confirmation);

        $this->assertEquals('4th', $student4th->fresh()->year_level);
        $this->assertEquals('4-A', $student4th->fresh()->section);
        $this->assertTrue((bool) $student4th->fresh()->needs_section_confirmation);
    }

    public function test_cannot_set_past_academic_year_active_even_with_confirmation(): void
    {
        $response = $this->actingAs($this->admin)
            ->patch(route('institution.academic-years.set-current', $this->pastYear->id), [
                'confirmed' => '1',
                'confirm_password' => 'password',
            ]);

        $response->assertSessionHasErrors('error');
        $this->assertTrue($this->activeYear->fresh()->is_current);
        $this->assertFalse($this->pastYear->fresh()->is_current);
    }

    public function test_institution_page_displays_live_student_counts_and_notes(): void
    {
        User::factory()->create([
            'role' => 'student',
            'year_level' => '1st',
            'is_active' => true,
        ]);
        User::factory()->create([
            'role' => 'student',
            'year_level' => '2nd',
            'is_active' => true,
        ]);
        User::factory()->create([
            'role' => 'student',
            'year_level' => '4th',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin)->get(route('institution.index'));
        $response->assertStatus(200);

        $response->assertSee('Existing student year levels, sections, and irregular status will be preserved.');
        $response->assertDontSee('All active students will move up one year level');
        $response->assertSee('No student changes until this year is set active.');
    }
}

