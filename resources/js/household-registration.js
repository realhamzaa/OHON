import {localize} from './locale';
const registration = document.querySelector('[data-household-registration]');

if (registration) {
    const panels = [...registration.querySelectorAll('[data-panel]')];
    const members = registration.querySelector('[data-members]');
    const lookup = registration.querySelector('[data-lookup]');
    const results = registration.querySelector('[data-results]');
    const status = registration.querySelector('[data-search-status]');
    const peopleError = registration.querySelector('[data-people-error]');
    const initial = JSON.parse(registration.querySelector('[data-initial]').textContent);
    const template = registration.querySelector('[data-member-template]');
    const stepLinks = registration.querySelectorAll('.registry-steps button');
    let nextIndex = 0;
    let step = 0;
    let pending;

    function refreshCount() {
        registration.querySelector('[data-member-count]').textContent = localize('عدد الأفراد: ') + members.children.length;
    }

    function refreshMemberFields() {
        for (const row of members.children) {
            const individualProfile = row.querySelector('input[type=radio]').checked && row.querySelector('[data-field=kind]').value === 'new';
            const override = row.querySelector('[data-override]');
            override.hidden = !individualProfile;
            for (const input of override.querySelectorAll('[data-field]')) input.disabled = !individualProfile;
            row.querySelector('[data-field=relationship]').required = !individualProfile
                && row.querySelector('[data-field=kind]').value === 'new';
        }
    }

    function addPerson(data, index = nextIndex++) {
        if (members.children.length >= 60) {
            peopleError.textContent = localize('يمكن تسجيل ٦٠ فردًا في عملية واحدة.');
            return;
        }
        nextIndex = Math.max(nextIndex, Number(index) + 1);
        const row = template.content.firstElementChild.cloneNode(true);
        row.querySelector('[data-person-name]').textContent = data.label || localize('عضو أسرة');
        for (const input of row.querySelectorAll('[data-field]')) {
            const field = input.dataset.field;
            input.name = 'members[' + index + '][' + field + ']';
            input.value = data[field] ?? '';
            if (data.kind === 'existing' && ['full_name_ar', 'full_name_en', 'national_id', 'phone', 'override_area_id', 'override_address_line'].includes(field)) input.disabled = true;
            if (data.kind === 'new' && field === 'national_id') input.required = true;
        }
        row.querySelector('[data-new-fields]').hidden = data.kind === 'existing';
        const override = row.querySelector('[data-override]');
        override.hidden = data.kind === 'existing';
        override.open = Boolean(data.override_area_id || data.override_address_line);
        const head = row.querySelector('input[type=radio]');
        head.value = index;
        head.checked = String(initial.head) === String(index);
        head.addEventListener('change', refreshMemberFields);
        if (members.children.length === 0 && initial.head === null) head.checked = true;
        row.querySelector('[data-remove]').addEventListener('click', () => {
            row.remove();
            if (!members.querySelector('input[type=radio]:checked') && members.firstElementChild) {
                members.firstElementChild.querySelector('input[type=radio]').checked = true;
            }
            refreshMemberFields();
            peopleError.textContent = '';
            refreshCount();
            lookup.focus();
        });
        members.append(row);
        refreshMemberFields();
        refreshCount();
        return row;
    }

    function summarize() {
        const summary = registration.querySelector('[data-summary]');
        summary.replaceChildren();
        const area = registration.elements.area_id;
        for (const [label, value] of [
            [localize('مرجع الأسرة'), registration.elements.code.value],
            [localize('الاسم'), registration.elements.name.value],
            [localize('الهاتف'), registration.elements.phone.value],
            [localize('العنوان'), [area.selectedOptions[0]?.text, registration.elements.address_line.value].filter(Boolean).join(' — ')],
        ]) {
            const box = document.createElement('div');
            const title = document.createElement('dt');
            title.className = 'text-sm text-slate-500';
            title.textContent = label;
            const description = document.createElement('dd');
            description.textContent = value || '—';
            box.append(title, description);
            summary.append(box);
        }
        const review = registration.querySelector('[data-review]');
        review.replaceChildren();
        for (const row of members.children) {
            const li = document.createElement('li');
            const field = name => row.querySelector('[data-field="' + name + '"]').value;
            const designation = row.querySelector('input[type=radio]').checked ? localize('رب الأسرة') : (row.querySelector('[data-field=relationship]').value ? row.querySelector('[data-field=relationship]').selectedOptions[0]?.textContent : '');
            const area = row.querySelector('[data-field=override_area_id]');
            const address = [area.value && area.selectedOptions[0]?.text, field('override_address_line')].filter(Boolean).join(' · ');
            const name = [field('full_name_ar'), field('full_name_en')].filter(Boolean).join(' / ');
            li.textContent = [field('label') || name, field('national_id'), designation, address && localize('عنوان خاص: ') + address].filter(Boolean).join(' — ');
            review.append(li);
        }
    }

    function show(target, focus = true) {
        step = target;
        panels.forEach((panel, i) => { panel.hidden = i !== target; });
        stepLinks.forEach((button, i) => {
            if (i === target) button.setAttribute('aria-current', 'step');
            else button.removeAttribute('aria-current');
        });
        if (focus) panels[target].querySelector('h2').focus();
    }

    function validFields(panel) {
        for (const input of panel.querySelectorAll('input, select')) {
            if (!input.checkValidity()) {
                input.reportValidity();
                return false;
            }
        }
        return true;
    }

    function validatePeople() {
        if (!validFields(panels[1])) return false;
        for (const row of members.querySelectorAll('fieldset')) {
            const arabic = row.querySelector('[data-field=full_name_ar]:enabled');
            if (arabic && !arabic.value.trim() && !row.querySelector('[data-field=full_name_en]').value.trim()) {
                peopleError.textContent = localize('أدخل الاسم بالعربية أو الإنجليزية.');
                arabic.focus();
                return false;
            }
        }
        const identities = [...members.querySelectorAll('[data-field="national_id"]:enabled')].map(input => input.value.replace(/\s+/g, ''));
        peopleError.textContent = !members.querySelector('input[name=head]:checked') ? localize('أضف فردًا وحدّد رب الأسرة.')
            : new Set(identities).size !== identities.length ? localize('تكرر رقم هوية في قائمة الأفراد.') : '';
        return !peopleError.textContent;
    }

    for (const [index, row] of Object.entries(initial.members)) addPerson(row, index);
    refreshCount();
    show(initial.errors && members.children.length ? 1 : 0, false);

    registration.querySelectorAll('[data-step]').forEach(button => button.addEventListener('click', () => {
        const target = Number(button.dataset.step);
        if (target >= 1 && step === 0 && !validFields(panels[0])) return;
        if (target === 2) {
            if (step !== 1) show(1);
            if (!validatePeople()) return;
            summarize();
        }
        show(target);
    }));

    registration.addEventListener('submit', event => {
        if (step !== 2) event.preventDefault();
    });
    registration.querySelector('[data-new]')?.addEventListener('click', () => {
        addPerson({kind: 'new'})?.querySelector(document.documentElement.lang === 'en' ? '[data-field=full_name_en]' : '[data-field=full_name_ar]').focus();
    });

    async function searchPeople() {
        pending?.abort();
        const query = lookup.value.trim();
        results.replaceChildren();
        if (query.length < 2) {
            status.textContent = localize('أدخل حرفين على الأقل.');
            return;
        }
        const request = new AbortController();
        pending = request;
        status.textContent = localize('جارٍ البحث…');
        try {
            const response = await fetch(registration.dataset.search + '?' + new URLSearchParams({q: query}), {
                headers: {Accept: 'application/json'},
                signal: request.signal,
            });
            if (!response.ok || response.redirected) throw new Error('Search failed');
            const people = await response.json();
            status.textContent = people.length ? localize('اختر من النتائج المتاحة.') : localize('لا توجد نتائج مطابقة.');
            for (const person of people) {
                const li = document.createElement('li');
                const button = document.createElement('button');
                button.className = 'w-full py-2 text-start';
                button.type = 'button';
                button.disabled = Boolean(person.household) || [...members.querySelectorAll('[data-field=id]')].some(input => input.value === person.id);
                const alternate = [person.full_name_ar, person.full_name_en].find(name => name && name !== person.display_name);
                const label = [person.display_name, alternate, person.beneficiary_number, person.national_id].filter(Boolean).join(' · ');
                button.textContent = label + (person.household ? localize(' — عضو في أسرة ') + person.household : '');
                button.addEventListener('click', () => {
                    const row = addPerson({kind: 'existing', id: person.id, label});
                    if (row) {
                        button.disabled = true;
                        row.querySelector('[data-field=relationship]').focus();
                    }
                });
                li.append(button);
                results.append(li);
            }
        } catch (error) {
            if (error.name !== 'AbortError') status.textContent = localize('تعذّر البحث. أعد المحاولة.');
        }
    }

    registration.querySelector('[data-search-button]').addEventListener('click', searchPeople);
    lookup.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault();
            searchPeople();
        }
    });
}
