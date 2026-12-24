for (const form of document.querySelectorAll('[data-schedule-form]')) {
    const dates = form.querySelector('[data-schedule-dates]');
    const template = form.querySelector('[data-schedule-template]');
    const add = form.querySelector('[data-add-date]');
    add.addEventListener('click', () => {
        if (dates.childElementCount >= 60) return;
        dates.append(template.content.cloneNode(true));
        dates.lastElementChild.querySelector('input').focus();
        add.disabled = dates.childElementCount >= 60;
    });
    dates.addEventListener('click', event => {
        const remove = event.target.closest('[data-remove-date]');
        if (!remove) return;
        remove.closest('[data-schedule-date]').remove();
        add.disabled = false;
        add.focus();
    });
}
