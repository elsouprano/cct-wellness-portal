<div
    x-data="actionPasswordConfirmModal()"
    x-init="initModal()"
>
    <template x-teleport="body">
        <div
            x-show="open"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="action-pw-confirm-title"
            class="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs"
        >
            <div
                @click.outside="if (!verifying) cancel()"
                class="bg-white w-full max-w-md rounded-2xl border border-border shadow-xl p-5 sm:p-6 space-y-4 max-h-[90dvh] overflow-y-auto"
            >
                <div class="space-y-1.5">
                    <h2 id="action-pw-confirm-title" class="font-heading text-lg font-bold text-foreground" x-text="title">
                        Confirm Sensitive Action
                    </h2>
                    <p class="text-sm text-foreground/75 leading-relaxed" x-text="message">
                        Please enter your current password to verify and continue.
                    </p>
                </div>

                <form @submit.prevent="verifyAndContinue()" class="space-y-4">
                    <div>
                        <label for="action_confirm_password_input" class="block text-sm font-semibold text-foreground mb-1.5">
                            Current Password
                        </label>
                        <div class="relative">
                            <input
                                x-ref="passwordInput"
                                id="action_confirm_password_input"
                                :type="showPassword ? 'text' : 'password'"
                                x-model="password"
                                autocomplete="current-password"
                                required
                                class="input-field w-full min-h-[44px] pr-11 text-sm"
                                :class="error ? 'border-destructive ring-1 ring-destructive' : ''"
                                placeholder="Enter your current password"
                            />
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                :aria-pressed="showPassword.toString()"
                                :aria-label="showPassword ? 'Hide password' : 'Show password'"
                                class="absolute inset-y-0 right-0 w-11 min-h-[44px] flex items-center justify-center text-foreground/50 hover:text-primary transition-colors cursor-pointer"
                            >
                                <svg x-show="!showPassword" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <svg x-show="showPassword" x-cloak class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                </svg>
                            </button>
                        </div>
                        <p x-show="error" x-cloak x-text="error" class="mt-1.5 text-xs font-semibold text-destructive" role="alert"></p>
                    </div>

                    <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2.5 pt-1">
                        <button
                            type="button"
                            @click="cancel()"
                            :disabled="verifying"
                            class="btn-secondary min-h-[44px] px-4 py-2 text-sm font-semibold cursor-pointer disabled:opacity-60"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="verifying"
                            class="btn-primary min-h-[44px] px-4 py-2 text-sm font-bold cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
                        >
                            <span x-text="verifying ? 'Verifying...' : 'Verify and Continue'">Verify and Continue</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>

<script nonce="{{ $cspNonce ?? '' }}">
function actionPasswordConfirmModal() {
    return {
        open: false,
        verifying: false,
        showPassword: false,
        title: 'Confirm Sensitive Action',
        message: 'Please enter your current password to verify and continue.',
        actionKey: '',
        password: '',
        error: '',
        pendingForm: null,
        pendingLink: null,
        lastTriggerEl: null,

        initModal() {
            if (window.__actionPasswordModalInstance) {
                window.__actionPasswordModalInstance = this;
                return;
            }
            window.__actionPasswordModalInstance = this;

            document.addEventListener('submit', (e) => {
                const inst = window.__actionPasswordModalInstance;
                if (!inst) return;
                const form = e.target;
                if (!(form instanceof HTMLFormElement)) return;
                if (!form.hasAttribute('data-confirm-password')) return;
                if (form.dataset.passwordVerifiedSubmit === '1') {
                    delete form.dataset.passwordVerifiedSubmit;
                    return;
                }
                if (typeof form.reportValidity === 'function' && !form.reportValidity()) {
                    return;
                }
                e.preventDefault();
                e.stopImmediatePropagation();
                inst.openForForm(form, document.activeElement);
            }, true);

            document.addEventListener('click', (e) => {
                const inst = window.__actionPasswordModalInstance;
                if (!inst) return;
                const link = e.target instanceof Element ? e.target.closest('a[data-confirm-password]') : null;
                if (!link) return;
                e.preventDefault();
                e.stopImmediatePropagation();
                inst.openForLink(link);
            }, true);

            document.addEventListener('keydown', (e) => {
                const inst = window.__actionPasswordModalInstance;
                if (!inst || !inst.open) return;
                if (e.key === 'Escape') {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    if (!inst.verifying) {
                        inst.cancel();
                    }
                }
            }, true);
        },

        openForForm(form, triggerEl = null) {
            this.pendingForm = form;
            this.pendingLink = null;
            this.lastTriggerEl = triggerEl;
            this.actionKey = form.dataset.confirmAction || '';
            this.title = form.dataset.confirmTitle || 'Confirm Sensitive Action';
            this.message = form.dataset.confirmMessage || 'Please enter your current password to authorize this action.';
            this.password = '';
            this.showPassword = false;
            this.error = '';
            this.open = true;
            this.$nextTick(() => this.$refs.passwordInput?.focus());
        },

        openForLink(link) {
            this.pendingForm = null;
            this.pendingLink = link;
            this.lastTriggerEl = link;
            this.actionKey = link.dataset.confirmAction || '';
            this.title = link.dataset.confirmTitle || 'Confirm Sensitive Action';
            this.message = link.dataset.confirmMessage || 'Please enter your current password to authorize this action.';
            this.password = '';
            this.showPassword = false;
            this.error = '';
            this.open = true;
            this.$nextTick(() => this.$refs.passwordInput?.focus());
        },

        cancel() {
            if (this.verifying) return;
            this.open = false;
            this.password = '';
            this.showPassword = false;
            this.error = '';
            this.pendingForm = null;
            this.pendingLink = null;
            this.$nextTick(() => {
                if (this.lastTriggerEl && typeof this.lastTriggerEl.focus === 'function') {
                    this.lastTriggerEl.focus();
                }
            });
        },

        async verifyAndContinue() {
            if (this.verifying) return;
            if (!this.password) {
                this.error = 'Please enter your current password.';
                this.$nextTick(() => this.$refs.passwordInput?.focus());
                return;
            }

            this.verifying = true;
            this.error = '';

            try {
                const csrf = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
                const res = await fetch(@js(route('action-password-confirm.store')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify({
                        password: this.password,
                        action_key: this.actionKey,
                    }),
                });

                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.verified || !data.confirm_token) {
                    const errMsg = data.errors ? Object.values(data.errors).flat()[0] : null;
                    this.error = errMsg || data.message || 'The provided password is incorrect.';
                    this.$nextTick(() => this.$refs.passwordInput?.focus());
                    return;
                }

                const token = data.confirm_token;
                const form = this.pendingForm;
                const link = this.pendingLink;
                this.open = false;
                this.password = '';
                this.showPassword = false;

                if (form) {
                    let hidden = form.querySelector('input[name="confirm_token"]');
                    if (!hidden) {
                        hidden = document.createElement('input');
                        hidden.type = 'hidden';
                        hidden.name = 'confirm_token';
                        form.appendChild(hidden);
                    }
                    hidden.value = token;
                    form.dataset.passwordVerifiedSubmit = '1';
                    form.submit();
                } else if (link) {
                    const url = new URL(link.href, window.location.origin);
                    url.searchParams.set('confirm_token', token);
                    if (link.target === '_blank') {
                        window.open(url.toString(), '_blank', 'noopener');
                    } else {
                        window.location.assign(url.toString());
                    }
                }
            } catch (e) {
                this.error = 'Unable to verify your password right now. Please try again.';
            } finally {
                this.verifying = false;
            }
        }
    };
}
window.actionPasswordConfirmModal = actionPasswordConfirmModal;
</script>
