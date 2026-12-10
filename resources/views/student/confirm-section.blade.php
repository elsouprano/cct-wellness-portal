<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Academic Information Update | {{ config('app.name') }}</title>
        <meta name="description" content="Web-Based Student Individual Inventory Management System for the Guidance and Counseling Services of City College of Tagaytay.">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-foreground bg-background antialiased min-h-screen min-h-[100dvh] flex flex-col justify-center items-center p-4 sm:p-6 selection:bg-primary/20">

        <div class="w-full max-w-xl mx-auto space-y-5 sm:space-y-6">

            <!-- Logo & Brand Header -->
            <div class="text-center space-y-1.5">
                <img src="{{ asset('images/guidance-logo.png') }}" alt="CCT Guidance Logo" width="56" height="56" class="mx-auto h-14 w-auto mix-blend-multiply" />
                <h2 class="text-sm font-bold uppercase tracking-widest text-primary">City College of Tagaytay</h2>
                <p class="text-sm text-foreground/60">Guidance Counseling &amp; Wellness Portal</p>
            </div>

            <!-- Main Prompt Card -->
            <div class="bg-white rounded-2xl p-5 sm:p-8 border border-border shadow-xs space-y-5 sm:space-y-6">

                <!-- Notification Badge -->
                <div class="inline-flex items-center gap-2 px-3 py-1 bg-primary/10 text-primary font-semibold text-sm rounded-full border border-primary/20">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z" />
                    </svg>
                    Academic Year {{ $currentYear?->label ?? 'Update' }}
                </div>

                <!-- Heading -->
                <div class="space-y-2">
                    <h1 class="font-heading text-2xl font-bold text-foreground">
                        Update Your Academic Information
                    </h1>
                    <p class="text-sm sm:text-base text-foreground/75 leading-relaxed">
                        A new academic year is active. Please confirm whether you are a Regular or Irregular student, along with your current year level and section where applicable, before continuing.
                    </p>
                </div>

                <!-- Student Info Pill -->
                <div class="bg-muted/30 rounded-xl p-4 border border-border flex flex-col sm:flex-row sm:items-center justify-between text-sm gap-3">
                    <div class="min-w-0">
                        <span class="text-foreground/60 uppercase tracking-wider block font-semibold text-xs">Student Name</span>
                        <span class="font-bold text-foreground break-words">{{ $user->first_name }} {{ $user->last_name }}</span>
                    </div>
                    <div class="min-w-0">
                        <span class="text-foreground/60 uppercase tracking-wider block font-semibold text-xs">Student ID</span>
                        <span class="font-mono font-bold text-foreground break-all">{{ $user->student_id }}</span>
                    </div>
                    <div class="min-w-0">
                        <span class="text-foreground/60 uppercase tracking-wider block font-semibold text-xs">Program</span>
                        <span class="font-bold text-primary break-words">{{ $user->program }}</span>
                    </div>
                </div>

                <!-- Errors -->
                @if ($errors->any())
                    <div class="bg-destructive/10 border-l-4 border-destructive p-3.5 rounded-r-xl" role="alert">
                        <p class="text-sm text-destructive font-bold">{{ $errors->first() }}</p>
                    </div>
                @endif

                <!-- Academic Info Form + Review Modal -->
                <div
                    x-data="{
                        isIrregular: @js((string) old('is_irregular', $user->is_irregular ? '1' : '0')),
                        yearSection: @js((string) old('year_section', $user->section ?? '')),
                        yearLevel: @js((string) old('year_level', $user->year_level ?? '')),
                        showReviewModal: false,
                        isReviewing: false,
                        isSubmitting: false,
                        reviewError: '',
                        reviewSummary: null,
                        sanitizeYearSection(el) {
                            let v = (el.value || '').replace(/[^0-9-]/g, '');
                            const firstHyphen = v.indexOf('-');
                            if (firstHyphen !== -1) {
                                v = v.slice(0, firstHyphen + 1) + v.slice(firstHyphen + 1).replace(/-/g, '');
                            }
                            this.yearSection = v;
                            el.value = v;
                        },
                        async openReview() {
                            if (this.isReviewing || this.isSubmitting) return;
                            const form = this.$refs.confirmationForm;
                            if (form && !form.reportValidity()) {
                                return;
                            }

                            this.reviewError = '';
                            this.isReviewing = true;

                            try {
                                const payload = {
                                    is_irregular: this.isIrregular,
                                };
                                if (this.isIrregular === '0') {
                                    payload.year_section = this.yearSection;
                                } else {
                                    payload.year_level = this.yearLevel;
                                }

                                const csrf = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
                                const res = await fetch(@js(route('student.section-confirmation.review')), {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-CSRF-TOKEN': csrf,
                                    },
                                    body: JSON.stringify(payload),
                                });

                                const data = await res.json().catch(() => ({}));
                                if (res.status === 409 && data.redirect) {
                                    window.location.assign(data.redirect);
                                    return;
                                }

                                if (!res.ok || !data.valid) {
                                    const firstFieldErr = data.errors ? Object.values(data.errors).flat()[0] : null;
                                    this.reviewError = firstFieldErr || data.message || 'Please check your academic details and try again.';
                                    return;
                                }

                                this.reviewSummary = data.summary;
                                this.showReviewModal = true;
                                this.$nextTick(() => {
                                    this.$refs.goBackBtn?.focus();
                                });
                            } catch (e) {
                                this.reviewError = 'Unable to verify your academic details right now. Please try again.';
                            } finally {
                                this.isReviewing = false;
                            }
                        },
                        closeReview() {
                            if (this.isSubmitting) return;
                            this.showReviewModal = false;
                            this.$nextTick(() => {
                                this.$refs.reviewTriggerBtn?.focus();
                            });
                        },
                        submitFinal() {
                            if (this.isSubmitting) return;
                            this.isSubmitting = true;
                            this.$refs.confirmationForm.submit();
                        }
                    }"
                    @keydown.escape.window="if (showReviewModal) closeReview()"
                >
                    <div x-show="reviewError" x-cloak class="mb-4 bg-destructive/10 border-l-4 border-destructive p-3.5 rounded-r-xl" role="alert">
                        <p class="text-sm text-destructive font-bold" x-text="reviewError"></p>
                    </div>

                    <form
                        x-ref="confirmationForm"
                        action="{{ route('student.section-confirmation.store') }}"
                        method="POST"
                        @submit.prevent="openReview()"
                        class="space-y-5"
                    >
                        @csrf

                        <p class="text-xs text-foreground/50 -mt-2 mb-2">
                            <span class="text-destructive font-bold" aria-hidden="true">*</span> Required field
                        </p>

                        <!-- Student Classification: Regular vs Irregular -->
                        <div class="space-y-2">
                            <span class="block text-sm font-bold text-foreground label-required">
                                Student Classification
                            </span>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <label class="flex items-center gap-3 p-3.5 rounded-xl border cursor-pointer transition-colors"
                                       :class="isIrregular === '0' ? 'border-primary bg-primary/5' : 'border-border hover:bg-muted/30'">
                                    <input type="radio" name="is_irregular" value="0" x-model="isIrregular" class="text-primary focus:ring-primary/20" required>
                                    <span class="text-sm font-semibold text-foreground">Regular</span>
                                </label>
                                <label class="flex items-center gap-3 p-3.5 rounded-xl border cursor-pointer transition-colors"
                                       :class="isIrregular === '1' ? 'border-primary bg-primary/5' : 'border-border hover:bg-muted/30'">
                                    <input type="radio" name="is_irregular" value="1" x-model="isIrregular" class="text-primary focus:ring-primary/20" required>
                                    <span class="text-sm font-semibold text-foreground">Irregular</span>
                                </label>
                            </div>
                            <x-input-error class="mt-1 text-sm" :messages="$errors->get('is_irregular')" />
                        </div>

                        <!-- Regular Student: YEAR-SECTION Input -->
                        <div x-show="isIrregular === '0'" x-cloak>
                            <label for="year_section" class="block text-sm font-bold text-foreground mb-2 label-required">
                                Current Year and Section (YEAR-SECTION)
                            </label>
                            <input
                                id="year_section"
                                name="year_section"
                                type="text"
                                x-model="yearSection"
                                @input="sanitizeYearSection($el)"
                                :required="isIrregular === '0'"
                                :disabled="isIrregular !== '0'"
                                pattern="[1-4]-[0-9]+"
                                placeholder="e.g. 2-1"
                                title="Enter your numeric year and section in YEAR-SECTION format (e.g. 1-1, 2-1, 3-2)."
                                class="input-field w-full text-sm sm:text-base font-semibold py-3 @error('year_section') border-destructive ring-1 ring-destructive @enderror"
                            />
                            <p class="text-xs text-foreground/60 mt-1.5">
                                Use numeric <strong>YEAR-SECTION</strong> format (examples: <code>1-1</code>, <code>2-1</code>, <code>3-2</code>, <code>4-1</code>).
                            </p>
                            <x-input-error class="mt-1 text-sm" :messages="$errors->get('year_section')" />
                        </div>

                        <!-- Irregular Student: Year Level Only (Section Not Required) -->
                        <div x-show="isIrregular === '1'" x-cloak>
                            <label for="year_level" class="block text-sm font-bold text-foreground mb-2 label-required">
                                Current Academic Year Level
                            </label>
                            <select
                                id="year_level"
                                name="year_level"
                                x-model="yearLevel"
                                :required="isIrregular === '1'"
                                :disabled="isIrregular !== '1'"
                                class="input-field w-full text-sm sm:text-base font-semibold py-3 cursor-pointer @error('year_level') border-destructive ring-1 ring-destructive @enderror"
                            >
                                <option value="">-- Select your current year level --</option>
                                @foreach (['1st' => '1st Year', '2nd' => '2nd Year', '3rd' => '3rd Year', '4th' => '4th Year'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('year_level', $user->year_level) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <p class="text-xs text-foreground/60 mt-1.5">
                                Irregular students do not have a fixed section. Your assigned inventory form will follow your completed inventory history.
                            </p>
                            <x-input-error class="mt-1 text-sm" :messages="$errors->get('year_level')" />
                        </div>

                        <div class="pt-1">
                            <button
                                x-ref="reviewTriggerBtn"
                                type="submit"
                                :disabled="isReviewing || isSubmitting"
                                class="btn-primary w-full py-3 text-sm font-bold flex items-center justify-center gap-2 cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
                            >
                                <span x-text="isReviewing ? 'Checking Details...' : 'Review Details'">Review Details</span>
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                                </svg>
                            </button>
                        </div>
                    </form>

                    <!-- Review & Final Confirmation Modal -->
                    <div
                        x-show="showReviewModal"
                        x-cloak
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="confirm-review-modal-title"
                        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs"
                    >
                        <div
                            @click.outside="closeReview()"
                            class="bg-white w-full max-w-md rounded-2xl border border-border shadow-xl p-5 sm:p-6 space-y-4 max-h-[90dvh] overflow-y-auto"
                        >
                            <div class="space-y-1">
                                <h2 id="confirm-review-modal-title" class="font-heading text-lg sm:text-xl font-bold text-foreground">
                                    Review Your Academic Information
                                </h2>
                                <p class="text-xs sm:text-sm text-foreground/70">
                                    Please verify your details below before saving.
                                </p>
                            </div>

                            <dl class="rounded-xl border border-border bg-muted/25 divide-y divide-border text-sm">
                                <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                                    <dt class="text-foreground/65 font-medium">Academic Year</dt>
                                    <dd class="font-bold text-foreground text-right" x-text="reviewSummary?.academic_year || '—'"></dd>
                                </div>
                                <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                                    <dt class="text-foreground/65 font-medium">Classification</dt>
                                    <dd class="font-bold text-foreground text-right" x-text="reviewSummary?.classification || '—'"></dd>
                                </div>
                                <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                                    <dt class="text-foreground/65 font-medium">Actual Year Level</dt>
                                    <dd class="font-bold text-foreground text-right" x-text="reviewSummary?.actual_year_label || '—'"></dd>
                                </div>
                                <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                                    <dt class="text-foreground/65 font-medium">Section</dt>
                                    <dd class="font-bold text-foreground text-right" x-text="reviewSummary?.section_display || '—'"></dd>
                                </div>
                                <div class="flex items-center justify-between gap-3 px-4 py-2.5 bg-primary/5">
                                    <dt class="text-primary font-semibold">Assigned Inventory Form</dt>
                                    <dd class="font-bold text-primary text-right" x-text="reviewSummary?.assigned_inventory_year_label || '—'"></dd>
                                </div>
                            </dl>

                            <div class="rounded-xl border border-warning-border bg-warning-subtle px-3.5 py-2.5 text-xs text-warning-foreground leading-relaxed" role="note">
                                <strong>Important:</strong> Once confirmed, your academic information cannot be changed through this confirmation page. Contact the Guidance Office if any corrections are needed later.
                            </div>

                            <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2.5 pt-1">
                                <button
                                    x-ref="goBackBtn"
                                    type="button"
                                    @click="closeReview()"
                                    :disabled="isSubmitting"
                                    class="btn-secondary min-h-[44px] px-4 py-2.5 text-sm font-semibold cursor-pointer disabled:opacity-60"
                                >
                                    Go Back and Edit
                                </button>
                                <button
                                    type="button"
                                    @click="submitFinal()"
                                    :disabled="isSubmitting"
                                    class="btn-primary min-h-[44px] px-4 py-2.5 text-sm font-bold cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
                                >
                                    <span x-text="isSubmitting ? 'Saving...' : 'Confirm Details'">Confirm Details</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Helpful Note -->
                <p class="text-sm text-center text-foreground/60">
                    Need help updating your academic status? Please contact the Guidance Counseling Office.
                </p>
            </div>

            <!-- Logout option for the student -->
            <div class="text-center">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="inline-flex items-center justify-center min-h-[44px] px-4 text-sm text-foreground/60 hover:text-primary transition-colors underline font-medium cursor-pointer">
                        Log out of this account
                    </button>
                </form>
            </div>

        </div>

    </body>
</html>
