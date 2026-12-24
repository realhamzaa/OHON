for (const form of document.querySelectorAll('[data-existing-batches]')) {
    const warehouse = form.querySelector('[name="warehouse_id"]');
    const item = form.querySelector('[name="stock_item_id"]');
    const batch = form.querySelector('[name="batch_id"]');
    const search = form.querySelector('[data-batch-search]');
    const status = form.querySelector('[data-batch-status]');
    let request;
    let timer;

    const load = async () => {
        request?.abort();
        const pending = new AbortController();
        request = pending;
        const selected = batch.value || batch.dataset.initial;
        batch.dataset.initial = '';
        batch.options.length = 1;
        status.hidden = true;
        if (!warehouse.value || !item.value) return;

        const url = new URL(form.dataset.existingBatches, location.origin);
        url.search = new URLSearchParams({warehouse_id: warehouse.value, stock_item_id: item.value, q: search.value, selected: selected || ''});
        try {
            const response = await fetch(url, {signal: pending.signal, headers: {Accept: 'application/json'}});
            if (!response.ok) throw new Error('Unable to load lots');
            const rows = await response.json();
            if (pending.signal.aborted) return;
            for (const row of rows) {
                const label = [row.batch_no, row.supplier_lot, row.expires_on].filter(Boolean).join(' · ');
                batch.add(new Option(label, row.id, false, row.id === selected));
            }
        } catch (error) {
            if (error.name !== 'AbortError') status.hidden = false;
        }
    };

    warehouse.addEventListener('change', load);
    item.addEventListener('change', load);
    search.addEventListener('input', () => {
        clearTimeout(timer);
        request?.abort();
        timer = setTimeout(load, 250);
    });
    load();
}
