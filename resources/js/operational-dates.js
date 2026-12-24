export function dateShortcut(timestamp, timeZone, offset) {
    const tokens = new Intl.DateTimeFormat('en-CA', {timeZone, year: 'numeric', month: '2-digit', day: '2-digit'})
        .formatToParts(timestamp);
    const date = Object.fromEntries(tokens.map(({type, value}) => [type, Number(value)]));
    const result = new Date(Date.UTC(date.year, date.month - 1, date.day));
    const amount = Number(offset.slice(0, -1));
    if (offset.endsWith('m')) {
        result.setUTCDate(1);
        result.setUTCMonth(result.getUTCMonth() + amount);
        const last = new Date(Date.UTC(result.getUTCFullYear(), result.getUTCMonth() + 1, 0)).getUTCDate();
        result.setUTCDate(Math.min(date.day, last));
    } else {
        result.setUTCDate(result.getUTCDate() + amount);
    }
    return result.toISOString().slice(0, 10);
}

if (typeof document !== 'undefined') {
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-date-target]');
        if (!button) return;
        const input = document.getElementById(button.dataset.dateTarget);
        if (!input || input.disabled || input.readOnly) return;
        const value = dateShortcut(new Date(), document.querySelector('meta[name="ohon-timezone"]')?.content, button.dataset.dateAdd);
        input.value = value;
        input.dispatchEvent(new Event('input', {bubbles: true}));
        input.dispatchEvent(new Event('change', {bubbles: true}));
    });
}
