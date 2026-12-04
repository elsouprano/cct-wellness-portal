import './bootstrap';
import Alpine from 'alpinejs';
import SignaturePad from 'signature_pad';
import Swal from 'sweetalert2';

window.Alpine = Alpine;
window.SignaturePad = SignaturePad;
window.Swal = Swal;

Alpine.start();

document.addEventListener('DOMContentLoaded', () => {
    const loginForm = document.getElementById('login-form');
    const submitBtn = document.getElementById('login-submit-btn');

    if (loginForm && submitBtn) {
        loginForm.addEventListener('submit', async (e) => {
            e.preventDefault();

            // Disable button and show loading state
            submitBtn.disabled = true;
            const originalBtnHtml = submitBtn.innerHTML;
            submitBtn.innerHTML = `
                <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white inline-block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <span>Logging in...</span>
            `;

            // Clear previous errors
            document.querySelectorAll('.text-sm.text-red-600.space-y-1, .text-sm.text-red-600').forEach(el => el.remove());

            try {
                const formData = new FormData(loginForm);
                const tokenMeta = document.querySelector('meta[name="csrf-token"]');
                const csrfToken = tokenMeta ? tokenMeta.getAttribute('content') : '';

                const response = await fetch(loginForm.action, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    }
                });

                const data = await response.json();

                if (response.ok && data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Logged in successfully',
                        text: 'Redirecting to your dashboard...',
                        showConfirmButton: false,
                        timer: 2000,
                        timerProgressBar: true,
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        color: 'var(--color-foreground, #0f172a)',
                        confirmButtonColor: '#8b1014', // Maroon theme color
                        iconColor: '#8b1014'
                    }).then(() => {
                        window.location.href = data.redirect || '/portal/dashboard';
                    });
                } else {
                    // Restore button state
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalBtnHtml;

                    // Handle validation errors
                    if (data.errors) {
                        for (const [field, messages] of Object.entries(data.errors)) {
                            const inputField = document.getElementById(field);
                            if (inputField) {
                                const errorDiv = document.createElement('div');
                                errorDiv.className = 'text-sm text-red-600 space-y-1 mt-1';
                                messages.forEach(msg => {
                                    const p = document.createElement('p');
                                    p.textContent = msg;
                                    errorDiv.appendChild(p);
                                });
                                inputField.parentNode.appendChild(errorDiv);
                            }
                        }
                    } else if (data.message) {
                        const errorDiv = document.createElement('div');
                        errorDiv.className = 'text-sm text-red-600 mb-2 text-center';
                        errorDiv.textContent = data.message;
                        submitBtn.parentNode.insertBefore(errorDiv, submitBtn);
                    }
                }
            } catch (error) {
                console.error('Login error:', error);
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalBtnHtml;
                
                const errorDiv = document.createElement('div');
                errorDiv.className = 'text-sm text-red-600 mb-2 text-center';
                errorDiv.textContent = 'Unable to connect to the server. Please try again.';
                submitBtn.parentNode.insertBefore(errorDiv, submitBtn);
            }
        });
    }

    // Delegated listener for logout forms
    document.addEventListener('submit', async (e) => {
        const form = e.target;
        if (form.tagName === 'FORM' && form.action.includes('/logout')) {
            e.preventDefault();

            const submitBtn = form.querySelector('button[type="submit"]') || form.querySelector('input[type="submit"]');
            if (submitBtn) submitBtn.disabled = true;

            try {
                const tokenMeta = document.querySelector('meta[name="csrf-token"]');
                const csrfToken = tokenMeta ? tokenMeta.getAttribute('content') : '';

                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    }
                });

                const data = await response.json();

                if (response.ok && data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Logged out successfully',
                        text: 'Redirecting to the login page...',
                        showConfirmButton: false,
                        timer: 2000,
                        timerProgressBar: true,
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        color: 'var(--color-foreground, #0f172a)',
                        confirmButtonColor: '#8b1014', // Maroon theme color
                        iconColor: '#8b1014'
                    }).then(() => {
                        window.location.href = data.redirect || '/login';
                    });
                } else {
                    form.submit();
                }
            } catch (error) {
                console.error('Logout error:', error);
                form.submit();
            }
        }
    });

    initSessionInactivityMonitor();
});

