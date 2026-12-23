for (const group of document.querySelectorAll('[data-geography]')) {
    const steps = [...group.querySelectorAll('[data-geo-step]')];
    const select = steps.map(step => step.querySelector('select'));
    const sync = () => {
        for (let index = 0; index < steps.length; index++) {
            const parent = index ? select[index - 1].value : '';
            const options = [...select[index].options].filter(option => option.value);
            const visible = options.filter(option => option.dataset.parent === parent);
            for (const option of options) {
                option.hidden = option.dataset.parent !== parent;
                option.disabled = option.hidden;
                if (option.hidden && option.selected) select[index].value = '';
            }
            steps[index].hidden = index > 0 && (!parent || !visible.length);
            select[index].disabled = steps[index].hidden;
            const label = steps[index].querySelector('[data-geo-label]');
            label.dataset.fallback ??= label.textContent;
            const levels = new Set(visible.map(option => option.dataset.level));
            label.textContent = levels.size === 1 ? [...levels][0] : label.dataset.fallback;
        }
    };
    group.addEventListener('change', sync);
    sync();
}
