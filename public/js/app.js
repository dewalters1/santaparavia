/**
 * public/js/app.js
 *
 * Global JavaScript for Santa Paravia and Fiumaccio.
 * No external dependencies required — vanilla JS only.
 */

(function () {
    'use strict';

    // ── Mobile nav toggle ───────────────────────────────────────────────────
    const navToggle = document.querySelector('.nav-toggle');
    const mainNav   = document.querySelector('.main-nav');

    if (navToggle && mainNav) {
        navToggle.addEventListener('click', function () {
            const isOpen = mainNav.classList.toggle('nav-open');
            navToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });

        // Close nav on outside click
        document.addEventListener('click', function (e) {
            if (!navToggle.contains(e.target) && !mainNav.contains(e.target)) {
                mainNav.classList.remove('nav-open');
                navToggle.setAttribute('aria-expanded', 'false');
            }
        });
    }

    // ── Password visibility toggles ─────────────────────────────────────────
    document.querySelectorAll('.btn-toggle-password').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetId = this.dataset.target;
            const input    = document.getElementById(targetId);
            if (!input) return;

            const isHidden = input.type === 'password';
            input.type     = isHidden ? 'text' : 'password';
            this.textContent = isHidden ? '🙈' : '👁';
            this.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        });
    });

    // ── Auto-dismiss alerts after 8 seconds ─────────────────────────────────
    document.querySelectorAll('.alert').forEach(function (alert) {
        // Only auto-dismiss success/info alerts, not errors/warnings
        if (alert.classList.contains('alert-success') || alert.classList.contains('alert-info')) {
            setTimeout(function () {
                alert.style.transition = 'opacity .5s';
                alert.style.opacity    = '0';
                setTimeout(function () { alert.remove(); }, 500);
            }, 8000);
        }
    });

    // ── CSRF token helper ────────────────────────────────────────────────────
    // Adds X-CSRF-Token header to all fetch() calls automatically
    // when the token meta tag is present.
    const csrfMeta  = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : null;

    if (csrfToken) {
        const origFetch = window.fetch;
        window.fetch    = function (input, init) {
            init = init || {};
            init.headers = Object.assign({ 'X-CSRF-Token': csrfToken }, init.headers || {});
            return origFetch(input, init);
        };
    }

    // ── Confirm dialogs for delete/danger buttons ────────────────────────────
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (e) {
            if (!confirm(this.dataset.confirm)) {
                e.preventDefault();
            }
        });
    });

    // ── OTP input: auto-advance cursor on 6 digits ───────────────────────────
    document.querySelectorAll('.form-input-otp').forEach(function (input) {
        if (input.getAttribute('pattern') !== '\\d{6}') return;

        input.addEventListener('input', function () {
            this.value = this.value.replace(/\D/g, '').substring(0, 6);
            if (this.value.length === 6) {
                // Try to focus the submit button
                const form = this.closest('form');
                if (form) {
                    const btn = form.querySelector('[type=submit]');
                    if (btn) btn.focus();
                }
            }
        });
    });

    // ── Details polyfill indicator: close-all button ─────────────────────────
    // Add a "Collapse all" / "Expand all" toggle above turn chronicle
    const historySection = document.querySelector('.history-turns')?.closest('.game-section');
    if (historySection) {
        const detailsList = historySection.querySelectorAll('details.history-year');
        if (detailsList.length > 1) {
            const toggleBtn = document.createElement('button');
            toggleBtn.type        = 'button';
            toggleBtn.className   = 'btn btn-outline btn-xs';
            toggleBtn.textContent = 'Collapse All';
            toggleBtn.style.marginBottom = '12px';

            toggleBtn.addEventListener('click', function () {
                const allOpen = Array.from(detailsList).every(d => d.open);
                detailsList.forEach(d => d.open = !allOpen);
                this.textContent = allOpen ? 'Expand All' : 'Collapse All';
            });

            const sectionTitle = historySection.querySelector('.section-title');
            if (sectionTitle) {
                sectionTitle.insertAdjacentElement('afterend', toggleBtn);
            }
        }
    }

    // ── Table row click navigation ───────────────────────────────────────────
    document.querySelectorAll('[data-href]').forEach(function (row) {
        row.style.cursor = 'pointer';
        row.addEventListener('click', function (e) {
            if (e.target.tagName === 'A' || e.target.tagName === 'BUTTON') return;
            window.location.href = this.dataset.href;
        });
    });

    // ── Flash message queue indicator ───────────────────────────────────────
    // Show a subtle loading indicator while forms are submitting
    document.querySelectorAll('form:not(#turn-form)').forEach(function (form) {
        form.addEventListener('submit', function () {
            const btn = this.querySelector('[type=submit]');
            if (btn && !btn.dataset.noLoad) {
                btn.dataset.originalText = btn.textContent;
                btn.textContent          = 'Please wait…';
                btn.disabled             = true;

                // Safety valve: re-enable after 15s to avoid permanent lock
                setTimeout(function () {
                    if (btn.disabled) {
                        btn.disabled    = false;
                        btn.textContent = btn.dataset.originalText;
                    }
                }, 15000);
            }
        });
    });

    // ── Local timezone: upgrade all <time data-local> elements ──────────────
    // The server renders UTC fallback text inside every <time data-local>.
    // We replace it with the user's local timezone equivalent on page load.
    (function () {
        var nodes = document.querySelectorAll('time[data-local]');
        if (!nodes.length) return;

        var dateFmt = new Intl.DateTimeFormat(undefined, {
            year: 'numeric', month: 'short', day: 'numeric',
            hour: '2-digit', minute: '2-digit'
        });
        var dateOnlyFmt = new Intl.DateTimeFormat(undefined, {
            year: 'numeric', month: 'short', day: 'numeric'
        });

        function relativeLabel(ms) {
            var diff = (Date.now() - ms) / 1000;
            if (diff < 60)     return 'just now';
            if (diff < 3600)   return Math.floor(diff / 60)   + ' minutes ago';
            if (diff < 86400)  return Math.floor(diff / 3600) + ' hours ago';
            if (diff < 604800) return Math.floor(diff / 86400) + ' days ago';
            return dateOnlyFmt.format(new Date(ms));
        }

        nodes.forEach(function (el) {
            var iso = el.getAttribute('datetime');
            if (!iso) return;
            var ms = Date.parse(iso);
            if (isNaN(ms)) return;

            var mode = el.getAttribute('data-local');
            if (mode === 'relative') {
                el.textContent = relativeLabel(ms);
                el.title = dateFmt.format(new Date(ms));
            } else {
                // datetime mode — show full local date+time
                el.textContent = dateFmt.format(new Date(ms));
                el.title = '';
            }
        });
    })();

    // ── Mobile: wrap wide tables in scroll containers ────────────────────────
    // Any .data-table or .phase-data-table not already inside .table-scroll
    // gets wrapped automatically so it scrolls horizontally on small screens.
    document.querySelectorAll('.data-table, .standings-table').forEach(function (table) {
        if (!table.closest('.table-scroll')) {
            var wrapper = document.createElement('div');
            wrapper.className = 'table-scroll';
            table.parentNode.insertBefore(wrapper, table);
            wrapper.appendChild(table);
        }
    });

    // ── Alert dismiss (replaces inline onclick="this.parentElement.remove()") ──
    document.addEventListener('click', function (e) {
        if (e.target.closest('[data-action="dismiss-alert"]')) {
            const alert = e.target.closest('.alert');
            if (alert) { alert.remove(); }
        }
    });

})();
