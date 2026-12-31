/**
 * public/js/admin.js
 *
 * Admin panel JavaScript.
 * Loaded only in layouts/admin.php.
 */

(function () {
    'use strict';

    // ── Highlight active admin nav link ─────────────────────────────────────
    const currentPath = window.location.pathname;
    document.querySelectorAll('.admin-nav-link').forEach(function (link) {
        const href = link.getAttribute('href');
        if (href && currentPath.startsWith(href) && href !== '/admin') {
            link.classList.add('active');
        } else if (href === '/admin' && currentPath === '/admin') {
            link.classList.add('active');
        }
    });

    // ── User search: live filter ─────────────────────────────────────────────
    const searchInput = document.querySelector('.admin-search-form input[name=q]');
    if (searchInput) {
        searchInput.focus();
    }

    // ── Confirm all danger-class buttons ────────────────────────────────────
    document.querySelectorAll('.btn-danger[type=submit]').forEach(function (btn) {
        if (btn.closest('form[onsubmit]')) return; // already has confirm
        btn.addEventListener('click', function (e) {
            if (!confirm('Are you sure? This action cannot be undone.')) {
                e.preventDefault();
            }
        });
    });

    // ── Stat card refresh (lightweight polling every 60s) ───────────────────
    if (window.location.pathname === '/admin') {
        setInterval(function () {
			if (document.hidden) return;
            // Silently re-fetch dashboard stats
            fetch('/api/admin/stats', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (data) {
                    if (!data) return;
                    Object.keys(data).forEach(function (key) {
                        const el = document.querySelector('[data-stat="' + key + '"]');
                        if (el) el.textContent = data[key].toLocaleString();
                    });
                })
                .catch(function () { /* silent fail */ });
        }, 60000);
    }

})();
