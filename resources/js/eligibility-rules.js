const optionTypes = {head: 'bool', active: 'bool', has_household: 'bool'};
const dates = ['birth', 'registered', 'last_assistance'];
for (const builder of document.querySelectorAll('[data-rules-builder]')) {
    const hidden = builder.querySelector('[data-rules-value]');
    const mount = builder.querySelector('[data-rules-root]');
    const clone = selector => builder.querySelector(selector).content.firstElementChild.cloneNode(true);
    const element = (root, attribute) => root.querySelector('[data-' + attribute + ']');

    function addRule(container, rule = {}) {
        const node = clone('[data-rule-leaf]');
        const field = element(node, 'field');
        const operation = element(node, 'op');
        const window = element(node, 'window');
        field.value = rule.field || 'gender';
        operation.value = rule.op || 'eq';
        function valueControl(value = '') {
            const control = builder.querySelector('[data-options="' + (optionTypes[field.value] || field.value) + '"]');
            const input = document.createElement(control ? 'select' : 'input');
            input.className = 'block w-full';
            input.dataset.value = '';
            if (control) {
                input.append(control.content.cloneNode(true));
                if (['gte', 'lte'].includes(operation.value)) operation.value = 'eq';
            } else {
                input.type = dates.includes(field.value) ? 'date' : 'number';
                if (input.type === 'number') input.min = '0';
                if (field.value === 'previous_quantity') input.step = '0.01';
            }
            if (value !== '') input.value = value;
            element(node, 'value-host').replaceChildren(input);
            for (const option of operation.options) {
                option.disabled = !!control && ['gte', 'lte'].includes(option.value);
            }
            const history = field.value.startsWith('previous_') || field.value === 'last_assistance';
            element(node, 'window-label').hidden = !history;
            element(node, 'aid-label').hidden = !history || field.value === 'previous_type';
            element(node, 'campaign-label').hidden = !history || field.value === 'previous_campaign';
        }
        valueControl(rule.value ?? '');
        window.value = rule.window_days ?? '';
        element(node, 'aid').value = rule.aid_type_id ?? '';
        element(node, 'campaign').value = rule.campaign_id ?? '';
        field.addEventListener('change', () => valueControl());
        element(node, 'remove').onclick = () => node.remove();
        container.append(node);
    }

    function addGroup(container, data = {}, depth = 0) {
        const node = clone('[data-rule-group]');
        const children = element(node, 'children');
        element(node, 'match').value = data.match || 'all';
        element(node, 'add-rule').onclick = () => addRule(children);
        element(node, 'add-group').hidden = depth >= 2;
        element(node, 'add-group').onclick = () => addGroup(children, {}, depth + 1);
        element(node, 'remove').hidden = depth === 0;
        element(node, 'remove').onclick = () => node.remove();
        container.append(node);
        for (const child of data.rules || []) {
            if (child.rules) addGroup(children, child, depth + 1);
            else addRule(children, child);
        }
    }

    function read(group) {
        const rules = [...element(group, 'children').children].map(node => {
            if (node.hasAttribute('data-group')) return read(node);
            return {
                field: element(node, 'field').value,
                op: element(node, 'op').value,
                value: element(node, 'value').value,
                window_days: element(node, 'window-label').hidden ? '' : element(node, 'window').value,
                aid_type_id: element(node, 'aid-label').hidden ? '' : element(node, 'aid').value,
                campaign_id: element(node, 'campaign-label').hidden ? '' : element(node, 'campaign').value,
            };
        });
        return {match: element(group, 'match').value, rules};
    }
    let initial = {};
    try { initial = JSON.parse(hidden.value || '{}'); } catch {}
    addGroup(mount, initial);
    hidden.form.addEventListener('submit', () => {
        const data = read(mount.firstElementChild);
        hidden.value = data.rules.length ? JSON.stringify(data) : '';
    });
}
