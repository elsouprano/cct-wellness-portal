<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcademicYearValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_institution_page_renders_academic_year_input_constraints(): void
    {
        $admin = User::factory()->create(['role' => 'system_admin']);

        $response = $this->actingAs($admin)->get(route('institution.index'));

        $response->assertOk();
        $response->assertSee('pattern="[0-9]{4}-[0-9]{4}"', false);
        $response->assertSee('maxlength="9"', false);
        $response->assertSee('academicYearField(', false);
    }

    public function test_valid_academic_year_formats_are_accepted_on_create_and_update(): void
    {
        $admin = User::factory()->create(['role' => 'system_admin']);

        $this->actingAs($admin)
            ->post(route('institution.academic-years.store'), ['label' => '2026-2027'])
            ->assertRedirect(route('institution.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('academic_years', ['label' => '2026-2027']);

        $year = AcademicYear::where('label', '2026-2027')->firstOrFail();

        $this->actingAs($admin)
            ->put(route('institution.academic-years.update', $year), ['label' => '2027-2028'])
            ->assertRedirect(route('institution.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('academic_years', ['id' => $year->id, 'label' => '2027-2028']);
    }

    public function test_invalid_academic_year_formats_are_rejected_on_create_and_update(): void
    {
        $admin = User::factory()->create(['role' => 'system_admin']);
        $editableYear = AcademicYear::create(['label' => '2029-2030', 'is_current' => false]);

        $invalidLabels = [
            '2026-2028',
            '2026-2026',
            'abcd-efgh',
            '2026-abc',
            '20262027',
            '2026-2027-2028',
        ];

        foreach ($invalidLabels as $invalidLabel) {
            $this->actingAs($admin)
                ->post(route('institution.academic-years.store'), ['label' => $invalidLabel])
                ->assertSessionHasErrors('label');

            $this->assertDatabaseMissing('academic_years', ['label' => $invalidLabel]);

            $this->actingAs($admin)
                ->put(route('institution.academic-years.update', $editableYear), ['label' => $invalidLabel])
                ->assertSessionHasErrors('label');

            $this->assertSame('2029-2030', $editableYear->fresh()->label);
        }
    }
}
