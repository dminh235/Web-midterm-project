(function () {
    'use strict';

    const app = window.EduSync;

    app.createPoller = function ({
        getVersion,
        refresh,
        onStatus
    }) {
        let running = false;
        let generation = 0;
        let controller = null;
        let retryTimer = null;
        let retryDelay = 1000;

        function isActive(token) {
            return running && token === generation;
        }

        function schedule(token, delay) {
            if (!isActive(token)) return;

            retryTimer = setTimeout(() => {
                retryTimer = null;
                poll(token);
            }, delay);
        }

        async function poll(token) {
            if (!isActive(token)) return;

            const request = new AbortController();
            controller = request;

            let nextDelay = 0;

            try {
                onStatus('Waiting for updates', 'waiting');

                const version = String(getVersion());

                const result = await app.api(
                    '/api/poll.php?since=' +
                    encodeURIComponent(version),
                    { signal: request.signal }
                );

                if (!isActive(token)) return;

                if (result.changed === true) {
                    onStatus('Synchronizing', 'waiting');

                    // Fetch and render the latest snapshot.
                    await refresh(request.signal);

                    if (!isActive(token)) return;

                    onStatus('Synchronized', 'success');
                }

                retryDelay = 1000;

            } catch (error) {
                if (
                    !isActive(token) ||
                    error.name === 'AbortError'
                ) {
                    return;
                }

                if ([400, 401, 403].includes(error.status)) {
                    stop();
                    onStatus('Connection stopped', 'error');
                    return;
                }

                onStatus('Connection error. Retrying...', 'error');

                nextDelay = retryDelay;

                retryDelay = Math.min(
                    retryDelay * 2,
                    5000
                );

            } finally {
                if (controller === request) {
                    controller = null;
                }
            }

            schedule(token, nextDelay);
        }

        function start() {
            if (running) return;

            running = true;
            generation++;
            retryDelay = 1000;

            poll(generation);
        }

        function stop() {
            running = false;
            generation++;

            if (controller) {
                controller.abort();
                controller = null;
            }

            if (retryTimer !== null) {
                clearTimeout(retryTimer);
                retryTimer = null;
            }
        }

        return {
            start,
            stop
        };
    };
})();
