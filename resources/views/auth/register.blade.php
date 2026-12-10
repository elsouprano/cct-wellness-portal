@section('title', 'Register')
@props(['title' => 'Register'])

@php
    $initialStep = 1;
    if ($errors->hasAny(['email', 'password', 'password_confirmation'])) {
        $initialStep = 1;
    } elseif ($errors->hasAny(['first_name', 'last_name', 'middle_initial', 'birthdate', 'gender', 'contact_number'])) {
        $initialStep = 2;
    } elseif ($errors->hasAny(['student_id', 'is_irregular', 'section', 'department', 'program_id', 'year_level'])) {
        $initialStep = 3;
    } elseif ($errors->hasAny(['address_line1', 'city', 'province'])) {
        $initialStep = 4;
    }
@endphp

<x-auth-layout :title="$title" :wide="true" :fit="true">

    <script nonce="{{ $cspNonce ?? '' }}">
    function registrationWizard() {
        return {
            step: {{ (int) $initialStep }},
            hasErrors: {{ $errors->any() ? 'true' : 'false' }},
            stepTitles: {
                1: 'Account Credentials',
                2: 'Personal Details',
                3: 'Academic Information',
                4: 'Home Address',
                5: 'Confirm Your Details'
            },
            stepSubtitles: {
                1: 'Set your institutional email and secure account password',
                2: 'Provide your basic student personal and contact details',
                3: 'Enter your official student ID, section, and enrolled program',
                4: 'Provide your current residential home address',
                5: 'Review and verify your information before submitting'
            },
            formData: {
                email: {{ Js::from(old('email', '')) }},
                first_name: {{ Js::from(old('first_name', '')) }},
                middle_initial: {{ Js::from(old('middle_initial', '')) }},
                last_name: {{ Js::from(old('last_name', '')) }},
                birthdate: {{ Js::from(old('birthdate', '')) }},
                gender: {{ Js::from(old('gender', '')) }},
                contact_number: {{ Js::from(old('contact_number', '')) }},
                student_id: {{ Js::from(old('student_id', '')) }},
                section: {{ Js::from(old('section', '')) }},
                year_level: '1st',
                address_line1: {{ Js::from(old('address_line1', '')) }},
                city: {{ Js::from(old('city', '')) }},
                province: {{ Js::from(old('province', '')) }}
            },
            isIrregular: {{ Js::from((string) old('is_irregular', '0')) }},
            passwordValue: {{ Js::from(old('password', '')) }},
            departments: {{ Js::from($departments ?? []) }},
            selectedDepartment: {{ Js::from(old('department', '')) }},
            selectedProgram: {{ Js::from(old('program_id', '')) }},
            showPassword: false,
            showConfirmPassword: false,
            isSubmitting: false,

            get departmentName() {
                const dept = this.departments.find(d => d.id == this.selectedDepartment);
                return dept ? dept.name : (this.selectedDepartment || '—');
            },

            get programName() {
                if (!this.selectedProgram) return '—';
                for (const dept of this.departments) {
                    if (dept.programs) {
                        const prog = dept.programs.find(p => p.id == this.selectedProgram);
                        if (prog) {
                            return prog.name + (prog.code ? ' (' + prog.code + ')' : '');
                        }
                    }
                }
                return this.selectedProgram || '—';
            },

            get computedAge() {
                const dateStr = (this.formData.birthdate || '').trim();
                if (!dateStr) return '—';
                const parts = dateStr.split('-').map(Number);
                if (parts.length !== 3 || parts.some(isNaN)) return '—';
                const [y, m, d] = parts;
                const dob = new Date(y, m - 1, d);
                if (dob.getFullYear() !== y || dob.getMonth() !== m - 1 || dob.getDate() !== d) {
                    return '—';
                }
                const today = new Date();
                let age = today.getFullYear() - y;
                const mDiff = (today.getMonth() + 1) - m;
                if (mDiff < 0 || (mDiff === 0 && today.getDate() < d)) {
                    age--;
                }
                if (age < 0 || age > 100) return '—';
                return age === 1 ? '1 year old' : `${age} years old`;
            },

            formatBirthdate(dateStr) {
                if (!dateStr) return '—';
                try {
                    const parts = dateStr.split('-');
                    if (parts.length === 3) {
                        const date = new Date(parts[0], parts[1] - 1, parts[2]);
                        if (!isNaN(date.getTime())) {
                            return date.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
                        }
                    }
                    return dateStr;
                } catch (e) {
                    return dateStr;
                }
            },

            syncFormData() {
                const fields = ['email', 'first_name', 'middle_initial', 'last_name', 'birthdate', 'gender', 'contact_number', 'student_id', 'section', 'address_line1', 'city', 'province'];
                fields.forEach(field => {
                    const el = document.getElementById(field);
                    if (el) {
                        this.formData[field] = el.value;
                    }
                });
            },

            get passwordStrength() {
                if (!this.passwordValue) return 0;
                let score = 0;
                if (this.passwordValue.length >= 8) score++;
                if (/[A-Z]/.test(this.passwordValue)) score++;
                if (/[0-9]/.test(this.passwordValue)) score++;
                if (/[^A-Za-z0-9]/.test(this.passwordValue)) score++;
                return score;
            },

            init() {
                if (this.selectedProgram && !this.selectedDepartment) {
                    for (const dept of this.departments) {
                        if (dept.programs && dept.programs.some(p => p.id == this.selectedProgram)) {
                            this.selectedDepartment = dept.id.toString();
                            break;
                        }
                    }
                }
                this.syncFormData();
                if (this.hasErrors) {
                    this.$nextTick(() => {
                        const firstError = this.$refs.stepBody?.querySelector('.border-destructive, [aria-invalid="true"]');
                        if (firstError) {
                            firstError.focus();
                        }
                    });
                }
            },

            validateStep(stepNum) {
                const stepEl = this.$refs['step' + stepNum];
                if (!stepEl) return true;

                if (stepNum === 1) {
                    const pass = document.getElementById('password');
                    const confirm = document.getElementById('password_confirmation');
                    if (confirm) {
                        confirm.setCustomValidity('');
                    }
                    if (pass && confirm && pass.value && confirm.value && pass.value !== confirm.value) {
                        confirm.setCustomValidity('Passwords do not match');
                    }
                }

                const inputs = stepEl.querySelectorAll('input:not([type="hidden"]), select, textarea');
                for (const input of inputs) {
                    if (!input.checkValidity()) {
                        input.reportValidity();
                        input.focus();
                        return false;
                    }
                }
                return true;
            },

            isStepValid(stepNum) {
                if (stepNum === 1) {
                    const email = document.getElementById('email')?.value?.trim();
                    const pass = document.getElementById('password')?.value;
                    const confirm = document.getElementById('password_confirmation')?.value;
                    return !!(email && pass && pass.length >= 8 && pass === confirm);
                }
                if (stepNum === 2) {
                    const fn = document.getElementById('first_name')?.value?.trim();
                    const ln = document.getElementById('last_name')?.value?.trim();
                    const bd = document.getElementById('birthdate')?.value?.trim();
                    const gn = document.getElementById('gender')?.value?.trim();
                    const cn = document.getElementById('contact_number')?.value?.trim();
                    return !!(fn && ln && bd && gn && cn);
                }
                if (stepNum === 3) {
                    const sid = document.getElementById('student_id')?.value?.trim();
                    const sec = document.getElementById('section')?.value?.trim();
                    const secValid = this.isIrregular === '1' || !!sec;
                    return !!(sid && secValid && this.selectedDepartment && this.selectedProgram);
                }
                if (stepNum === 4) {
                    const a1 = document.getElementById('address_line1')?.value?.trim();
                    const ct = document.getElementById('city')?.value?.trim();
                    const pr = document.getElementById('province')?.value?.trim();
                    return !!(a1 && ct && pr);
                }
                return true;
            },

            nextStep() {
                if (this.validateStep(this.step)) {
                    this.syncFormData();
                    if (this.step < 5) {
                        this.step++;
                        this.$nextTick(() => {
                            this.$refs.stepBody?.scrollTo({ top: 0, behavior: 'smooth' });
                        });
                    }
                }
            },

            prevStep() {
                if (this.step > 1) {
                    this.syncFormData();
                    this.step--;
                    this.$nextTick(() => {
                        this.$refs.stepBody?.scrollTo({ top: 0, behavior: 'smooth' });
                    });
                }
            },

            goToStep(target) {
                if (target < this.step) {
                    this.syncFormData();
                    this.step = target;
                    this.$nextTick(() => {
                        this.$refs.stepBody?.scrollTo({ top: 0, behavior: 'smooth' });
                    });
                } else if (target > this.step) {
                    for (let s = 1; s < target; s++) {
                        if (!this.isStepValid(s)) {
                            this.step = s;
                            this.$nextTick(() => {
                                this.validateStep(s);
                                this.$refs.stepBody?.scrollTo({ top: 0, behavior: 'smooth' });
                            });
                            return;
                        }
                    }
                    this.syncFormData();
                    this.step = target;
                    this.$nextTick(() => {
                        this.$refs.stepBody?.scrollTo({ top: 0, behavior: 'smooth' });
                    });
                }
            }
        };
    }
    window.registrationWizard = registrationWizard;
    </script>
    
    <div 
        x-data="registrationWizard()"
        class="flex flex-col flex-1 min-h-0 h-full w-full"
    >
        <!-- ================= ZONE 1: HEADER (shrink-0) ================= -->
        <header class="shrink-0 pb-3.5 sm:pb-4 mb-4 sm:mb-5 border-b border-border flex flex-col gap-3 sm:gap-4">
            <!-- Top Row: circular logo on left, Title on right -->
            <div class="flex items-center gap-3 min-w-0">
                <x-logo-badge size="sm" href="/" class="w-11 h-11 sm:w-14 sm:h-14 shrink-0" />
                <div class="min-w-0">
                    <h1 class="font-heading text-base sm:text-xl font-bold text-primary tracking-tight leading-snug break-words">
                        Student Registration
                    </h1>
                </div>
            </div>

            <!-- Full-width 5-step stepper row (320px-safe with 44px touch targets) -->
            <nav aria-label="Registration steps" class="w-full">
                @php
                    $stepsList = [
                        1 => 'Account',
                        2 => 'Personal',
                        3 => 'Academic',
                        4 => 'Address',
                        5 => 'Confirm'
                    ];
                @endphp
                <div class="flex items-start justify-between w-full">
                    @foreach ($stepsList as $i => $label)
                        <div class="flex items-center {{ $i < 5 ? 'flex-1 min-w-0' : 'shrink-0' }}">
                            <button 
                                type="button" 
                                @click="goToStep({{ $i }})"
                                :aria-current="step === {{ $i }} ? 'step' : null"
                                :aria-label="'Step {{ $i }}: {{ $label }}'"
                                class="min-w-[44px] min-h-[44px] px-0.5 flex flex-col items-center justify-center shrink-0 cursor-pointer focus:outline-none rounded-md"
                            >
                                <span
                                    :class="{
                                        'bg-primary text-white': step >= {{ $i }},
                                        'bg-white border-2 border-border text-muted-foreground': step < {{ $i }}
                                    }"
                                    class="w-7 h-7 sm:w-8 sm:h-8 rounded-full flex items-center justify-center text-xs font-semibold transition-colors"
                                >
                                    <template x-if="step > {{ $i }}">
                                        <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                        </svg>
                                    </template>
                                    <template x-if="step <= {{ $i }}">
                                        <span>{{ $i }}</span>
                                    </template>
                                </span>
                                <span 
                                    class="text-[10px] sm:text-xs mt-1 font-medium select-none leading-tight"
                                    :class="step >= {{ $i }} ? 'text-primary font-semibold' : 'text-muted-foreground'"
                                >
                                    {{ $label }}
                                </span>
                            </button>

                            @if ($i < 5)
                                <div 
                                    class="flex-1 h-0.5 -mt-3.5 mx-0.5 sm:mx-2 transition-colors"
                                    :class="step > {{ $i }} ? 'bg-primary' : 'bg-border'"
                                    aria-hidden="true"
                                ></div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </nav>
        </header>

        <!-- Compact Error Banner if Validation Fails -->
        @if ($errors->any())
            <div role="alert" class="shrink-0 mb-4 px-3.5 py-2 rounded-[10px] bg-destructive/10 border border-destructive/20 text-destructive text-xs sm:text-sm font-medium flex items-center gap-2">
                <svg class="w-4 h-4 shrink-0 text-destructive" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
                <span class="truncate">
                    {{ $errors->count() }} {{ Str::plural('field', $errors->count()) }} need attention — check highlighted inputs.
                </span>
            </div>
        @endif

        <!-- ================= ZONE 2: FORM BODY ================= -->
        <form 
            x-ref="regForm"
            method="POST" 
            action="{{ route('register') }}" 
            @submit="if (step < 5) { $event.preventDefault(); nextStep(); } else { isSubmitting = true; }"
            @keydown.enter="if (step < 5 && $event.target.tagName === 'INPUT') { $event.preventDefault(); nextStep(); }"
            class="flex flex-col flex-1 min-h-0 h-full"
        >
            @csrf

            <div x-ref="stepBody" class="flex-1 min-h-0 overflow-y-auto pr-0.5 flex flex-col">

                <!-- Step Title Row (Compact Block, Once Only) -->
                <div class="flex items-center gap-3 mb-5 shrink-0">
                    <div class="w-9 h-9 rounded-full bg-primary/10 text-primary flex items-center justify-center shrink-0">
                        <!-- Step 1 Icon: Credentials/Key -->
                        <svg x-show="step === 1" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                        </svg>
                        <!-- Step 2 Icon: User Profile -->
                        <svg x-show="step === 2" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" x-cloak>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                        </svg>
                        <!-- Step 3 Icon: Academic Cap -->
                        <svg x-show="step === 3" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" x-cloak>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14zm-4 6v-7.5" />
                        </svg>
                        <!-- Step 4 Icon: Location / Home -->
                        <svg x-show="step === 4" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" x-cloak>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <!-- Step 5 Icon: Verification / Check -->
                        <svg x-show="step === 5" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" x-cloak>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>
                    </div>
                    <div>
                        <h2 class="font-heading text-[20px] font-bold text-primary leading-tight" x-text="stepTitles[step]"></h2>
                        <p class="text-[14px] text-muted-foreground mt-0.5 leading-tight" x-text="stepSubtitles[step]"></p>
                    </div>
                </div>

                <p class="text-[12px] text-muted-foreground -mt-2 mb-4" x-show="step < 5">
                    <span class="text-destructive font-bold" aria-hidden="true">*</span> Required field
                </p>

                <!-- ----------------- STEP 1: ACCOUNT CREDENTIALS ----------------- -->
                <div 
                    x-show="step === 1" 
                    x-ref="step1"
                    x-transition:enter="transition-opacity duration-200 motion-reduce:transition-none"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    class="space-y-5"
                >
                    <!-- Institutional Email -->
                    <div>
                        <label for="email" class="block text-[14px] font-semibold text-foreground mb-1.5 label-required">
                            {{ __('Institutional Email') }}
                        </label>
                        <input 
                            id="email" 
                            class="auth-input h-[52px] @error('email') border-destructive @enderror" 
                            type="email" 
                            name="email" 
                            value="{{ old('email') }}" 
                            x-model="formData.email"
                            :required="step === 1"
                            autocomplete="email" 
                            inputmode="email"
                            placeholder="name@citycollegeoftagaytay.edu.ph" 
                            aria-required="true"
                            @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                        />
                        <p class="text-[13px] text-muted-foreground mt-1">Please use your official institutional email address.</p>
                        <x-input-error :messages="$errors->get('email')" id="email-error" class="mt-1" />
                    </div>

                    <!-- Password and Confirm Password in 2-column grid from md up -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <!-- Password -->
                        <div>
                            <label for="password" class="block text-[14px] font-semibold text-foreground mb-1.5 label-required">
                                {{ __('Password') }}
                            </label>
                            <div class="relative">
                                <input 
                                    id="password" 
                                    class="auth-input h-[52px] pr-12 @error('password') border-destructive @enderror"
                                    :type="showPassword ? 'text' : 'password'"
                                    name="password"
                                    x-model="passwordValue"
                                    @input="document.getElementById('password_confirmation')?.setCustomValidity('')"
                                    :required="step === 1"
                                    autocomplete="new-password"
                                    minlength="8"
                                    placeholder="••••••••"
                                    aria-required="true"
                                    @error('password') aria-invalid="true" aria-describedby="password-error" @enderror
                                />
                                <button 
                                    type="button" 
                                    @click="showPassword = !showPassword"
                                    :aria-pressed="showPassword.toString()"
                                    :aria-label="showPassword ? 'Hide password' : 'Show password'"
                                    class="absolute inset-y-0 right-0 w-11 min-h-[44px] flex items-center justify-center text-foreground/40 hover:text-primary transition-colors focus:outline-none focus:text-primary touch-target cursor-pointer"
                                >
                                    <svg x-show="!showPassword" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                    <svg x-show="showPassword" x-cloak class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                    </svg>
                                </button>
                            </div>
                            
                            <!-- Thin 4-segment strength bar + 13px hint -->
                            <div class="mt-2" x-show="passwordValue && passwordValue.length > 0">
                                <div class="grid grid-cols-4 gap-1.5 h-1">
                                    <div class="rounded-full transition-colors" :class="passwordStrength >= 1 ? (passwordStrength === 1 ? 'bg-destructive' : passwordStrength === 2 ? 'bg-warning' : 'bg-success') : 'bg-border'"></div>
                                    <div class="rounded-full transition-colors" :class="passwordStrength >= 2 ? (passwordStrength === 2 ? 'bg-warning' : 'bg-success') : 'bg-border'"></div>
                                    <div class="rounded-full transition-colors" :class="passwordStrength >= 3 ? 'bg-success' : 'bg-border'"></div>
                                    <div class="rounded-full transition-colors" :class="passwordStrength >= 4 ? 'bg-success' : 'bg-border'"></div>
                                </div>
                                <p class="text-[13px] text-muted-foreground mt-1">
                                    <span x-show="passwordStrength <= 1" class="text-destructive font-medium">Weak password (min. 8 characters)</span>
                                    <span x-show="passwordStrength === 2" class="text-warning font-medium">Fair password (add numbers or uppercase)</span>
                                    <span x-show="passwordStrength === 3" class="text-success-foreground font-medium">Good password</span>
                                    <span x-show="passwordStrength === 4" class="text-success-foreground font-semibold">Strong password</span>
                                </p>
                            </div>
                            <p x-show="!passwordValue || passwordValue.length === 0" class="text-[13px] text-muted-foreground mt-1">
                                Minimum 8 characters with letters & numbers
                            </p>
                            <x-input-error :messages="$errors->get('password')" id="password-error" class="mt-1" />
                        </div>

                        <!-- Confirm Password -->
                        <div>
                            <label for="password_confirmation" class="block text-[14px] font-semibold text-foreground mb-1.5 label-required">
                                {{ __('Confirm Password') }}
                            </label>
                            <div class="relative">
                                <input 
                                    id="password_confirmation" 
                                    class="auth-input h-[52px] pr-12 @error('password_confirmation') border-destructive @enderror"
                                    :type="showConfirmPassword ? 'text' : 'password'"
                                    name="password_confirmation"
                                    @input="$el.setCustomValidity('')"
                                    :required="step === 1"
                                    autocomplete="new-password"
                                    placeholder="••••••••"
                                    aria-required="true"
                                    @error('password_confirmation') aria-invalid="true" aria-describedby="password-confirm-error" @enderror
                                />
                                <button 
                                    type="button" 
                                    @click="showConfirmPassword = !showConfirmPassword"
                                    :aria-pressed="showConfirmPassword.toString()"
                                    :aria-label="showConfirmPassword ? 'Hide password' : 'Show password'"
                                    class="absolute inset-y-0 right-0 w-11 min-h-[44px] flex items-center justify-center text-foreground/40 hover:text-primary transition-colors focus:outline-none focus:text-primary touch-target cursor-pointer"
                                >
                                    <svg x-show="!showConfirmPassword" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                    <svg x-show="showConfirmPassword" x-cloak class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                    </svg>
                                </button>
                            </div>
                            <p class="text-[13px] text-muted-foreground mt-1">Re-enter password to confirm</p>
                            <x-input-error :messages="$errors->get('password_confirmation')" id="password-confirm-error" class="mt-1" />
                        </div>
                    </div>
                </div>

                <!-- ----------------- STEP 2: PERSONAL DETAILS ----------------- -->
                <div 
                    x-show="step === 2" 
                    x-ref="step2"
                    x-cloak
                    x-transition:enter="transition-opacity duration-200 motion-reduce:transition-none"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    class="space-y-5"
                >
                    <!-- First Name, Last Name, Middle Initial in 1 row on md+ -->
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-5">
                        <!-- First Name -->
                        <div class="md:col-span-5">
                            <label for="first_name" class="block text-[14px] font-semibold text-foreground mb-1.5 label-required">
                                {{ __('First Name') }}
                            </label>
                            <input 
                                id="first_name" 
                                class="auth-input h-[52px] @error('first_name') border-destructive @enderror" 
                                type="text" 
                                name="first_name" 
                                value="{{ old('first_name') }}" 
                                x-model="formData.first_name"
                                :required="step === 2"
                                autocomplete="given-name" 
                                autocapitalize="words"
                                placeholder="e.g. Juan" 
                                aria-required="true"
                                @error('first_name') aria-invalid="true" aria-describedby="first-name-error" @enderror
                            />
                            <x-input-error :messages="$errors->get('first_name')" id="first-name-error" class="mt-1" />
                        </div>

                        <!-- Last Name -->
                        <div class="md:col-span-5">
                            <label for="last_name" class="block text-[14px] font-semibold text-foreground mb-1.5 label-required">
                                {{ __('Last Name') }}
                            </label>
                            <input 
                                id="last_name" 
                                class="auth-input h-[52px] @error('last_name') border-destructive @enderror" 
                                type="text" 
                                name="last_name" 
                                value="{{ old('last_name') }}" 
                                x-model="formData.last_name"
                                :required="step === 2"
                                autocomplete="family-name" 
                                autocapitalize="words"
                                placeholder="e.g. Dela Cruz" 
                                aria-required="true"
                                @error('last_name') aria-invalid="true" aria-describedby="last-name-error" @enderror
                            />
                            <x-input-error :messages="$errors->get('last_name')" id="last-name-error" class="mt-1" />
                        </div>

                        <!-- Middle Initial -->
                        <div class="md:col-span-2">
                            <label for="middle_initial" class="block text-[14px] font-semibold text-foreground mb-1.5">
                                {{ __('M.I.') }} <span class="text-[12px] text-muted-foreground font-normal">(Opt)</span>
                            </label>
                            <input 
                                id="middle_initial" 
                                class="auth-input h-[52px] text-center @error('middle_initial') border-destructive @enderror" 
                                type="text" 
                                name="middle_initial" 
                                value="{{ old('middle_initial') }}" 
                                x-model="formData.middle_initial"
                                placeholder="M" 
                                maxlength="2"
                                autocapitalize="characters"
                                @error('middle_initial') aria-invalid="true" aria-describedby="middle-initial-error" @enderror
                            />
                            <x-input-error :messages="$errors->get('middle_initial')" id="middle-initial-error" class="mt-1" />
                        </div>
                    </div>

                    <!-- Birthdate & Computed Age -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 sm:gap-5">
                        <!-- Birthdate -->
                        <div class="sm:col-span-2">
                            <label for="birthdate" class="block text-[14px] font-semibold text-foreground mb-1.5 label-required">
                                {{ __('Birthdate') }}
                            </label>
                            <input 
                                id="birthdate" 
                                class="auth-input h-[52px] @error('birthdate') border-destructive @enderror" 
                                type="date" 
                                name="birthdate" 
                                value="{{ old('birthdate') }}" 
                                x-model="formData.birthdate"
                                :required="step === 2"
                                autocomplete="bday"
                                aria-required="true"
                                @error('birthdate') aria-invalid="true" aria-describedby="birthdate-error" @enderror
                            />
                            <x-input-error :messages="$errors->get('birthdate')" id="birthdate-error" class="mt-1" />
                        </div>

                        <!-- Live Read-Only Age -->
                        <div>
                            <span class="block text-[14px] font-semibold text-foreground mb-1.5">
                                {{ __('Age') }}
                            </span>
                            <div id="computed_age"
                                 class="h-[52px] px-4 rounded-xl border border-border bg-muted/40 flex items-center text-sm font-semibold text-foreground"
                                 aria-live="polite"
                                 x-text="computedAge">
                                &mdash;
                            </div>
                        </div>
                    </div>

                    <!-- Gender & Contact Number in 2-column grid on md+ -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <!-- Gender -->
                        <div>
                            <label for="gender" class="block text-[14px] font-semibold text-foreground mb-1.5 label-required">
                                {{ __('Gender') }}
                            </label>
                            <select
                                id="gender"
                                name="gender"
                                x-model="formData.gender"
                                :required="step === 2"
                                aria-required="true"
                                class="auth-input h-[52px] @error('gender') border-destructive @enderror"
                                @error('gender') aria-invalid="true" aria-describedby="gender-error" @enderror
                            >
                                <option value="">Select gender</option>
                                @foreach(\App\Models\User::GENDERS as $genderOption)
                                    <option value="{{ $genderOption }}" @selected(old('gender') === $genderOption)>{{ $genderOption }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('gender')" id="gender-error" class="mt-1" />
                        </div>

                        <!-- Contact Number -->
                        <div>
                            <label for="contact_number" class="block text-[14px] font-semibold text-foreground mb-1.5 label-required">
                                {{ __('Contact Number') }}
                            </label>
                            <input 
                                id="contact_number" 
                                class="auth-input h-[52px] @error('contact_number') border-destructive @enderror" 
                                type="tel" 
                                name="contact_number" 
                                value="{{ old('contact_number') }}" 
                                x-model="formData.contact_number"
                                :required="step === 2"
                                autocomplete="tel" 
                                inputmode="tel"
                                placeholder="09XXXXXXXXX" 
                                aria-required="true"
                                @error('contact_number') aria-invalid="true" aria-describedby="contact-error" @enderror
                            />
                            <p class="text-[13px] text-muted-foreground mt-1">11-digit mobile number</p>
                            <x-input-error :messages="$errors->get('contact_number')" id="contact-error" class="mt-1" />
                        </div>
                    </div>
                </div>

                <!-- ----------------- STEP 3: ACADEMIC INFORMATION ----------------- -->
                <div 
                    x-show="step === 3" 
                    x-ref="step3"
                    x-cloak
                    x-transition:enter="transition-opacity duration-200 motion-reduce:transition-none"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    class="space-y-4"
                >
                    <!-- Notice -->
                    <div x-show="isIrregular === '0'" class="px-3.5 py-2 rounded-[10px] bg-warning-subtle border border-warning-border text-xs text-warning-foreground flex items-center gap-2">
                        <svg class="w-4 h-4 shrink-0 text-warning-foreground" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span><strong>Notice:</strong> All new regular student accounts are automatically enrolled as <strong class="text-primary">1st Year</strong> students.</span>
                    </div>

                    <div x-show="isIrregular === '1'" x-cloak class="px-3.5 py-2 rounded-[10px] bg-primary/5 border border-primary/20 text-xs text-foreground flex items-center gap-2">
                        <svg class="w-4 h-4 shrink-0 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span><strong>Irregular:</strong> You will confirm your actual year level (1st–4th Year) immediately after verifying your email address.</span>
                    </div>

                    <!-- Hidden Year Level for Regular Registration -->
                    <input type="hidden" name="year_level" value="1st" :disabled="isIrregular === '1'" />

                    <!-- Student Classification: Regular vs Irregular (Transferee) -->
                    <div>
                        <span class="block text-[14px] font-semibold text-foreground mb-1.5 label-required">
                            {{ __('Student Classification') }}
                        </span>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label class="flex items-start gap-3 p-3 rounded-[10px] border cursor-pointer transition-colors"
                                   :class="isIrregular === '0' ? 'border-primary bg-primary/5' : 'border-border bg-white hover:bg-muted/30'">
                                <input type="radio" name="is_irregular" value="0" x-model="isIrregular" class="mt-1 text-primary focus:ring-primary">
                                <div>
                                    <span class="block text-sm font-semibold text-foreground">Regular</span>
                                    <span class="block text-xs text-muted-foreground mt-0.5">Incoming 1st Year student with an assigned section.</span>
                                </div>
                            </label>
                            <label class="flex items-start gap-3 p-3 rounded-[10px] border cursor-pointer transition-colors"
                                   :class="isIrregular === '1' ? 'border-primary bg-primary/5' : 'border-border bg-white hover:bg-muted/30'">
                                <input type="radio" name="is_irregular" value="1" x-model="isIrregular" @change="formData.section = ''" class="mt-1 text-primary focus:ring-primary">
                                <div>
                                    <span class="block text-sm font-semibold text-foreground">Irregular</span>
                                    <span class="block text-xs text-muted-foreground mt-0.5">No fixed section (e.g., transferees or shiftees); confirm your year level after email verification.</span>
                                </div>
                            </label>
                        </div>
                        <x-input-error :messages="$errors->get('is_irregular')" class="mt-1" />
                    </div>

                    <!-- Student ID & Section in 2-column grid on md+ -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Student ID -->
                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-1 mb-1.5">
                                <label for="student_id" class="block text-[14px] font-semibold text-foreground label-required">
                                    {{ __('Student ID') }}
                                </label>
                                <span class="text-[12px] text-muted-foreground">Official 10-digit</span>
                            </div>
                            <input 
                                id="student_id" 
                                class="auth-input h-[50px] @error('student_id') border-destructive @enderror" 
                                type="text" 
                                name="student_id" 
                                value="{{ old('student_id') }}" 
                                x-model="formData.student_id"
                                :required="step === 3"
                                inputmode="numeric"
                                placeholder="e.g. 2023010305" 
                                aria-required="true"
                                @error('student_id') aria-invalid="true" aria-describedby="student-id-error" @enderror
                            />
                            <x-input-error :messages="$errors->get('student_id')" id="student-id-error" class="mt-1" />
                        </div>

                        <!-- Section (Regular only) -->
                        <div x-show="isIrregular === '0'">
                            <div class="flex flex-wrap items-center justify-between gap-1 mb-1.5">
                                <label for="section" class="block text-[14px] font-semibold text-foreground label-required">
                                    {{ __('Section') }}
                                </label>
                                <span class="text-[12px] text-muted-foreground">Format: 1-1, 1-2</span>
                            </div>
                            <input 
                                id="section" 
                                class="auth-input h-[50px] @error('section') border-destructive @enderror" 
                                type="text" 
                                name="section" 
                                value="{{ old('section') }}" 
                                x-model="formData.section"
                                :required="step === 3 && isIrregular === '0'"
                                :disabled="isIrregular === '1'"
                                placeholder="e.g. 1-1" 
                                :aria-required="(isIrregular === '0').toString()"
                                @error('section') aria-invalid="true" aria-describedby="section-error" @enderror
                            />
                            <x-input-error :messages="$errors->get('section')" id="section-error" class="mt-1" />
                        </div>

                        <!-- Irregular Section Notice -->
                        <div x-show="isIrregular === '1'" x-cloak class="flex items-center">
                            <div class="w-full px-3.5 py-2.5 rounded-[10px] bg-muted/50 border border-border text-xs text-muted-foreground">
                                Irregular students do not have a fixed section. You will enter your actual year level after verifying your email.
                            </div>
                        </div>
                    </div>

                    <!-- Department & Degree Program in 2-column grid on md+ -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- School -->
                        <div>
                            <label for="department" class="block text-[14px] font-semibold text-foreground mb-1.5 label-required">
                                {{ __('School') }}
                            </label>
                            <select 
                                id="department" 
                                class="auth-select h-[50px] @error('department') border-destructive @enderror" 
                                name="department" 
                                x-model="selectedDepartment" 
                                @change="selectedProgram = ''" 
                                :required="step === 3"
                                aria-required="true"
                            >
                                <option value="" disabled>Select School</option>
                                <template x-for="dept in departments" :key="dept.id">
                                    <option :value="dept.id" x-text="dept.name" :selected="dept.id == selectedDepartment"></option>
                                </template>
                            </select>
                            <x-input-error :messages="$errors->get('department')" class="mt-1" />
                        </div>

                        <!-- Program -->
                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-1 mb-1.5">
                                <label for="program_id" class="block text-[14px] font-semibold text-foreground label-required">
                                    {{ __('Degree Program') }}
                                </label>
                                <span x-show="!selectedDepartment" class="text-[12px] text-muted-foreground">Select school first</span>
                            </div>
                            <select 
                                id="program_id" 
                                class="auth-select h-[50px] disabled:bg-muted disabled:cursor-not-allowed @error('program_id') border-destructive @enderror" 
                                name="program_id" 
                                x-model="selectedProgram" 
                                :required="step === 3"
                                :disabled="!selectedDepartment"
                                aria-required="true"
                                @error('program_id') aria-invalid="true" aria-describedby="program-error" @enderror
                            >
                                <option value="" disabled>Select Program</option>
                                <template x-for="prog in (departments.find(d => d.id == selectedDepartment)?.programs || [])" :key="prog.id">
                                    <option :value="prog.id" x-text="prog.name + (prog.code ? ' (' + prog.code + ')' : '')" :selected="prog.id == selectedProgram"></option>
                                </template>
                            </select>
                            <x-input-error :messages="$errors->get('program_id')" id="program-error" class="mt-1" />
                        </div>
                    </div>
                </div>

                <!-- ----------------- STEP 4: HOME ADDRESS ----------------- -->
                <div 
                    x-show="step === 4" 
                    x-ref="step4"
                    x-cloak
                    x-transition:enter="transition-opacity duration-200 motion-reduce:transition-none"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    class="space-y-5"
                >
                    <!-- Address Line 1 -->
                    <div>
                        <label for="address_line1" class="block text-[14px] font-semibold text-foreground mb-1.5 label-required">
                            {{ __('Address Line 1 (Street, Barangay)') }}
                        </label>
                        <input 
                            id="address_line1" 
                            class="auth-input h-[52px] @error('address_line1') border-destructive @enderror" 
                            type="text" 
                            name="address_line1" 
                            value="{{ old('address_line1') }}" 
                            x-model="formData.address_line1"
                            :required="step === 4"
                            autocomplete="address-line1" 
                            placeholder="e.g. Block 5 Lot 12, Brgy. Kaybagal" 
                            aria-required="true"
                            @error('address_line1') aria-invalid="true" aria-describedby="address-error" @enderror
                        />
                        <x-input-error :messages="$errors->get('address_line1')" id="address-error" class="mt-1" />
                    </div>

                    <!-- City & Province in 2-column grid on md+ -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <!-- City / Municipality -->
                        <div>
                            <label for="city" class="block text-[14px] font-semibold text-foreground mb-1.5 label-required">
                                {{ __('City / Municipality') }}
                            </label>
                            <input 
                                id="city" 
                                class="auth-input h-[52px] @error('city') border-destructive @enderror" 
                                type="text" 
                                name="city" 
                                value="{{ old('city') }}" 
                                x-model="formData.city"
                                :required="step === 4"
                                autocomplete="address-level2" 
                                placeholder="e.g. Tagaytay City" 
                                aria-required="true"
                                @error('city') aria-invalid="true" aria-describedby="city-error" @enderror
                            />
                            <x-input-error :messages="$errors->get('city')" id="city-error" class="mt-1" />
                        </div>

                        <!-- Province -->
                        <div>
                            <label for="province" class="block text-[14px] font-semibold text-foreground mb-1.5 label-required">
                                {{ __('Province') }}
                            </label>
                            <input 
                                id="province" 
                                class="auth-input h-[52px] @error('province') border-destructive @enderror" 
                                type="text" 
                                name="province" 
                                value="{{ old('province') }}" 
                                x-model="formData.province"
                                :required="step === 4"
                                autocomplete="address-level1" 
                                placeholder="e.g. Cavite" 
                                aria-required="true"
                                @error('province') aria-invalid="true" aria-describedby="province-error" @enderror
                            />
                            <x-input-error :messages="$errors->get('province')" id="province-error" class="mt-1" />
                        </div>
                    </div>

                    <!-- RA 10173 notice -->
                    <div class="px-3.5 py-2.5 rounded-[10px] bg-primary/5 border border-primary/15 text-[13px] text-foreground/80 flex items-center gap-2.5 mt-1">
                        <svg class="w-4 h-4 shrink-0 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                        </svg>
                        <span>Protected under RA 10173 (Data Privacy Act of 2012). Your records remain confidential.</span>
                    </div>
                </div>

                <!-- ----------------- STEP 5: CONFIRM YOUR DETAILS ----------------- -->
                <div 
                    x-show="step === 5" 
                    x-ref="step5"
                    x-cloak
                    x-transition:enter="transition-opacity duration-200 motion-reduce:transition-none"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    class="space-y-4"
                >
                    <!-- Review Instruction Banner -->
                    <div class="px-3.5 py-2.5 rounded-[10px] bg-warning-subtle/80 border border-warning-border text-xs sm:text-sm text-warning-foreground flex items-start gap-2.5">
                        <svg class="w-4 h-4 shrink-0 text-warning-foreground mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>Please review and verify your information carefully before submitting. If any details need to be corrected, click <strong>Edit</strong> on the section to return to that step.</span>
                    </div>

                    <!-- 1. Account Credentials Review Card -->
                    <div class="rounded-xl border border-border bg-white p-4 sm:p-5 shadow-xs">
                        <div class="flex items-center justify-between pb-3 mb-3 border-b border-border">
                            <div class="flex items-center gap-2">
                                <div class="w-7 h-7 rounded-md bg-primary/10 text-primary flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                                    </svg>
                                </div>
                                <h3 class="text-sm font-bold text-foreground">Account Credentials</h3>
                            </div>
                            <button 
                                type="button" 
                                @click="goToStep(1)" 
                                class="text-xs font-semibold text-primary hover:text-primary-hover hover:underline inline-flex items-center justify-center gap-1 cursor-pointer min-h-[44px] min-w-[44px] px-2.5 rounded hover:bg-primary/5 transition-colors"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                </svg>
                                <span>Edit</span>
                            </button>
                        </div>

                        <div>
                            <span class="text-xs text-muted-foreground block font-medium">Institutional Email</span>
                            <span class="text-sm font-semibold text-foreground block mt-0.5 break-all" x-text="formData.email || '—'"></span>
                        </div>
                    </div>

                    <!-- 2. Personal Details Review Card -->
                    <div class="rounded-xl border border-border bg-white p-4 sm:p-5 shadow-xs">
                        <div class="flex items-center justify-between pb-3 mb-3 border-b border-border">
                            <div class="flex items-center gap-2">
                                <div class="w-7 h-7 rounded-md bg-primary/10 text-primary flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                    </svg>
                                </div>
                                <h3 class="text-sm font-bold text-foreground">Personal Details</h3>
                            </div>
                            <button 
                                type="button" 
                                @click="goToStep(2)" 
                                class="text-xs font-semibold text-primary hover:text-primary-hover hover:underline inline-flex items-center justify-center gap-1 cursor-pointer min-h-[44px] min-w-[44px] px-2.5 rounded hover:bg-primary/5 transition-colors"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                </svg>
                                <span>Edit</span>
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4 text-xs sm:text-sm">
                            <div>
                                <span class="text-xs text-muted-foreground block font-medium">First Name</span>
                                <span class="text-sm font-semibold text-foreground block mt-0.5" x-text="formData.first_name || '—'"></span>
                            </div>
                            <div>
                                <span class="text-xs text-muted-foreground block font-medium">Middle Initial</span>
                                <span class="text-sm font-semibold text-foreground block mt-0.5" x-text="formData.middle_initial || '—'"></span>
                            </div>
                            <div>
                                <span class="text-xs text-muted-foreground block font-medium">Last Name</span>
                                <span class="text-sm font-semibold text-foreground block mt-0.5" x-text="formData.last_name || '—'"></span>
                            </div>
                            <div>
                                <span class="text-xs text-muted-foreground block font-medium">Birthdate</span>
                                <span class="text-sm font-semibold text-foreground block mt-0.5" x-text="formatBirthdate(formData.birthdate)"></span>
                            </div>
                            <div>
                                <span class="text-xs text-muted-foreground block font-medium">Age</span>
                                <span class="text-sm font-semibold text-foreground block mt-0.5" x-text="computedAge"></span>
                            </div>
                            <div>
                                <span class="text-xs text-muted-foreground block font-medium">Gender</span>
                                <span class="text-sm font-semibold text-foreground block mt-0.5" x-text="formData.gender || '—'"></span>
                            </div>
                            <div>
                                <span class="text-xs text-muted-foreground block font-medium">Contact Number</span>
                                <span class="text-sm font-semibold text-foreground block mt-0.5 font-mono" x-text="formData.contact_number || '—'"></span>
                            </div>
                        </div>
                    </div>

                    <!-- 3. Academic Information Review Card -->
                    <div class="rounded-xl border border-border bg-white p-4 sm:p-5 shadow-xs">
                        <div class="flex items-center justify-between pb-3 mb-3 border-b border-border">
                            <div class="flex items-center gap-2">
                                <div class="w-7 h-7 rounded-md bg-primary/10 text-primary flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14zm-4 6v-7.5" />
                                    </svg>
                                </div>
                                <h3 class="text-sm font-bold text-foreground">Academic Information</h3>
                            </div>
                            <button 
                                type="button" 
                                @click="goToStep(3)" 
                                class="text-xs font-semibold text-primary hover:text-primary-hover hover:underline inline-flex items-center justify-center gap-1 cursor-pointer min-h-[44px] min-w-[44px] px-2.5 rounded hover:bg-primary/5 transition-colors"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                </svg>
                                <span>Edit</span>
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4 text-xs sm:text-sm">
                            <div>
                                <span class="text-xs text-muted-foreground block font-medium">Student ID</span>
                                <span class="text-sm font-semibold text-foreground block mt-0.5 font-mono" x-text="formData.student_id || '—'"></span>
                            </div>
                            <div>
                                <span class="text-xs text-muted-foreground block font-medium">Student Status</span>
                                <span class="text-sm font-semibold text-foreground block mt-0.5" x-text="isIrregular === '1' ? 'Irregular' : 'Regular'"></span>
                            </div>
                            <div>
                                <span class="text-xs text-muted-foreground block font-medium">Year Level</span>
                                <span class="text-sm font-semibold text-primary block mt-0.5" x-text="isIrregular === '1' ? 'To be confirmed after email verification' : '1st Year'">1st Year</span>
                            </div>
                            <div>
                                <span class="text-xs text-muted-foreground block font-medium">Section</span>
                                <span class="text-sm font-semibold text-foreground block mt-0.5" x-text="isIrregular === '1' ? 'None (Irregular)' : (formData.section || '—')"></span>
                            </div>
                            <div class="sm:col-span-2 md:col-span-3 grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-border/60">
                                <div>
                                    <span class="text-xs text-muted-foreground block font-medium">School</span>
                                    <span class="text-sm font-semibold text-foreground block mt-0.5" x-text="departmentName"></span>
                                </div>
                                <div>
                                    <span class="text-xs text-muted-foreground block font-medium">Degree Program</span>
                                    <span class="text-sm font-semibold text-foreground block mt-0.5" x-text="programName"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 4. Home Address Review Card -->
                    <div class="rounded-xl border border-border bg-white p-4 sm:p-5 shadow-xs">
                        <div class="flex items-center justify-between pb-3 mb-3 border-b border-border">
                            <div class="flex items-center gap-2">
                                <div class="w-7 h-7 rounded-md bg-primary/10 text-primary flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>
                                </div>
                                <h3 class="text-sm font-bold text-foreground">Home Address</h3>
                            </div>
                            <button 
                                type="button" 
                                @click="goToStep(4)" 
                                class="text-xs font-semibold text-primary hover:text-primary-hover hover:underline inline-flex items-center justify-center gap-1 cursor-pointer min-h-[44px] min-w-[44px] px-2.5 rounded hover:bg-primary/5 transition-colors"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                </svg>
                                <span>Edit</span>
                            </button>
                        </div>

                        <div class="space-y-3 text-xs sm:text-sm">
                            <div>
                                <span class="text-xs text-muted-foreground block font-medium">Address Line 1</span>
                                <span class="text-sm font-semibold text-foreground block mt-0.5" x-text="formData.address_line1 || '—'"></span>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
                                <div>
                                    <span class="text-xs text-muted-foreground block font-medium">City / Municipality</span>
                                    <span class="text-sm font-semibold text-foreground block mt-0.5" x-text="formData.city || '—'"></span>
                                </div>
                                <div>
                                    <span class="text-xs text-muted-foreground block font-medium">Province</span>
                                    <span class="text-sm font-semibold text-foreground block mt-0.5" x-text="formData.province || '—'"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Final Submission Notice -->
                    <div class="px-3.5 py-2.5 rounded-[10px] bg-primary/5 border border-primary/15 text-[13px] text-foreground/80 flex items-center gap-2.5">
                        <svg class="w-4 h-4 shrink-0 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>
                        <span>By clicking <strong>Submit</strong>, you confirm that all provided details are true, accurate, and protected under RA 10173.</span>
                    </div>
                </div>

            </div>

            <!-- ================= ZONE 3: FOOTER (shrink-0, mt-auto) ================= -->
            <footer class="shrink-0 pt-4 sm:pt-5 mt-auto border-t border-border">
                <div class="flex items-center justify-between gap-2.5 sm:gap-3">
                    <!-- Back Button (left) -->
                    <div>
                        <button 
                            type="button" 
                            x-show="step > 1" 
                            @click="prevStep()" 
                            class="min-h-[48px] h-[48px] sm:h-[50px] px-4 sm:px-6 rounded-lg border border-primary text-primary font-semibold text-sm hover:bg-primary/5 transition-colors flex items-center gap-1.5 sm:gap-2 focus:outline-none focus:ring-2 focus:ring-primary/20 cursor-pointer"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                            </svg>
                            <span>Back</span>
                        </button>
                    </div>

                    <!-- Next / Submit Buttons (right) -->
                    <div>
                        <!-- Next Button -->
                        <button 
                            type="button" 
                            x-show="step < 5" 
                            @click="nextStep()" 
                            class="min-h-[48px] h-[48px] sm:h-[50px] px-5 sm:px-8 rounded-lg bg-primary hover:bg-primary-hover text-white text-sm font-semibold shadow-md transition-colors flex items-center gap-1.5 sm:gap-2 focus:outline-none focus:ring-2 focus:ring-primary/20 cursor-pointer"
                        >
                            <span>Next</span>
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                            </svg>
                        </button>

                        <!-- Submit Button -->
                        <button 
                            type="submit" 
                            x-show="step === 5" 
                            :disabled="isSubmitting"
                            class="min-h-[48px] h-[48px] sm:h-[50px] px-5 sm:px-8 rounded-lg bg-primary hover:bg-primary-hover text-white text-sm font-semibold shadow-md transition-colors flex items-center gap-1.5 sm:gap-2 focus:outline-none focus:ring-2 focus:ring-primary/20 cursor-pointer disabled:opacity-75 disabled:cursor-not-allowed"
                        >
                            <svg x-show="isSubmitting" class="animate-spin -ml-0.5 mr-1.5 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span x-text="isSubmitting ? 'Submitting...' : 'Submit'">Submit</span>
                        </button>
                    </div>
                </div>

                <!-- ONE centered line: Already registered? Log in -->
                <div class="mt-3 text-center text-[14px] text-muted-foreground">
                    <span>Already registered?</span>
                    <a href="{{ route('login') }}" class="inline-flex items-center min-h-[44px] px-1 font-bold text-primary hover:text-primary-hover hover:underline focus:outline-none focus:underline transition-colors">
                        Log in
                    </a>
                </div>
            </footer>
        </form>

    </div>

</x-auth-layout>
