(function () {
    'use strict';

    const ALLOWED_MODES = ['reload', 'ajax', 'polling'];
    const QUERY_KEYS = [
        'search',
        'major_id',
        'class_id',
        'subject_id',
        'sort',
        'order',
        'page',
        'page_size'
    ];

    const cleanupCallbacks = [];
    const activeMutations = new Set();

    function getMetaContent(name) {
        const el = document.querySelector('meta[name="' + name + '"]');
        return el ? el.getAttribute('content') || '' : '';
    }

    function getBaseUrl() {
        return getMetaContent('app-base-url').replace(/\/+$/, '');
    }

    function getCsrfToken() {
        return getMetaContent('csrf-token');
    }

    function getMode() {
        const params = new URLSearchParams(window.location.search);
        const method = params.get('method');
        return ALLOWED_MODES.includes(method) ? method : 'ajax';
    }

    function buildApiUrl(path) {
        const cleanPath = path.startsWith('/') ? path : '/' + path;
        return getBaseUrl() + cleanPath;
    }

    async function api(path, options = {}) {
        const {
            method = 'GET',
            body = null,
            signal = undefined
        } = options;

        const upperMethod = String(method).toUpperCase();
        const headers = {
            'Accept': 'application/json'
        };

        const fetchOptions = {
            method: upperMethod,
            credentials: 'same-origin',
            cache: 'no-store',
            headers: headers,
            signal: signal
        };

        if (upperMethod === 'POST') {
            headers['Content-Type'] = 'application/json';
            headers['X-CSRF-Token'] = getCsrfToken();
            fetchOptions.body = JSON.stringify(body !== null ? body : {});
        }

        let response;
        try {
            response = await fetch(buildApiUrl(path), fetchOptions);
        } catch (err) {
            if (err && err.name === 'AbortError') {
                throw err;
            }
            const networkError = new Error('Network error while connecting to server.');
            networkError.status = 0;
            throw networkError;
        }

        if (response.status === 401) {
            window.location.assign(getBaseUrl() + '/auth/login.php');
            const authError = new Error('Authentication required');
            authError.status = 401;
            throw authError;
        }

        let payload = null;
        try {
            payload = await response.json();
        } catch (parseErr) {
            const invalidJsonError = new Error('Invalid JSON response from server.');
            invalidJsonError.status = response.status;
            throw invalidJsonError;
        }

        if (!response.ok || !payload || payload.success !== true) {
            const apiError = new Error(
                (payload && payload.message) ? payload.message : ('Request failed with status ' + response.status)
            );
            apiError.status = response.status;
            apiError.payload = payload;
            throw apiError;
        }

        return payload;
    }

    function debounce(fn, delay = 300) {
        let timerId = null;

        function debounced(...args) {
            if (timerId !== null) {
                clearTimeout(timerId);
            }
            timerId = setTimeout(function () {
                timerId = null;
                fn.apply(this, args);
            }, delay);
        }

        debounced.cancel = function () {
            if (timerId !== null) {
                clearTimeout(timerId);
                timerId = null;
            }
        };

        return debounced;
    }

    function syncQuery(query) {
        const currentUrl = new URL(window.location.href);
        const nextParams = new URLSearchParams();

        const currentMethod = currentUrl.searchParams.get('method');
        if (currentMethod && ALLOWED_MODES.includes(currentMethod)) {
            nextParams.set('method', currentMethod);
        }

        if (query && typeof query === 'object') {
            QUERY_KEYS.forEach(function (key) {
                if (!Object.prototype.hasOwnProperty.call(query, key)) {
                    return;
                }
                const rawVal = query[key];
                if (rawVal === null || rawVal === undefined) {
                    return;
                }
                const strVal = String(rawVal).trim();
                if (strVal !== '') {
                    nextParams.set(key, strVal);
                }
            });
        }

        const queryString = nextParams.toString();
        const targetUrl = currentUrl.pathname + (queryString ? '?' + queryString : '');
        window.history.replaceState(null, '', targetUrl);
    }

    function setConnectionStatus(text, state) {
        const statusEl = document.getElementById('connection-status');
        if (!statusEl) {
            return;
        }

        statusEl.textContent = text;
        statusEl.classList.remove(
            'edu-status-idle',
            'edu-status-waiting',
            'edu-status-success',
            'edu-status-error'
        );

        const stateMap = {
            idle: 'edu-status-idle',
            waiting: 'edu-status-waiting',
            success: 'edu-status-success',
            error: 'edu-status-error'
        };

        statusEl.classList.add(stateMap[state] || 'edu-status-idle');
    }

    function registerBeforeModeSwitch(fn) {
        if (typeof fn === 'function') {
            cleanupCallbacks.push(fn);
        }
    }

    function trackMutation(promise) {
        if (promise && typeof promise.finally === 'function') {
            activeMutations.add(promise);
            promise.finally(function () {
                activeMutations.delete(promise);
            });
        }
        return promise;
    }

    function initModeSwitch() {
        const switchContainer = document.getElementById('mode-switch');
        if (!switchContainer || switchContainer.dataset.initialized === '1') {
            return;
        }
        switchContainer.dataset.initialized = '1';

        const currentMode = getMode();
        if (currentMode === 'polling') {
            setConnectionStatus('Waiting for updates', 'waiting');
        } else {
            setConnectionStatus('Idle', 'idle');
        }

        switchContainer.addEventListener('click', async function (event) {
            const btn = event.target.closest('button[data-mode]');
            if (!btn) {
                return;
            }

            const targetMode = btn.getAttribute('data-mode');
            if (!ALLOWED_MODES.includes(targetMode) || targetMode === getMode()) {
                return;
            }

            cleanupCallbacks.forEach(function (fn) {
                try {
                    fn();
                } catch (e) {
                    // Ignore cleanup errors before navigation
                }
            });

            if (activeMutations.size > 0) {
                try {
                    await Promise.allSettled(Array.from(activeMutations));
                } catch (e) {
                    // Proceed after pending mutations settle
                }
            }

            const nextUrl = new URL(window.location.href);
            nextUrl.searchParams.set('method', targetMode);
            window.location.assign(nextUrl.toString());
        });
    }

    document.addEventListener('DOMContentLoaded', initModeSwitch);

    window.EduSync = {
        api: api,
        debounce: debounce,
        getMode: getMode,
        syncQuery: syncQuery,
        setConnectionStatus: setConnectionStatus,
        registerBeforeModeSwitch: registerBeforeModeSwitch,
        trackMutation: trackMutation
    };
})();