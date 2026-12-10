<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\InstitutionalEmail;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use App\Models\YearLevelAuditLog;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View
    {
        $departments = \App\Models\Department::notArchived()
            ->with(['programs' => fn ($q) => $q->notArchived()])
            ->orderBy('name')
            ->get();

        return view('auth.register', compact('departments'));
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $isIrregularInput = $request->input('is_irregular', '0');
        $isIrregular = $isIrregularInput === '1' || $isIrregularInput === 1 || $isIrregularInput === true;

        if (! $isIrregular && $request->has('section')) {
            $request->merge([
                'section' => trim((string) $request->input('section', '')),
            ]);
        }

        $sectionRules = $isIrregular
            ? ['nullable', 'string', 'max:255']
            : ['required', 'string', 'max:255', 'regex:/^1-\w+$/'];

        $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'middle_initial' => ['nullable', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'birthdate' => ['required', 'date', 'before:today', 'after:-100 years'],
            'gender' => ['required', 'string', Rule::in(User::GENDERS)],
            'program_id' => [
                'required',
                'integer',
                Rule::exists('programs', 'id')->whereNull('archived_at'),
                function (string $attribute, mixed $value, \Closure $fail) {
                    $valid = \App\Models\Program::whereKey($value)
                        ->whereNull('archived_at')
                        ->whereHas('department', fn ($q) => $q->whereNull('archived_at'))
                        ->exists();
                    if (! $valid) {
                        $fail('The selected program is no longer active.');
                    }
                },
            ],
            'is_irregular' => ['nullable', 'in:0,1'],
            'section' => $sectionRules,
            'contact_number' => ['required', 'string', 'max:255'],
            'address_line1' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'province' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class, new InstitutionalEmail],
            'student_id' => ['required', 'string', 'max:255', 'unique:'.User::class.',student_id'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'year_level' => ['nullable', 'string', 'in:1st'],
        ]);

        $program = \App\Models\Program::find($request->program_id);
        $yearLevel = $isIrregular ? null : ($request->input('year_level') ?: '1st');
        $section = $isIrregular ? null : $request->section;
        $currentAcademicYearId = \App\Models\AcademicYear::where('is_current', true)->value('id');

        $user = null;
        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $program, $yearLevel, $section, $isIrregular, $currentAcademicYearId, &$user) {
            $user = User::forceCreate([
                'first_name' => $request->first_name,
                'middle_initial' => $request->middle_initial,
                'last_name' => $request->last_name,
                'birthdate' => $request->birthdate,
                'gender' => $request->gender,
                'program_id' => $request->program_id,
                'program' => $program ? $program->code : '',
                'section' => $section,
                'contact_number' => $request->contact_number,
                'address_line1' => $request->address_line1,
                'city' => $request->city,
                'province' => $request->province,
                'role' => 'student',
                'is_paying_student' => false,
                'email' => $request->email,
                'student_id' => $request->student_id,
                'password' => Hash::make($request->password),
                'year_level' => $yearLevel,
                'is_irregular' => $isIrregular,
                'inventory_year_level' => $isIrregular ? null : $yearLevel,
                'needs_section_confirmation' => $isIrregular,
                'year_level_confirmed' => ! $isIrregular,
                'confirmed_academic_year_id' => $isIrregular ? null : $currentAcademicYearId,
            ]);

            if (! $isIrregular) {
                YearLevelAuditLog::create([
                    'user_id' => $user->id,
                    'actor_id' => $user->id,
                    'action' => 'registration',
                    'old_year_level' => null,
                    'new_year_level' => $yearLevel,
                    'old_section' => null,
                    'new_section' => $section,
                ]);
            }
        });

        Auth::login($user);

        try {
            event(new Registered($user));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Failed to send registration verification email.', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        return redirect(route('dashboard', absolute: false));
    }
}
