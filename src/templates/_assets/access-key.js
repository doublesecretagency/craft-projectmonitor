// Copies and regenerates a project's access key, on Craft 4, 5 and 6.
(() => {
    // If already listening, bail
    if (window.projectMonitorAccessKey) {
        return;
    }
    window.projectMonitorAccessKey = true;

    // Build a random key from the given characters, without skewing the odds
    const generate = (characters, length) => {
        // Get the largest byte value which maps evenly onto the characters
        const limit = 256 - (256 % characters.length);

        // Initialize the key
        let key = '';

        // Loop until the key is long enough
        while (key.length < length) {
            // Loop through a batch of random bytes
            for (const byte of crypto.getRandomValues(new Uint8Array(length))) {
                // If the byte maps evenly and the key isn't full yet, add a character
                if (byte < limit && key.length < length) {
                    key += characters[byte % characters.length];
                }
            }
        }

        // Return the key
        return key;
    };

    // Get the input which carries the key, inside the box or elsewhere on the form
    const inputFor = (box) => box.querySelector('[data-pm-key-input]')
        || document.querySelector('input[name="accessKey"], input[name$="[accessKey]"]');

    // Copy text, falling back to a selection when the clipboard API isn't available
    const copy = async (text, node) => {
        // If the clipboard API is available, use it
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
            return;
        }

        // Select the key and copy the selection
        const range = document.createRange();
        range.selectNodeContents(node);
        const selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
        document.execCommand('copy');
        selection.removeAllRanges();
    };

    // Answer clicks on either button, wherever the box was rendered
    document.addEventListener('click', async (event) => {
        // Get the button and its box
        const button = event.target.closest('[data-pm-key-copy], [data-pm-key-regenerate]');
        const box = button ? button.closest('[data-pm-key]') : null;

        // If not one of ours, bail
        if (!box) {
            return;
        }

        // Get the key on screen
        const value = box.querySelector('[data-pm-key-value]');

        // If copying
        if (button.hasAttribute('data-pm-key-copy')) {
            // Copy the key
            await copy(value.textContent, value);

            // Show the check and announce it, then put the icon back
            button.classList.add('is-copied');
            box.querySelector('[data-pm-key-status]').textContent = box.dataset.copied;
            setTimeout(() => {
                button.classList.remove('is-copied');
                box.querySelector('[data-pm-key-status]').textContent = '';
            }, 2000);
            return;
        }

        // If regeneration isn't confirmed, bail
        if (!window.confirm(box.dataset.confirm)) {
            return;
        }

        // Get a new key
        const key = generate(box.dataset.characters, parseInt(box.dataset.length, 10));

        // Show it
        value.textContent = key;

        // Get the input which carries it
        const input = inputFor(box);

        // If there's no input, bail
        if (!input) {
            return;
        }

        // Set the value the way the CP's own components will notice
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set.call(input, key);
        input.dispatchEvent(new Event('input', {bubbles: true}));
        input.dispatchEvent(new Event('change', {bubbles: true}));
    });
})();
