<?php

namespace Tests\Feature\Auth;

use App\Models\AcademicYear;
use App\Models\AssessmentSchedule;
use App\Models\Department;
use App\Models\Program;
use App\Models\QuestionCategory;
use App\Models\QuestionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class IrregularRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function createProgram(): Program
    {
        $dept = Department::create([
            'name' => 'School of Computing',
            'code' => 'SOC',
        ]);

        return Program::create([
            'department_id' => $dept->id,
            'name' => 'BS Information Technology',
            'code' => 'BSIT',
        ]);
    }

    private function createInventoryForYearLevel(AcademicYear $ay, Program $program, string $yearLevel): void
    {
        $cat = QuestionCategory::create([
            'academic_year_id' => $ay->id,
            'year_level' => $yearLevel,
            'name' => "cat_{$yearLevel}",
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
            'prompt' => 'Sample question',
            'input_type' => 'text',
            'is_required' => true,
        ]);
        AssessmentSchedule::create([
            'academic_year_id' => $ay->id,
            'year_level' => $yearLevel,
            'program_id' => $program->id,
            'open_date' => now()->subDay()->toDateString(),
            'open_time' => '00:00',
            'close_date' => now()->addDay()->toDateString(),
            'close_time' => '23:59',
        ]);
    }

    private function basePayload(Program $program, array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Maria',
            'middle_initial' => 'S',
            'last_name' => 'Santos',
            'birthdate' => '2004-03-15',
            'gender' => 'Female',
            'program_id' => $program->id,
            'is_irregular' => '0',
            'year_level' => '1st',
            'section' => '1-1',
            'contact_number' => '09171234567',
            'address_line1' => '123 Main St',
            'city' => 'Tagaytay City',
            'province' => 'Cavite',
            'student_id' => '2025001001',
            'email' => 'maria.santos@citycollegeoftagaytay.edu.ph',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ], $overrides);
    }

    public function test_registration_form_renders_regular_and_irregular_options(): void
    {
        $response = $this->get('/register');

        $response->assertOk();
        $response->assertSee('Regular');
        $response->assertSee('Irregular');
        $response->assertSee('confirm your actual year level');
    }

    public function test_regular_student_registration_follows_existing_flow_without_extra_confirmation(): void
    {
        $ay = AcademicYear::create(['label' => '2026-2027', 'is_current' => true]);
        $program = $this->createProgram();

        $response = $this->post('/register', $this->basePayload($program, [
            'is_irregular' => '0',
            'year_level' => '1st',
            'section' => '1-1',
        ]));

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'maria.santos@citycollegeoftagaytay.edu.ph')->firstOrFail();
        $this->assertSame('1st', $user->year_level);
        $this->assertSame('1-1', $user->section);
        $this->assertFalse($user->is_irregular);
        $this->assertSame('1st', $user->inventory_year_level);
        $this->assertSame($ay->id, $user->confirmed_academic_year_id);
        $this->assertFalse($user->needs_section_confirmation);
        $this->assertTrue((bool) $user->year_level_confirmed);

        // Email verification -> dashboard directly
        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('verification.notice'));
        $user->markEmailAsVerified();
        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    public function test_irregular_student_registers_without_year_or_section_verifies_email_and_is_prompted_before_dashboard_or_inventory(): void
    {
        $ay = AcademicYear::create(['label' => '2026-2027', 'is_current' => true]);
        $program = $this->createProgram();
        $this->createInventoryForYearLevel($ay, $program, '3rd');

        // 1. Register as Irregular (Transferee) without year_level or section
        $response = $this->post('/register', $this->basePayload($program, [
            'is_irregular' => '1',
            'year_level' => null,
            'section' => '',
        ]));

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'maria.santos@citycollegeoftagaytay.edu.ph')->firstOrFail();
        $this->assertNull($user->year_level);
        $this->assertNull($user->section);
        $this->assertTrue($user->is_irregular);
        $this->assertNull($user->inventory_year_level);
        $this->assertNull($user->confirmed_academic_year_id);
        $this->assertTrue($user->needs_section_confirmation);
        $this->assertFalse((bool) $user->year_level_confirmed);

        // 2. Before email verification: redirected to verification.notice (not confirm-section)
        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('verification.notice'));

        // 3. Verify email using signed verification URL
        $verifyUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]
        );
        $this->actingAs($user)->get($verifyUrl)->assertRedirect('/dashboard');

        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());

        // 4. After email verification: blocked from dashboard & inventory until confirmation completes
        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('student.section-confirmation.show'));
        $this->actingAs($user)->get('/inventory')->assertRedirect(route('student.section-confirmation.show'));

        $this->actingAs($user)
            ->get(route('student.section-confirmation.show'))
            ->assertOk()
            ->assertSee('Update Your Academic Information')
            ->assertSee('Review Details')
            ->assertSee('Go Back and Edit')
            ->assertSee('Confirm Details');

        // 4b. Review step previews server-computed values without saving DB changes
        $this->actingAs($user)
            ->postJson(route('student.section-confirmation.review'), [
                'is_irregular' => '1',
                'year_level' => '3rd',
            ])
            ->assertOk()
            ->assertJson([
                'valid' => true,
                'summary' => [
                    'classification' => 'Irregular',
                    'actual_year_level' => '3rd',
                    'section_display' => 'No fixed section',
                    'assigned_inventory_year_level' => '3rd',
                ],
            ]);

        $this->assertTrue($user->fresh()->needs_section_confirmation);
        $this->assertNull($user->fresh()->year_level);

        // 5. Submit actual year level (3rd Year) on final confirmation
        $this->actingAs($user)
            ->post(route('student.section-confirmation.store'), [
                'is_irregular' => '1',
                'year_level' => '3rd',
            ])
            ->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertSame('3rd', $user->year_level);
        $this->assertNull($user->section);
        $this->assertTrue($user->is_irregular);
        $this->assertSame('3rd', $user->inventory_year_level);
        $this->assertSame($ay->id, $user->confirmed_academic_year_id);
        $this->assertFalse($user->needs_section_confirmation);
        $this->assertTrue((bool) $user->year_level_confirmed);

        // 6. Can now access dashboard & 3rd Year inventory without re-prompting
        $this->actingAs($user)->get('/dashboard')->assertOk();
        $this->actingAs($user)->get('/inventory')->assertOk()->assertSee('3rd Year Inventory');
    }

    public function test_existing_and_newly_confirmed_students_still_receive_confirmation_when_new_academic_year_is_activated(): void
    {
        $ay1 = AcademicYear::create(['label' => '2025-2026', 'is_current' => true]);
        $ay2 = AcademicYear::create(['label' => '2026-2027', 'is_current' => false]);
        $program = $this->createProgram();

        $admin = User::factory()->create(['role' => 'system_admin', 'is_active' => true]);
        $existingStudent = User::factory()->create([
            'role' => 'student',
            'year_level' => '1st',
            'section' => '1-1',
            'is_active' => true,
            'needs_section_confirmation' => false,
            'confirmed_academic_year_id' => $ay1->id,
        ]);

        // Register regular student during ay1
        $this->post('/register', $this->basePayload($program, [
            'is_irregular' => '0',
            'year_level' => '1st',
            'section' => '1-1',
        ]))->assertRedirect(route('dashboard', absolute: false));

        $newStudent = User::where('email', 'maria.santos@citycollegeoftagaytay.edu.ph')->firstOrFail();
        $newStudent->markEmailAsVerified();

        $this->actingAs($existingStudent)->get('/dashboard')->assertOk();
        $this->actingAs($newStudent)->get('/dashboard')->assertOk();

        // System Admin activates ay2 -> both existing & new students are prompted
        $this->actingAs($admin)
            ->patch(route('institution.academic-years.set-current', $ay2->id), [
                'confirmed' => '1',
                'confirm_password' => 'password',
            ])
            ->assertRedirect(route('institution.index'));

        $this->actingAs($existingStudent->fresh())->get('/dashboard')->assertRedirect(route('student.section-confirmation.show'));
        $this->actingAs($newStudent->fresh())->get('/dashboard')->assertRedirect(route('student.section-confirmation.show'));
    }

    public function test_regular_student_still_requires_section_and_rejects_invalid_format(): void
    {
        AcademicYear::create(['label' => '2026-2027', 'is_current' => true]);
        $program = $this->createProgram();

        $missingSection = $this->post('/register', $this->basePayload($program, [
            'is_irregular' => '0',
            'section' => '',
        ]));
        $missingSection->assertSessionHasErrors('section');

        $invalidSection = $this->post('/register', $this->basePayload($program, [
            'is_irregular' => '0',
            'section' => '2-1',
        ]));
        $invalidSection->assertSessionHasErrors('section');
    }
}
