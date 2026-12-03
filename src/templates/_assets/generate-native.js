// Answers the "Generate random string" field action on Craft 6.
(() => {

    // If already listening, bail
    if (window.projectMonitorGenerateNative) {
        return;
    }
    window.projectMonitorGenerateNative = true;

    // Fill the security string input when the field action fires
    window.addEventListener('project-monitor:generate', (event) => {
        // Get the action's settings
        const {attribute = 'securityString', characters = '', length = 32, confirm: question = ''} = event.detail || {};

        // Get the input, plain or namespaced
        const input = document.querySelector(`input[name="${attribute}"], input[name$="[${attribute}]"]`);

        // If missing, bail
        if (!input || !characters) {
            return;
        }

        // If replacing an existing string and not confirmed, bail
        if (input.value.trim() && !window.confirm(question)) {
            return;
        }

        // Get the largest byte value which maps evenly onto the characters
        const limit = 256 - (256 % characters.length);

        // Build the random string
        let string = '';
        while (string.length < length) {
            for (const byte of crypto.getRandomValues(new Uint8Array(length))) {
                if (byte < limit && string.length < length) {
                    string += characters[byte % characters.length];
                }
            }
        }

        // Set the value the way the CP's own components will notice
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set.call(input, string);
        input.dispatchEvent(new Event('input', {bubbles: true}));
        input.dispatchEvent(new Event('change', {bubbles: true}));
    });

})();
