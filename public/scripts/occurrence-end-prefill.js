// Prefill the occurrence end time with the start time + 1 hour.
// The script does not change an end time that the editor typed.
document.addEventListener('change', function (event) {
    const input = event.target;
    const name = input.name || '';

    if (!name.startsWith('Event[occurrences]')) {
        return;
    }

    // The editor changed the end time: remove the mark, so the script keeps the value.
    if (name.endsWith('[end]')) {
        delete input.dataset.prefilled;
        return;
    }

    if (!name.endsWith('[start]') || !input.value) {
        return;
    }

    const end = input.form.elements.namedItem(name.slice(0, -'[start]'.length) + '[end]');
    if (!end || (end.value && !end.dataset.prefilled)) {
        return;
    }

    // Calculate on the datetime-local value as UTC, so the browser time zone and summer time do not change the result.
    const start = new Date(input.value + 'Z');
    if (isNaN(start)) {
        return;
    }
    end.value = new Date(start.getTime() + 3600000).toISOString().slice(0, 16);
    end.dataset.prefilled = '1';
});
