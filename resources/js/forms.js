const share = document.querySelector('[data-form-share]');
if (share) {
    const link = share.querySelector('input');
    const status = share.querySelector('[data-link-status]');
    share.querySelector('[data-copy-form-link]').addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(link.value);
            status.textContent = status.dataset.copied;
        } catch {
            link.focus();
            link.select();
            status.textContent = status.dataset.selected;
        }
    });
}

const builder = document.querySelector('[data-form-builder]');
if (builder) {
    const list = builder.querySelector('[data-questions]');
    const template = builder.querySelector('[data-question-template]');
    const add = builder.querySelector('[data-add-question]');
    const minimum = builder.hasAttribute('data-optional-questions') ? 0 : 1;
    const choiceTypes = ['select', 'radio', 'multi'];

    function refresh() {
        const rows = [...list.children];
        add.disabled = rows.length >= 40;
        rows.forEach((row, index) => {
            for (const control of row.querySelectorAll('[name]')) {
                control.name = control.name.replace(/^fields\[[^\]]+\]/, 'fields[' + index + ']');
            }
            row.querySelector('[data-question-up]').disabled = index === 0;
            row.querySelector('[data-question-down]').disabled = index === rows.length - 1;
            row.querySelector('[data-remove-question]').disabled = rows.length <= minimum;
            row.querySelector('[data-options-label]').hidden = !choiceTypes.includes(row.querySelector('[data-question-type]').value);
        });
    }

    add.addEventListener('click', () => {
        if (list.children.length >= 40) return;
        list.append(template.content.cloneNode(true));
        refresh();
        list.lastElementChild.querySelector('input')?.focus();
    });
    list.addEventListener('change', refresh);
    list.addEventListener('click', event => {
        const control = event.target.closest('button');
        const row = control?.closest('[data-question]');
        if (!row) return;
        if (control.matches('[data-question-up]') && row.previousElementSibling) list.insertBefore(row, row.previousElementSibling);
        if (control.matches('[data-question-down]') && row.nextElementSibling) list.insertBefore(row.nextElementSibling, row);
        if (control.matches('[data-remove-question]') && list.children.length > minimum) row.remove();
        refresh();
        if (row.isConnected) row.querySelector('input')?.focus();
    });
    refresh();
}

const childrenSection = document.querySelector('[data-registration-children]');
if (childrenSection) {
    const rows = childrenSection.querySelector('[data-child-rows]');
    const template = childrenSection.querySelector('[data-child-template]');
    const add = childrenSection.querySelector('[data-add-child]');
    const maximum = Number(childrenSection.dataset.max);

    const refresh = () => {
        add.disabled = rows.children.length >= maximum;
        Array.from(rows.children).forEach((row, index) => {
            for (const control of row.querySelectorAll('[name]')) {
                control.name = control.name.replace(/^children\[[^\]]+\]/, 'children[' + index + ']');
            }
        });
    };

    add.addEventListener('click', () => {
        if (rows.children.length >= maximum) return;
        rows.append(template.content.cloneNode(true));
        refresh();
        rows.lastElementChild.querySelector('input').focus();
    });
    rows.addEventListener('click', event => {
        const remove = event.target.closest('[data-remove-child]');
        if (!remove) return;
        remove.closest('[data-child-row]').remove();
        refresh();
        add.focus();
    });
    refresh();
}
