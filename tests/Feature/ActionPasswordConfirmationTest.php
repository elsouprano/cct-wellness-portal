<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\Department;
use App\Models\FlagSetting;
use App\Models\InventorySubmission;
use App\Models\Program;
use App\Models\QuestionCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ActionPasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_correct_password_permits_authorized_system_admin_and_counselor_actions(): void
    {
        $dept = Department::create(['name' => 'SOC', 'code' => 'SOC']);
        $program = Program::create(['department_id' => $dept->id, 'name' => 'BSIT', 'code' => 'BSIT']);

        $admin = User::factory()->create([
            'role' => 'system_admin',
            'password' => Hash::make('AdminSecret123!'),
            'is_active' => true,
        ]);

        $counselor = User::factory()->create([
            'role' => 'guidance_counselor',
            'department_id' => $dept->id,
            'password' => Hash::make('CounselorSecret123!'),
            'is_active' => true,
        ]);
        $counselor->assignedDepartments()->sync([$dept->id]);

        $student = User::factory()->create([
            'role' => 'student',
            'program_id' => $program->id,
            'program' => 'BSIT',
            'year_level' => '1st',
            'section' => '1-1',
            'is_active' => true,
        ]);

        // 1. Admin can deactivate counselor with correct password
        $this->actingAs($admin)
            ->patch(route('manage.accounts.toggle-status', $counselor), [
                'confirm_password' => 'AdminSecret123!',
            ])
            ->assertRedirect(route('manage.accounts.index'));
        $this->assertFalse((bool) $counselor->fresh()->is_active);

        // Reactivate counselor for counselor-level tests
        $this->actingAs($admin)
            ->patch(route('manage.accounts.toggle-status', $counselor), [
                'confirm_password' => 'AdminSecret123!',
            ])
            ->assertRedirect(route('manage.accounts.index'));
        $this->assertTrue((bool) $counselor->fresh()->is_active);

        // 2. Admin can archive student with correct password
        $this->actingAs($admin)
            ->patch(route('staff.students.archive', $student), [
                'confirm_password' => 'AdminSecret123!',
            ])
            ->assertRedirect();
        $this->assertFalse((bool) $student->fresh()->is_active);

        // 3. Counselor can export student inventory PDF using single-use action-scoped token
        $ay = AcademicYear::create(['label' => '2026-2027', 'is_current' => true]);
        $submission = InventorySubmission::create([
            'user_id' => $student->id,
            'academic_year' => $ay->label,
            'year_level' => '1st',
            'started_at' => now()->subMinutes(5),
            'submitted_at' => now(),
        ]);

        $tokenResp = $this->actingAs($counselor)->postJson(route('action-password-confirm.store'), [
            'password' => 'CounselorSecret123!',
            'action_key' => 'inventory.export_pdf',
        ]);
        $tokenResp->assertOk()->assertJson(['verified' => true]);
        $token = $tokenResp->json('confirm_token');

        $this->actingAs($counselor)
            ->get(route('staff.inventory.export', ['submission' => $submission->id, 'confirm_token' => $token]))
            ->assertOk();

        // 4. Counselor can delete draft announcement with correct password
        $draft = Announcement::create([
            'user_id' => $counselor->id,
            'title' => 'Draft Notice',
            'body' => 'Body',
            'published_at' => null,
        ]);

        $this->actingAs($counselor)
            ->delete(route('announcements.destroy', $draft), [
                'confirm_password' => 'CounselorSecret123!',
            ])
            ->assertRedirect(route('announcements.index'));
        $this->assertDatabaseMissing('announcements', ['id' => $draft->id]);
    }

    public function test_incorrect_or_missing_password_blocks_sensitive_actions(): void
    {
        $admin = User::factory()->create([
            'role' => 'system_admin',
            'password' => Hash::make('AdminSecret123!'),
            'is_active' => true,
        ]);

        $counselor = User::factory()->create([
            'role' => 'guidance_counselor',
            'is_active' => true,
        ]);

        // Missing password
        $this->actingAs($admin)
            ->patch(route('manage.accounts.toggle-status', $counselor), [])
            ->assertSessionHasErrors('confirm_password');
        $this->assertTrue((bool) $counselor->fresh()->is_active);

        // Wrong password -> generic message
        $wrong = $this->actingAs($admin)
            ->patch(route('manage.accounts.toggle-status', $counselor), [
                'confirm_password' => 'WrongPassword!',
            ]);
        $wrong->assertSessionHasErrors('confirm_password');
        $this->assertTrue((bool) $counselor->fresh()->is_active);
    }

    public function test_unauthorized_roles_remain_blocked_even_with_their_own_correct_password(): void
    {
        $dept = Department::create(['name' => 'SOC', 'code' => 'SOC']);
        $counselor = User::factory()->create([
            'role' => 'guidance_counselor',
            'department_id' => $dept->id,
            'password' => Hash::make('CounselorSecret123!'),
            'is_active' => true,
        ]);
        $counselor->assignedDepartments()->sync([$dept->id]);

        $student = User::factory()->create([
            'role' => 'student',
            'password' => Hash::make('StudentSecret123!'),
            'is_active' => true,
        ]);

        // Counselor cannot execute admin-only actions even with valid password
        $this->actingAs($counselor)
            ->patch(route('staff.students.archive', $student), [
                'confirm_password' => 'CounselorSecret123!',
            ])
            ->assertStatus(403);
        $this->assertTrue((bool) $student->fresh()->is_active);

        $this->actingAs($counselor)
            ->post(route('flag-settings.reset'), [
                'confirm_password' => 'CounselorSecret123!',
            ])
            ->assertStatus(403);

        // Student cannot verify action password or delete announcement even with valid password
        $draft = Announcement::create([
            'user_id' => $counselor->id,
            'title' => 'Draft Notice',
            'body' => 'Body',
            'published_at' => null,
        ]);

        $this->actingAs($student)
            ->delete(route('announcements.destroy', $draft), [
                'confirm_password' => 'StudentSecret123!',
            ])
            ->assertStatus(403);
        $this->assertDatabaseHas('announcements', ['id' => $draft->id]);
    }

    public function test_confirmation_for_one_action_cannot_authorize_another_or_be_reused(): void
    {
        $admin = User::factory()->create([
            'role' => 'system_admin',
            'password' => Hash::make('AdminSecret123!'),
            'is_active' => true,
        ]);

        $counselor = User::factory()->create([
            'role' => 'guidance_counselor',
            'is_active' => true,
        ]);

        $student = User::factory()->create([
            'role' => 'student',
            'is_active' => true,
        ]);

        // Token issued for accounts.toggle_status
        $tokenResp = $this->actingAs($admin)->postJson(route('action-password-confirm.store'), [
            'password' => 'AdminSecret123!',
            'action_key' => 'accounts.toggle_status',
        ]);
        $tokenResp->assertOk();
        $token = $tokenResp->json('confirm_token');

        // Using accounts.toggle_status token on students.archive MUST fail and consume/invalidate token
        $this->actingAs($admin)
            ->patch(route('staff.students.archive', $student), [
                'confirm_token' => $token,
            ])
            ->assertSessionHasErrors('confirm_password');
        $this->assertTrue((bool) $student->fresh()->is_active);

        // Reusing a token after it was consumed on its matching action MUST fail
        $token2 = $this->actingAs($admin)->postJson(route('action-password-confirm.store'), [
            'password' => 'AdminSecret123!',
            'action_key' => 'accounts.toggle_status',
        ])->json('confirm_token');

        $this->actingAs($admin)
            ->patch(route('manage.accounts.toggle-status', $counselor), [
                'confirm_token' => $token2,
            ])
            ->assertRedirect(route('manage.accounts.index'));
        $this->assertFalse((bool) $counselor->fresh()->is_active);

        // Second request with same token2 must be rejected
        $this->actingAs($admin)
            ->patch(route('manage.accounts.toggle-status', $counselor), [
                'confirm_token' => $token2,
            ])
            ->assertSessionHasErrors('confirm_password');
        $this->assertFalse((bool) $counselor->fresh()->is_active);
    }

    public function test_repeated_incorrect_password_attempts_are_rate_limited(): void
    {
        $admin = User::factory()->create([
            'role' => 'system_admin',
            'password' => Hash::make('AdminSecret123!'),
            'is_active' => true,
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($admin)->postJson(route('action-password-confirm.store'), [
                'password' => 'WrongPassword!',
                'action_key' => 'accounts.toggle_status',
            ])->assertStatus(422);
        }

        // 6th attempt is rate-limited (429) even if password is now correct
        $this->actingAs($admin)->postJson(route('action-password-confirm.store'), [
            'password' => 'AdminSecret123!',
            'action_key' => 'accounts.toggle_status',
        ])->assertStatus(429);
    }

    public function test_normal_staff_workflows_remain_unaffected_without_password_prompts(): void
    {
        $admin = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->get('/dashboard')->assertOk();
        $this->actingAs($admin)->get(route('staff.students.index'))->assertOk();
        $this->actingAs($admin)->get(route('manage.accounts.index'))->assertOk();
        $this->actingAs($admin)->get(route('institution.index'))->assertOk();
        $this->actingAs($admin)->get(route('flag-settings.index'))->assertOk();

        // Non-activating academic year creation requires no password prompt
        AcademicYear::create(['label' => '2025-2026', 'is_current' => true]);
        $this->actingAs($admin)
            ->post(route('institution.academic-years.store'), [
                'label' => '2026-2027',
                'set_as_current' => '0',
            ])
            ->assertRedirect(route('institution.index'));
        $this->assertDatabaseHas('academic_years', ['label' => '2026-2027', 'is_current' => false]);
    }

    public function test_institution_page_renders_password_confirm_dialog_and_protects_set_active_academic_year(): void
    {
        $admin = User::factory()->create([
            'role' => 'system_admin',
            'password' => Hash::make('AdminSecret123!'),
            'is_active' => true,
        ]);

        $counselor = User::factory()->create([
            'role' => 'guidance_counselor',
            'password' => Hash::make('CounselorSecret123!'),
            'is_active' => true,
        ]);

        $ay1 = AcademicYear::create(['label' => '2025-2026', 'is_current' => true]);
        $ay2 = AcademicYear::create(['label' => '2026-2027', 'is_current' => false]);

        $page = $this->actingAs($admin)->get(route('institution.index'));
        $page->assertOk();
        $page->assertSee('actionPasswordConfirmModal');
        $page->assertSee('Verify and Continue');
        $page->assertSee('Show password');
        $page->assertSee('data-confirm-action="institution.academic_year.activate"', false);
        $page->assertSee('data-confirm-action="institution.academic_year.destroy"', false);

        // Wrong password via JSON endpoint keeps modal open (422) and leaves ay2 inactive
        $this->actingAs($admin)->postJson(route('action-password-confirm.store'), [
            'password' => 'WrongPassword!',
            'action_key' => 'institution.academic_year.activate',
        ])->assertStatus(422)->assertJsonValidationErrors('password');
        $this->assertFalse((bool) $ay2->fresh()->is_current);

        // Counselor cannot authorize or activate even with their own valid password
        $this->actingAs($counselor)
            ->patch(route('institution.academic-years.set-current', $ay2), [
                'confirmed' => '1',
                'confirm_password' => 'CounselorSecret123!',
            ])
            ->assertStatus(403);
        $this->assertFalse((bool) $ay2->fresh()->is_current);

        // Correct password issues single-use token and activates ay2 exactly once
        $token = $this->confirmActionToken($admin, 'institution.academic_year.activate', 'AdminSecret123!');
        $this->actingAs($admin)
            ->patch(route('institution.academic-years.set-current', $ay2), [
                'confirmed' => '1',
                'confirm_token' => $token,
            ])
            ->assertRedirect(route('institution.index'));

        $this->assertTrue((bool) $ay2->fresh()->is_current);
        $this->assertFalse((bool) $ay1->fresh()->is_current);

        // Reusing token fails
        $this->actingAs($admin)
            ->patch(route('institution.academic-years.set-current', $ay2), [
                'confirmed' => '1',
                'confirm_token' => $token,
            ])
            ->assertSessionHasErrors('confirm_password');
    }
}
