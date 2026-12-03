// Fills a security string input with a random one. Shared by Craft 4, 5 and 6.
(() => {

    // If already listening, bail
    if (window.projectMonitorGenerate) {
        return;
    }

    /**
     * Build a random string from the given characters, without skewing the odds.
     */
    const generate = (characters, length) => {
        // Get the largest byte value which maps evenly onto the characters
        const limit = 256 - (256 % characters.length);

        // Initialize the string
        let string = '';

        // Loop until the string is long enough
        while (string.length < length) {
            // Loop through a batch of random bytes
            for (const byte of crypto.getRandomValues(new Uint8Array(length))) {
                // If the byte would skew the odds, skip
                if (byte >= limit) {
                    continue;
                }

                // Add the matching character
                string += characters[byte % characters.length];

                // If the string is long enough, stop
                if (string.length === length) {
                    break;
                }
            }
        }

        // Return the random string
        return string;
    };

    /**
     * Fill the input beside a Generate button.
     */
    window.projectMonitorGenerate = (button) => {
        // Get the input in the same field
        const input = button.closest('.field, [data-attribute]')?.querySelector('input[type="text"], input:not([type])');

        // If missing, bail
        if (!input) {
            return;
        }

        // If replacing an existing string and not confirmed, bail
        if (input.value.trim() && !confirm(button.dataset.confirm)) {
            return;
        }

        // Set the new string
        input.value = generate(button.dataset.characters, parseInt(button.dataset.length, 10));

        // Let Craft know the field changed
        input.dispatchEvent(new Event('input', {bubbles: true}));
        input.dispatchEvent(new Event('change', {bubbles: true}));
    };

    // Handle clicks on any Generate button, including ones added later (slideouts)
    document.addEventListener('click', (event) => {
        // Get the button that was clicked
        const button = event.target.closest('[data-pm-generate]');

        // If it's a Generate button, fill its input
        if (button) {
            event.preventDefault();
            window.projectMonitorGenerate(button);
        }
    });

})();
