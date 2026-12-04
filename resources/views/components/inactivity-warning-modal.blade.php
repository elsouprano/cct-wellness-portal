@php
    $user = Auth::user();
    $timeoutSeconds = \App\Http\Middleware\EnforceSessionInactivity::timeoutForRole($user?->role);
    $warningSeconds = \App\Http\Middleware\EnforceSessionInactivity::warningLeadSeconds();
    $scopeKey = $user ? substr(hash('sha256', (string) $user->getAuthIdentifier()), 0, 16) : '';
@endphp

@if ($user)
    <div
        id="session-inactivity-monitor"
        data-timeout-seconds="{{ $timeoutSeconds }}"
        data-warning-seconds="{{ $warningSeconds }}"
        data-heartbeat-url="{{ route('session.heartbeat') }}"
        data-logout-url="{{ route('logout') }}"
        data-login-url="{{ route('login') }}"
        data-scope-key="{{ $scopeKey }}"
        role="dialog"
        aria-modal="true"
        aria-labelledby="inactivity-modal-title"
        aria-describedby="inactivity-modal-desc"
        class="fixed inset-0 z-[110] hidden items-center justify-center p-4"
    >
        <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs"></div>

        <div class="relative bg-white rounded-3xl overflow-hidden shadow-2xl w-full max-w-md border border-border p-6 sm:p-8">
            <div class="flex items-center gap-3.5 mb-3">
                <div class="w-10 h-10 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
                <h3 id="inactivity-modal-title" class="text-xl font-heading font-bold text-foreground">
                    Session Expiring Soon
                </h3>
            </div>

            <p id="inactivity-modal-desc" class="text-foreground/75 text-sm leading-relaxed mb-4">
                You have been inactive for a while. For your security, you will be automatically logged out in
                <span id="inactivity-countdown" class="font-bold text-[#8B1C1C] tabular-nums">60</span>
                seconds.
            </p>

            <p id="inactivity-modal-error" class="hidden text-xs font-medium text-destructive mb-4" role="alert"></p>

            <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2.5 pt-4 border-t border-border/60">
                <button
                    id="inactivity-logout-btn"
                    type="button"
                    class="px-4 py-2.5 rounded-xl border border-border text-sm font-semibold text-foreground/80 hover:bg-muted transition-colors cursor-pointer"
                >
                    Log Out Now
                </button>
                <button
                    id="inactivity-stay-btn"
                    type="button"
                    class="px-5 py-2.5 rounded-xl bg-[#8B1C1C] hover:bg-[#6B0C0F] text-white text-sm font-bold shadow-sm transition-colors cursor-pointer"
                >
                    Stay Logged In
                </button>
            </div>
        </div>
    </div>
@endif
