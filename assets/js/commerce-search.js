/** Last completed searches stay on this device for 30 days; never a server upload. */
(function () {
    'use strict';
    if (window.arnvxRecentQueriesBound) {
        return;
    }
    window.arnvxRecentQueriesBound = true;
    const memory = new Map();
    const ttl = 30 * 86400000;
    function context(config) {
        const value = config && config.recentQueries;
        if (!value || value.enabled !== true || typeof value.locale !== 'string' || !/^[A-Za-z0-9_-]{1,20}$/.test(value.locale)) {
            return null;
        }
        return { key: 'arnvx_cx_recent_' + value.locale, label: String(value.label || ''), clear: String(value.clear || '') };
    }
    function clean(query) {
        return typeof query === 'string' ? Array.from(query.replace(/[\u0000-\u001f\u007f]/g, '').trim()).slice(0, 80).join('') : '';
    }
    function write(key, rows) {
        memory.set(key, rows);
        try {
            if (rows.length) {
                window.localStorage.setItem(key, JSON.stringify(rows));
            } else {
                window.localStorage.removeItem(key);
            }
        } catch (error) {
            // A blocked browser still has a bounded page-local history.
        }
    }
    function read(key) {
        let rows = memory.get(key);
        if (!rows) {
            try {
                const raw = window.localStorage.getItem(key);
                rows = raw && raw.length <= 20000 ? JSON.parse(raw) : [];
            } catch (error) {
                rows = [];
            }
        }
        rows = Array.isArray(rows) ? rows.slice(0, 100) : [];
        const now = Date.now();
        const seen = new Set();
        const valid = rows.filter(row => {
            if (!row || typeof row.at !== 'number' || now - row.at < 0 || now - row.at >= ttl) {
                return false;
            }
            const query = clean(row.query);
            if (!query || seen.has(query.toLocaleLowerCase())) {
                return false;
            }
            seen.add(query.toLocaleLowerCase());
            row.query = query;
            return true;
        }).slice(0, 10);
        if (valid.length !== rows.length) {
            write(key, valid);
        }
        return valid;
    }
    function provider(input) {
        const scope = context(input.config);
        if (!scope) {
            return null;
        }
        const rows = read(scope.key);
        return {
            label: scope.label,
            items: rows.map(row => ({ query: row.query })),
            clearLabel: scope.clear,
            clear() { write(scope.key, []); }
        };
    }
    for (const api of [window.arnvxLiveSearch, window.arnsmesuLiveSearch]) {
        if (api && typeof api.addSuggestions === 'function') {
            api.addSuggestions(provider);
        }
    }
    document.addEventListener('arnvx:live-search-done', function (event) {
        const form = event.target;
        if (!form || typeof form.getAttribute !== 'function') {
            return;
        }
        let config;
        try {
            config = JSON.parse(form.getAttribute('data-arnvx-live-search') || form.getAttribute('data-arnsmesu-live-search') || 'null');
        } catch (error) {
            return;
        }
        const scope = context(config);
        const query = clean(event.detail && event.detail.query);
        if (!scope || query.length < 2) {
            return;
        }
        const rows = read(scope.key).filter(row => row.query.toLocaleLowerCase() !== query.toLocaleLowerCase());
        rows.unshift({ query, at: Date.now() });
        write(scope.key, rows.slice(0, 10));
    });
}());
