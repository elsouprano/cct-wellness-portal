import './bootstrap';
import Alpine from 'alpinejs';
import SignaturePad from 'signature_pad';
import Swal from 'sweetalert2';

window.Alpine = Alpine;
window.SignaturePad = SignaturePad;
window.Swal = Swal;

function getCssToken(name, fallback) {
    const value = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    return value || fallback;
}

window.academicYearField = function (initialValue = '') {
    return {
        value: String(initialValue ?? ''),
        error: '',
        sanitize(el) {
            let v = (el.value || '').replace(/[^0-9-]/g, '');
            const firstHyphen = v.indexOf('-');
            if (firstHyphen !== -1) {
                v = v.slice(0, firstHyphen + 1) + v.slice(firstHyphen + 1).replace(/-/g, '');
            }
            v = v.slice(0, 9);
            this.value = v;
            el.value = v;
            this.validate(el, false);
        },
        validate(el, showOnEmpty = true) {
            const v = (this.value || '').trim();
            if (!v) {
                this.error = showOnEmpty ? 'Academic year is required (e.g. 2026-2027).' : '';
                el.setCustomValidity(this.error);
                return this.error === '';
            }
            const match = /^(\d{4})-(\d{4})$/.exec(v);
            if (!match) {
                this.error = 'Academic year must be in YYYY-YYYY format (e.g. 2026-2027).';
                el.setCustomValidity(this.error);
                return false;
            }
            const startYear = parseInt(match[1], 10);
            const endYear = parseInt(match[2], 10);
            if (endYear !== startYear + 1) {
                this.error = 'The ending year must be exactly one year after the starting year (e.g. 2026-2027).';
                el.setCustomValidity(this.error);
                return false;
            }
            this.error = '';
            el.setCustomValidity('');
            return true;
        },
    };
};

/**
 * Reusable client-side paginator for small server-rendered collections.
 * Syncs ?page= and ?limit= with URL query params and handles back/forward navigation.
 */
window.clientPaginator = function ({
    total = 0,
    defaultLimit = 10,
    pageParam = 'page',
    limitParam = 'limit',
    allowedLimits = [10, 20, 50],
} = {}) {
    return {
        total: Number(total) || 0,
        page: 1,
        limit: Number(defaultLimit) || 10,
        pageParam,
        limitParam,
        allowedLimits,
        loading: false,

        init() {
            this.readFromUrl();
            window.addEventListener('popstate', () => {
                this.readFromUrl();
            });
        },

        readFromUrl() {
            const params = new URLSearchParams(window.location.search);
            const rawLimit = parseInt(params.get(this.limitParam), 10);
            if (this.allowedLimits.includes(rawLimit)) {
                this.limit = rawLimit;
            }
            const rawPage = parseInt(params.get(this.pageParam), 10);
            this.page = Number.isFinite(rawPage) ? this.clampPage(rawPage) : 1;
        },

        get totalPages() {
            return Math.max(1, Math.ceil(this.total / this.limit));
        },

        clampPage(target) {
            const n = parseInt(target, 10);
            if (!Number.isFinite(n) || n < 1) return 1;
            if (n > this.totalPages) return this.totalPages;
            return n;
        },

        get startIndex() {
            return (this.page - 1) * this.limit;
        },

        get endIndex() {
            return Math.min(this.total, this.startIndex + this.limit);
        },

        get fromItem() {
            return this.total === 0 ? 0 : this.startIndex + 1;
        },

        get toItem() {
            return this.endIndex;
        },

        isVisible(index) {
            return index >= this.startIndex && index < this.endIndex;
        },

        get visiblePages() {
            const total = this.totalPages;
            const current = this.page;
            const delta = 1;
            const pages = [];
            for (let i = 1; i <= total; i++) {
                if (i === 1 || i === total || (i >= current - delta && i <= current + delta)) {
                    pages.push(i);
                } else if (pages[pages.length - 1] !== '...') {
                    pages.push('...');
                }
            }
            return pages;
        },

        goTo(target) {
            const next = this.clampPage(target);
            if (next === this.page) return;
            this.page = next;
            this.syncUrl();
        },

        setLimit(newLimit) {
            const parsed = parseInt(newLimit, 10);
            if (!this.allowedLimits.includes(parsed)) return;
            this.limit = parsed;
            this.page = 1;
            this.syncUrl();
        },

        syncUrl() {
            const url = new URL(window.location.href);
            url.searchParams.set(this.pageParam, String(this.page));
            url.searchParams.set(this.limitParam, String(this.limit));
            window.history.pushState({}, '', url.toString());
        },
    };
};

Alpine.start();

window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        window.location.reload();
    }
});

document.addEventListener('DOMContentLoaded', () => {
    const loginForm = document.getElementById('login-form');
    const submitBtn = document.getElementById('login-submit-btn');

    if (loginForm && submitBtn) {
        loginForm.addEventListener('submit', async (e) => {
            e.preventDefault();

            submitBtn.disabled = true;
            const originalBtnHtml = submitBtn.innerHTML;
            submitBtn.innerHTML = `
                <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-on-primary inline-block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <span>Signing in...</span>
            `;

            document.querySelectorAll('.text-sm.text-destructive.space-y-1, .text-sm.text-destructive, .text-sm.text-red-600.space-y-1, .text-sm.text-red-600').forEach(el => el.remove());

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
                    const primaryColor = getCssToken('--color-primary', 'rgb(127 29 29)');
                    const foregroundColor = getCssToken('--color-foreground', 'rgb(28 25 23)');
                    Swal.fire({
                        icon: 'success',
                        title: 'Signed in',
                        text: 'Opening your dashboard...',
                        showConfirmButton: false,
                        timer: 1800,
                        timerProgressBar: true,
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        color: foregroundColor,
                        confirmButtonColor: primaryColor,
                        iconColor: primaryColor
                    }).then(() => {
                        window.location.replace(data.redirect || '/dashboard');
                    });
                } else {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalBtnHtml;

                    if (data.errors) {
                        for (const [field, messages] of Object.entries(data.errors)) {
                            const inputField = document.getElementById(field);
                            if (inputField) {
                                const errorDiv = document.createElement('div');
                                errorDiv.className = 'text-sm text-destructive space-y-1 mt-1';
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
                        errorDiv.className = 'text-sm text-destructive mb-2 text-center';
                        errorDiv.textContent = data.message;
                        submitBtn.parentNode.insertBefore(errorDiv, submitBtn);
                    }
                }
            } catch (error) {
                console.error('Login error:', error);
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalBtnHtml;

                const errorDiv = document.createElement('div');
                errorDiv.className = 'text-sm text-destructive mb-2 text-center';
                errorDiv.textContent = 'Unable to connect to the server. Please try again.';
                submitBtn.parentNode.insertBefore(errorDiv, submitBtn);
            }
        });
    }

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
                    const primaryColor = getCssToken('--color-primary', 'rgb(127 29 29)');
                    const foregroundColor = getCssToken('--color-foreground', 'rgb(28 25 23)');
                    Swal.fire({
                        icon: 'success',
                        title: 'Signed out',
                        text: 'Returning to sign-in page...',
                        showConfirmButton: false,
                        timer: 1800,
                        timerProgressBar: true,
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        color: foregroundColor,
                        confirmButtonColor: primaryColor,
                        iconColor: primaryColor
                    }).then(() => {
                        window.location.replace(data.redirect || '/login');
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