function initSessionInactivityMonitor() {
    const modal = document.getElementById('session-inactivity-monitor');
    if (!modal) return;

    const timeoutSeconds = parseInt(modal.dataset.timeoutSeconds || '900', 10);
    const warningSeconds = parseInt(modal.dataset.warningSeconds || '60', 10);
    const heartbeatUrl = modal.dataset.heartbeatUrl;
    const logoutUrl = modal.dataset.logoutUrl;
    const loginUrl = modal.dataset.loginUrl || '/login';
    const scopeKey = modal.dataset.scopeKey || 'default';

    const countdownEl = document.getElementById('inactivity-countdown');
    const stayBtn = document.getElementById('inactivity-stay-btn');
    const logoutBtn = document.getElementById('inactivity-logout-btn');
    const errorEl = document.getElementById('inactivity-modal-error');

    const storageKey = `cct_wellness_inactivity_${scopeKey}`;
    const heartbeatIntervalMs = 120000; // ~2 minutes
    const activityThrottleMs = 5000;
    const preWarningFlushMs = 15000;

    let lastServerActivityMs = Date.now();
    let lastActivityBroadcastMs = 0;
    let hasRecentInteraction = false;
    let warningOpen = false;
    let heartbeatInFlight = false;
    let loggingOut = false;

    const getCsrfToken = () => {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') || '' : '';
    };

    const setCsrfToken = (token) => {
        if (!token) return;
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) meta.setAttribute('content', token);
        document.querySelectorAll('input[name="_token"]').forEach((input) => {
            input.value = token;
        });
    };

    const readSharedState = () => {
        try {
            const raw = localStorage.getItem(storageKey);
            return raw ? JSON.parse(raw) : {};
        } catch {
            return {};
        }
    };

    const writeSharedState = (patch) => {
        try {
            const next = { ...readSharedState(), ...patch };
            localStorage.setItem(storageKey, JSON.stringify(next));
        } catch {
            // Ignore storage quota/private mode errors
        }
    };

    const showWarning = (remainingSec) => {
        if (!warningOpen) {
            warningOpen = true;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            if (errorEl) {
                errorEl.classList.add('hidden');
                errorEl.textContent = '';
            }
        }
        if (countdownEl) {
            countdownEl.textContent = String(Math.max(0, remainingSec));
        }
    };

    const hideWarning = () => {
        if (!warningOpen) return;
        warningOpen = false;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    };

    const redirectToLogin = () => {
        window.location.href = loginUrl;
    };

    const performLogout = async () => {
        if (loggingOut) return;
        loggingOut = true;
        writeSharedState({ loggedOutAt: Date.now() });

        try {
            const response = await fetch(logoutUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
            });

            if (response.ok) {
                const data = await response.json().catch(() => ({}));
                window.location.href = data.redirect || loginUrl;
                return;
            }
        } catch {
            // Fall through to login redirect
        }

        redirectToLogin();
    };

    const sendHeartbeat = async (isExplicitExtend = false) => {
        if (heartbeatInFlight || loggingOut) return;
        heartbeatInFlight = true;

        if (isExplicitExtend && stayBtn) {
            stayBtn.disabled = true;
        }

        try {
            const response = await fetch(heartbeatUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
            });

            if (response.status === 401 || response.status === 419) {
                writeSharedState({ loggedOutAt: Date.now() });
                redirectToLogin();
                return;
            }

            if (response.ok) {
                const data = await response.json().catch(() => ({}));
                if (data.csrf_token) {
                    setCsrfToken(data.csrf_token);
                }
                const now = Date.now();
                lastServerActivityMs = now;
                hasRecentInteraction = false;
                if (isExplicitExtend) {
                    hideWarning();
                }
                writeSharedState({ lastServerActivityMs: now, hasRecentInteraction: false });
            } else if (isExplicitExtend && errorEl) {
                errorEl.textContent = 'Unable to extend session. Please try again.';
                errorEl.classList.remove('hidden');
            }
        } catch {
            if (isExplicitExtend && errorEl) {
                errorEl.textContent = 'Network error. Please check your connection.';
                errorEl.classList.remove('hidden');
            }
        } finally {
            heartbeatInFlight = false;
            if (isExplicitExtend && stayBtn) {
                stayBtn.disabled = false;
            }
        }
    };

    const recordUserActivity = () => {
        if (document.hidden || warningOpen || loggingOut) return;

        const now = Date.now();
        if (now - lastActivityBroadcastMs < activityThrottleMs) return;

        lastActivityBroadcastMs = now;
        hasRecentInteraction = true;
        writeSharedState({ hasRecentInteraction: true, lastInteractionAt: now });
    };

    ['keydown', 'mousedown', 'pointerdown', 'scroll', 'touchstart', 'mousemove'].forEach((eventName) => {
        window.addEventListener(eventName, recordUserActivity, { passive: true });
    });

    window.addEventListener('storage', (event) => {
        if (event.key !== storageKey || !event.newValue) return;
        try {
            const state = JSON.parse(event.newValue);
            if (state.loggedOutAt && state.loggedOutAt >= lastServerActivityMs - 5000) {
                loggingOut = true;
                redirectToLogin();
                return;
            }
            if (typeof state.lastServerActivityMs === 'number' && state.lastServerActivityMs > lastServerActivityMs) {
                lastServerActivityMs = state.lastServerActivityMs;
                hasRecentInteraction = false;
                hideWarning();
            }
        } catch {
            // Ignore malformed storage data
        }
    });

    if (stayBtn) {
        stayBtn.addEventListener('click', () => sendHeartbeat(true));
    }

    if (logoutBtn) {
        logoutBtn.addEventListener('click', () => performLogout());
    }

    // Initialize shared server-activity timestamp on page load (server already recorded this request)
    writeSharedState({ lastServerActivityMs, hasRecentInteraction: false });

    setInterval(() => {
        if (loggingOut) return;

        const shared = readSharedState();
        if (typeof shared.lastServerActivityMs === 'number' && shared.lastServerActivityMs > lastServerActivityMs) {
            lastServerActivityMs = shared.lastServerActivityMs;
            hasRecentInteraction = false;
            hideWarning();
        }

        const now = Date.now();
        const serverIdleMs = now - lastServerActivityMs;
        const timeoutMs = timeoutSeconds * 1000;
        const warningThresholdMs = Math.max(0, timeoutSeconds - warningSeconds) * 1000;

        if (serverIdleMs >= timeoutMs) {
            performLogout();
            return;
        }

        // Flush one heartbeat shortly before the warning window if the user recently interacted
        if (!document.hidden && !warningOpen && hasRecentInteraction) {
            const shouldPeriodicBeat = serverIdleMs >= heartbeatIntervalMs;
            const shouldPreWarningFlush = serverIdleMs >= Math.max(0, warningThresholdMs - preWarningFlushMs);
            if (shouldPeriodicBeat || shouldPreWarningFlush) {
                sendHeartbeat(false);
                return;
            }
        }

        if (serverIdleMs >= warningThresholdMs) {
            const remainingSec = Math.ceil((timeoutMs - serverIdleMs) / 1000);
            showWarning(remainingSec);
            return;
        }

        hideWarning();
    }, 1000);
}
