// Shared by Craft 4, 5 and 6. Uses fetch, since Craft 6 dropped the Craft 4/5 request helper.
(() => {

    // Get the list of projects
    const list = document.querySelector('.pm-list');

    // Get the Ping All button
    const pingAllButton = document.querySelector('.pm-ping-all');

    // Get the notice area
    const notice = document.querySelector('.pm-notice');

    // If there's no list, bail
    if (!list) {
        return;
    }

    // Get the translated messages
    const messages = JSON.parse(list.dataset.messages || '{}');

    // Get the seconds to keep polling before giving up
    const pollLimit = 360;

    // Initialize the polling state
    let pollTimer = null;
    let pollStarted = 0;
    let pollFailures = 0;

    // ========================================================================= //

    /**
     * Show a message above the list.
     */
    const showNotice = (message) => {
        // If Craft can show it, let Craft show it
        if (window.Craft?.cp?.displayError) {
            Craft.cp.displayError(message);
            return;
        }

        // Show it above the list
        notice.textContent = message;
        notice.hidden = false;
    };

    /**
     * Send a JSON request with the CSRF token.
     */
    const post = async (url, data) => {
        // Get the CSRF token
        const name = window.Craft?.csrfTokenName;
        const value = window.Craft?.csrfTokenValue;

        // Send the request
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(value ? {'X-CSRF-Token': value} : {}),
            },
            body: JSON.stringify({...data, ...(name ? {[name]: value} : {})}),
        });

        // If it failed, throw
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        // Return the decoded response
        return response.json();
    };

    /**
     * Nudge the queue, where Craft runs it from the browser.
     */
    const runQueue = () => {
        // If Craft 4 or 5 can run it, let it
        if (window.Craft?.cp?.runQueue) {
            Craft.cp.runQueue();
            return;
        }

        // Get the queue runner URL, if the queue runs automatically
        const url = list.dataset.runQueueUrl;

        // If there's a runner, call it without waiting
        if (url) {
            fetch(url, {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}}).catch(() => {});
        }
    };

    // ========================================================================= //

    /**
     * Slide a details drawer open or closed.
     */
    const slideDetails = (details, open, animate) => {
        // Note where a slide already running had reached, then stop it
        const now = details.hidden ? null : getComputedStyle(details);
        const from = now
            ? {height: now.height, paddingTop: now.paddingTop, paddingBottom: now.paddingBottom}
            : {height: '0px', paddingTop: '0px', paddingBottom: '0px'};
        details.pmSlide?.cancel();

        // Show it, so its full size can be measured
        details.hidden = false;

        // Without animation, just show or hide it
        if (!animate) {
            details.hidden = !open;
            return;
        }

        // Slide the height and padding together, so it closes all the way
        const full = getComputedStyle(details);
        const to = open
            ? {height: `${details.offsetHeight}px`, paddingTop: full.paddingTop, paddingBottom: full.paddingBottom}
            : {height: '0px', paddingTop: '0px', paddingBottom: '0px'};
        details.style.overflow = 'hidden';
        details.pmSlide = details.animate([from, to], {duration: 220, easing: 'ease-out', fill: 'forwards'});

        // When it finishes, settle into the final state before letting go of the last frame
        details.pmSlide.onfinish = () => {
            details.hidden = !open;
            details.style.overflow = '';
            details.pmSlide.cancel();
            details.pmSlide = null;
        };
    };

    /**
     * Open or close a project's details.
     */
    const toggleDetails = (button, open, animate = true) => {
        // Get the details row
        const details = document.getElementById(button.getAttribute('aria-controls'));

        // If missing, bail
        if (!details) {
            return;
        }

        // Slide the drawer, unless motion is unwanted
        slideDetails(details, open, animate && !window.matchMedia('(prefers-reduced-motion: reduce)').matches);

        // Update the toggle
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        button.title = open ? (messages.hideDetails || 'Hide details') : (messages.showDetails || 'Show details');
    };

    /**
     * Swap a project for a freshly rendered copy.
     */
    const replaceRows = (rows) => {
        // Loop through each rendered project
        Object.entries(rows || {}).forEach(([projectId, html]) => {
            // Get the current rows
            const current = list.querySelector(`.pm-project[data-project-id="${projectId}"]`);

            // If missing, skip
            if (!current) {
                return;
            }

            // Parse the new rows
            const template = document.createElement('template');
            template.innerHTML = html.trim();
            const fresh = template.content.firstElementChild;

            // If still pending on both sides, keep the current rows so the dots don't restart
            if (current.dataset.pending === '1' && fresh.dataset.pending === '1') {
                return;
            }

            // Whether the details were open
            const wasOpen = current.querySelector('.pm-expand')?.getAttribute('aria-expanded') === 'true';

            // Swap in the new rows
            current.replaceWith(fresh);

            // If the details were open, reopen them without sliding
            if (wasOpen) {
                toggleDetails(fresh.querySelector('.pm-expand'), true, false);
            }
        });
    };

    /**
     * Ask for the latest rows of every project still pinging.
     */
    const poll = async () => {
        // Clear the previous timer
        clearTimeout(pollTimer);

        // Get the IDs of the projects still pinging
        const ids = Array.from(list.querySelectorAll('.pm-project[data-pending="1"]')).map((row) => row.dataset.projectId);

        // If nothing is pinging, or it's taken too long, stop
        if (!ids.length || (Date.now() - pollStarted) / 1000 > pollLimit) {
            return;
        }

        // Attempt to get the latest rows
        try {
            const data = await post(list.dataset.statusUrl, {projectIds: ids});
            replaceRows(data.rows);
            pollFailures = 0;
        } catch (e) {
            // Count the failure
            pollFailures++;

            // If it keeps failing, stop polling
            if (pollFailures >= 3) {
                showNotice(messages.pollFailed || 'Unable to check on the pings.');
                return;
            }
        }

        // Nudge the queue again, in case the first nudge ran before the job existed
        runQueue();

        // Check again shortly
        pollTimer = setTimeout(poll, 2000);
    };

    /**
     * Start polling for pings to finish.
     */
    const startPolling = () => {
        // Note when polling started
        pollStarted = Date.now();

        // Reset the failure count
        pollFailures = 0;

        // Check shortly
        clearTimeout(pollTimer);
        pollTimer = setTimeout(poll, 1000);
    };

    /**
     * Queue pings, then watch for them to finish.
     */
    const ping = async (url, data, button) => {
        // Disable the button while sending
        button.disabled = true;

        // Get the project's ping slot, if it's a project's button
        const slot = button.closest('.pm-ping-slot');

        // Show the spinner right away, on every pingable project for Ping All
        const slots = slot
            ? [slot]
            : Array.from(list.querySelectorAll('.pm-ping:not(:disabled)')).map((b) => b.closest('.pm-ping-slot'));
        slots.forEach((s) => s.classList.add('pm-busy'));

        // Attempt to queue the pings
        try {
            const response = await post(url, data);
            replaceRows(response.rows);

            // Nudge the queue
            runQueue();

            // Watch for the pings to finish
            startPolling();
        } catch (e) {
            // Put the buttons back
            slots.filter((s) => s.isConnected).forEach((s) => s.classList.remove('pm-busy'));
            if (slot?.isConnected) {
                button.disabled = false;
            }

            // Show the error
            showNotice(messages.pingFailed || 'Unable to ping.');
        } finally {
            // If it's the Ping All button, enable it again
            if (button.isConnected && button.classList.contains('pm-ping-all')) {
                button.disabled = false;
            }
        }
    };

    // Handle clicks inside the list
    list.addEventListener('click', (event) => {
        // Get the details toggle or ping button that was clicked
        const expandButton = event.target.closest('.pm-expand');
        const pingButton = event.target.closest('.pm-ping');

        // If a details toggle, open or close the details
        if (expandButton) {
            toggleDetails(expandButton, expandButton.getAttribute('aria-expanded') !== 'true');
            return;
        }

        // If a ping button, ping that project
        if (pingButton) {
            ping(list.dataset.pingUrl, {projectId: pingButton.closest('.pm-project').dataset.projectId}, pingButton);
        }
    });

    // If there's a Ping All button, ping every project when clicked
    if (pingAllButton) {
        pingAllButton.addEventListener('click', () => ping(list.dataset.pingAllUrl, {}, pingAllButton));
    }

    // If any pings were already running, watch them
    if (list.querySelector('.pm-project[data-pending="1"]')) {
        runQueue();
        startPolling();
    }

})();
