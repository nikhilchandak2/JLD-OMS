/**
 * Shared DataAsOfBanner. Mount on every screen that shows ledger- or dispatch-derived figures.
 * Keep the batch timestamp visible, with the full caveat available on demand.
 */
(function () {
    const TONE_CLASS = {
        fresh: 'data-as-of-banner--fresh',
        late: 'data-as-of-banner--late',
        stale: 'data-as-of-banner--stale'
    };

    const states = {
        fresh: 'As of', late: 'Late', stale: 'Outdated',
        missing: 'No upload', missing_entity: 'Incomplete', unavailable: 'Update time unavailable'
    };
    const unavailable = {
        state: 'unavailable', tone: 'stale',
        message: 'Could not verify the last upload. Confirm the figures with Accounts or Dispatch before using them.'
    };

    function render(el, payload) {
        if (!el) return;
        if (!payload || !Object.hasOwn(states, payload.state)) payload = unavailable;
        const tone = payload.tone || 'stale';
        const critical = /^\/(?:admin\/credit-approvals|admin\/outstanding|admin\/parties|orders\/new)(?:\/|$)/.test(window.location.pathname);
        el.className = 'data-as-of-banner ' + (TONE_CLASS[tone] || TONE_CLASS.stale) + (critical ? ' feed-critical' : '');
        el.setAttribute('data-state', payload.state);
        const label = payload.label || (el.dataset.feedKey === 'ledger' ? 'Ledger' : 'Dispatch');
        const stamp = payload.as_of && payload.stamp ? ` ${payload.stamp} IST` : '';
        const status = el.querySelector('summary span');
        if (!status) {
            el.textContent = payload.message;
            return;
        }
        status.textContent = `${label}: ${states[payload.state]}${stamp} · Not live`;
        el.querySelector('.feed-message').textContent = payload.message;
        if (critical && tone !== 'fresh') el.open = true;
    }

    async function load(el, options) {
        const feedKey = (options && options.feedKey) || el.getAttribute('data-feed-key') || 'ledger';
        const group = options && options.group !== undefined
            ? options.group
            : el.getAttribute('data-mode') !== 'company';
        const companyId = (options && options.companyId) || el.getAttribute('data-company-id') || '';
        const params = new URLSearchParams({ feed_key: feedKey, group: group ? '1' : '0' });
        if (companyId) params.set('company_id', companyId);

        try {
            const response = await apiCall('/api/data-feeds/as-of?' + params.toString());
            render(el, response.data);
        } catch (e) {
            render(el, unavailable);
        }
    }

    async function hydrateAll(root) {
        const scope = root || document;
        const groups = new Map();
        const pending = [];
        for (const el of scope.querySelectorAll('.data-as-of-banner[data-feed-key]')) {
            if (el.dataset.mode === 'company') {
                pending.push(load(el));
                continue;
            }
            const key = el.dataset.feedKey;
            if (!groups.has(key)) groups.set(key, []);
            groups.get(key).push(el);
        }
        if (groups.size) {
            const both = groups.size > 1;
            const query = both ? 'both=1' : 'feed_key=' + encodeURIComponent(groups.keys().next().value);
            let data;
            try {
                data = (await apiCall('/api/data-feeds/as-of?group=1&' + query)).data;
            } catch {
                // Explicitly distinguish a failed request from a confirmed missing upload.
            }
            for (const [key, elements] of groups) {
                for (const el of elements) render(el, both ? data?.[key] : data);
            }
        }
        await Promise.all(pending);
    }

    window.DataAsOfBanner = { render: render, load: load, hydrateAll: hydrateAll };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { hydrateAll(); });
    } else {
        hydrateAll();
    }
})();
