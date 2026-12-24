@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('التوزيع'))
@section('width', 'pos-screen')
@section('content')
<x-page-heading :title="__('نقطة التوزيع')" :description="$campaign->name.' · '.$center->name" />

<div id="banner" class="hidden" role="status" aria-live="polite" aria-atomic="true"></div>

<section id="search" class="space-y-3 card">
    <div class="pos-methods">
        <button type="button" id="tab-manual" aria-controls="pane-manual" aria-pressed="true">{{ __('رقم الهوية') }}</button>
        <button type="button" id="tab-qr" aria-controls="pane-qr" aria-pressed="false">{{ __('مسح') }} QR</button>
    </div>

    <div id="pane-manual">
        <label for="nid" class="mb-1 block text-sm font-medium">{{ \App\Support\LocalizedText::display('رقم الهوية') }}</label>
        <div class="pos-identify">
            <input id="nid" inputmode="numeric" autocomplete="off" dir="ltr"
                   class="min-w-0 flex-1 rounded border border-slate-300 p-4 text-xl">
            <button type="button" id="go" class="btn btn-primary">{{ __('بحث') }}</button>
        </div>
    </div>

    <div id="pane-qr" class="hidden">
        <video id="video" class="w-full rounded bg-black" playsinline muted></video>
        <p id="qr-msg" class="mt-2 text-sm text-slate-600"></p>
    </div>
</section>

<section id="result" class="mt-4 hidden space-y-4"></section>

<script>
(function () {
    const LOOKUP = @json($lookupUrl);
    const DELIVER = @json($deliverUrl);
    const CAN_APPROVE = @json($canApproveException);
    const CSRF = document.querySelector('meta[name=csrf-token]').content;

    const $ = (id) => document.getElementById(id);
    const banner = $('banner'), result = $('result'), nid = $('nid');
    let stream = null, scanTimer = null, resetTimer = null, busy = false, cameraGeneration = 0;

    const uuid = () => (crypto.randomUUID ? crypto.randomUUID() : 'k' + Date.now() + Math.random().toString(16).slice(2));

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s ?? '';
        return d.innerHTML.replaceAll('"', '&quot;').replaceAll("'", '&#39;');
    }

    function showBanner(ok, text) {
        banner.className = 'status-banner ' + (ok ? 'status-ok' : 'status-error');
        banner.textContent = (ok ? '✔ ' : '✖ ') + text;
    }
    function clearBanner() { banner.className = 'hidden'; banner.textContent = ''; }

    async function post(url, body) {
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
            body: JSON.stringify(body),
        });
        let data = {};
        try { data = await res.json(); } catch (e) {}
        if (!res.ok) {
            const first = data.errors ? Object.values(data.errors)[0][0] : null;
            const error = new Error(first || data.message || '{!! \App\Support\LocalizedText::javascript('حدث خطأ') !!} (' + res.status + ')');
            error.previousAssistance = data.previous_assistance;
            throw error;
        }
        return data;
    }

    // ---- search method memory (per device) ----
    function setMethod(m) {
        try { localStorage.setItem('ohon.pos.method', m); } catch {}
        $('pane-manual').classList.toggle('hidden', m !== 'manual');
        $('pane-qr').classList.toggle('hidden', m !== 'qr');
        $('tab-manual').setAttribute('aria-pressed', String(m === 'manual'));
        $('tab-qr').setAttribute('aria-pressed', String(m === 'qr'));
        if (m === 'qr') startScan(); else { stopScan(); nid.focus(); }
    }

    // ---- QR scanning (camera stops after a successful scan) ----
    function stopScan() {
        cameraGeneration++;
        if (scanTimer) { clearInterval(scanTimer); scanTimer = null; }
        if (stream) { stream.getTracks().forEach((t) => t.stop()); stream = null; }
        $('video').srcObject = null;
    }
    async function startScan() {
        stopScan();
        const generation = cameraGeneration;
        const msg = $('qr-msg');
        if (!('BarcodeDetector' in window) || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            msg.textContent = '{!! \App\Support\LocalizedText::javascript('المسح غير مدعوم في هذا المتصفح أو الاتصال (يلزم') !!} HTTPS). {!! \App\Support\LocalizedText::javascript('استخدم رقم الهوية.') !!}';
            return;
        }
        try {
            const detector = new BarcodeDetector({ formats: ['qr_code'] });
            const camera = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            if (cameraGeneration !== generation) { camera.getTracks().forEach(track => track.stop()); return; }
            stream = camera;
            const v = $('video');
            v.srcObject = stream;
            await v.play();
            if (cameraGeneration !== generation) return;
            msg.textContent = '{!! \App\Support\LocalizedText::javascript('وجّه الكاميرا نحو رمز') !!} QR';
            scanTimer = setInterval(async () => {
                if (busy) return;
                try {
                    const codes = await detector.detect(v);
                    if (codes.length && cameraGeneration === generation) {
                        stopScan();
                        nid.value = codes[0].rawValue.trim();
                        search();
                    }
                } catch (e) {}
            }, 300);
        } catch (e) {
            msg.textContent = '{!! \App\Support\LocalizedText::javascript('تعذر فتح الكاميرا. استخدم رقم الهوية.') !!}';
        }
    }

    // ---- lookup ----
    async function search() {
        const value = nid.value.trim();
        if (!value || busy) return;
        clearTimeout(resetTimer);
        $('go').disabled = true;
        $('search').setAttribute('aria-busy', 'true');
        busy = true;
        clearBanner();            // a new operation starts: the last message can go
        result.classList.add('hidden');
        try {
            const data = await post(LOOKUP, { national_id: value });
            render(data);
        } catch (e) {
            showBanner(false, e.message);
        } finally {
            $('go').disabled = false;
            $('search').setAttribute('aria-busy', 'false');
            busy = false;
        }
    }

    function render(data) {
        const b = data.beneficiary;
        let html = '<div class="card pos-result-card"><div class="text-2xl font-bold"><bdi>' + esc(b.name) + '</bdi></div>'
            + '<div class="text-slate-600" dir="ltr">' + esc(b.national_id) + ' · ' + esc(b.number) + '</div>'
            + (data.is_household_head ? '<div class="mt-1 text-sm">{!! \App\Support\LocalizedText::javascript('رب الأسرة') !!}</div>' : '')
            + (b.active ? '' : '<div class="mt-1 font-semibold text-red-700">{!! \App\Support\LocalizedText::javascript('غير فعّال') !!}</div>') + '</div>';

        if (!data.entitlements.length) {
            html += '<div class="rounded-lg bg-amber-100 p-4 font-semibold">{!! \App\Support\LocalizedText::javascript('لا يوجد استحقاق في هذه الحملة.') !!}</div>';
        }
        data.entitlements.forEach((e) => {
            html += '<form class="space-y-3 card" data-ent="' + esc(e.entitlement_id) + '" data-key="' + uuid() + '">';
            if (e.scheduled_on) html += '<p class="mb-2 text-sm">{!! \App\Support\LocalizedText::javascript('يوم التوزيع') !!} · <bdi>' + esc(e.scheduled_on) + '</bdi></p>';
            if (e.early_delivery && e.at_this_center) {
                const message = e.early_delivery === 'block'
                    ? '{!! \App\Support\LocalizedText::javascript('لا يمكن التسليم قبل الموعد المحدد.') !!}'
                    : '{!! \App\Support\LocalizedText::javascript('الموعد لم يحن بعد. تسمح هذه الحملة بالتسليم المبكر.') !!}';
                html += '<p role="alert" class="rounded bg-amber-100 p-3 text-amber-950">' + message + '</p>';
            }
            if (!e.at_this_center) html += '<div class="rounded bg-red-100 p-3 font-semibold text-red-800">{!! \App\Support\LocalizedText::javascript('مسجّل لمركز توزيع آخر.') !!}</div>';
            if (e.status === 'complete' || e.status === 'closed') html += '<div class="rounded bg-slate-200 p-3 font-semibold">{!! \App\Support\LocalizedText::javascript('الحالة') !!}: ' + (e.status === 'complete' ? '{!! \App\Support\LocalizedText::javascript('مكتمل') !!}' : '{!! \App\Support\LocalizedText::javascript('مغلق') !!}') + '</div>';
            e.items.forEach((it) => {
                html += '<div class="pos-line flex items-center justify-between gap-3"><div><div class="font-semibold">' + esc(it.name) + '</div>'
                    + '<div class="text-sm text-slate-600">{!! \App\Support\LocalizedText::javascript('المتبقي') !!}: ' + esc(it.remaining) + ' ' + esc(it.unit) + '</div></div>'
                    + '<input type="number" step="0.01" min="0" max="' + esc(it.remaining) + '" value="' + esc(it.remaining) + '" data-type="' + esc(it.aid_type_id) + '" '
                    + 'class="w-28 rounded border border-slate-300 p-3 text-lg" dir="ltr" aria-label="' + esc(it.name) + '"></div>';
            });
            html += '<div class="previous-assistance hidden rounded bg-amber-100 p-3 text-amber-950" role="status"></div>'
                + (CAN_APPROVE ? '<label class="exception-box hidden block">{!! \App\Support\LocalizedText::javascript('سبب اعتماد الاستثناء') !!}<textarea class="exception-reason mt-1 w-full rounded border p-2" rows="2" maxlength="500"></textarea></label>' : '')
                + '<label class="flex items-center gap-2"><input type="checkbox" class="proxy h-5 w-5"> {!! \App\Support\LocalizedText::javascript('المستلم شخص آخر') !!}</label>'
                + '<div class="proxy-box hidden space-y-2"><input class="rname w-full rounded border border-slate-300 p-3" placeholder="{!! \App\Support\LocalizedText::javascript('اسم المستلم') !!}">'
                + '<input class="rnid w-full rounded border border-slate-300 p-3" placeholder="{!! \App\Support\LocalizedText::javascript('رقم هوية المستلم') !!}" inputmode="numeric" dir="ltr"></div>'
                + '<button type="submit" class="btn btn-primary pos-confirm w-full"' + (!e.at_this_center || e.early_delivery === 'block' || e.status === 'complete' || e.status === 'closed' ? ' disabled' : '') + '>{!! \App\Support\LocalizedText::javascript('تأكيد التسليم') !!}</button></form>';
        });
        result.innerHTML = html;
        result.classList.remove('hidden');

        result.querySelectorAll('form').forEach((f) => {
            const cb = f.querySelector('.proxy');
            const e = data.entitlements.find((item) => item.entitlement_id === f.dataset.ent);
            showPreviousAssistance(f, e.previous_assistance);
            cb.addEventListener('change', () => f.querySelector('.proxy-box').classList.toggle('hidden', !cb.checked));
            f.addEventListener('submit', (ev) => { ev.preventDefault(); confirmDelivery(f); });
        });
    }

    function showPreviousAssistance(form, history) {
        form.reviewedHistory = Object.fromEntries(history.map((row) => [row.aid_type_id, row.version]));
        const warning = form.querySelector('.previous-assistance');
        warning.classList.toggle('hidden', !history.length);
        warning.innerHTML = history.length ? '<p class="font-bold">{!! \App\Support\LocalizedText::javascript('سبق تسليم هذا النوع من المساعدة داخل المنظمة.') !!}</p>'
            + '<ul class="my-2 list-disc ps-5">' + history.map((row) => '<li>' + esc(row.aid_name) + ' · ' + esc(row.campaign)
                + ' · <bdi>' + esc(row.date) + '</bdi> · ' + esc(row.quantity) + ' ' + esc(row.unit)
                + ' ({!! \App\Support\LocalizedText::javascript('عدد عمليات التسليم السابقة') !!}: ' + esc(row.count) + ')</li>').join('') + '</ul>'
            + (CAN_APPROVE ? '' : '<p>{!! \App\Support\LocalizedText::javascript('تتطلب هذه المساعدة اعتماد مدير المنظمة. يمكنك تصفير كميتها للمتابعة ببقية البنود.') !!}</p>') : '';
        form.querySelector('.exception-box')?.classList.toggle('hidden', !history.length);
    }

    // ---- confirm ----
    async function confirmDelivery(f) {
        if (busy) return;               // no double press
        busy = true;
        const btn = f.querySelector('button[type=submit]');
        btn.disabled = true;
        clearBanner();
        const quantities = {};
        f.querySelectorAll('input[data-type]').forEach((i) => { quantities[i.dataset.type] = i.value === '' ? 0 : i.value; });
        const proxy = f.querySelector('.proxy').checked;
        try {
            const data = await post(DELIVER, {
                entitlement_id: f.dataset.ent,
                request_key: f.dataset.key,   // same key on retry: the server never delivers twice
                quantities,
                recipient: proxy ? { name: f.querySelector('.rname').value, national_id: f.querySelector('.rnid').value } : null,
                exception_reason: f.querySelector('.exception-reason')?.value || null,
                reviewed_history: CAN_APPROVE ? f.reviewedHistory : null,
            });
            showBanner(true, '{!! \App\Support\LocalizedText::javascript('تم التسليم إلى') !!}: ' + data.recipient + (data.receipt_reference ? ' · ' + data.receipt_reference : ''));
            resetTimer = setTimeout(() => { // success: back to search after ~2 seconds, message stays
                result.classList.add('hidden'); result.innerHTML = '';
                nid.value = '';
                if ($('tab-qr').getAttribute('aria-pressed') === 'true') startScan(); else nid.focus();
            }, 2000);
        } catch (e) {
            if (e.previousAssistance) {
                showPreviousAssistance(f, e.previousAssistance);
                f.querySelector('.exception-reason')?.focus();
            }
            showBanner(false, e.message);   // failure: screen is NOT reset
            btn.disabled = false;
        } finally { busy = false; }
    }

    $('go').addEventListener('click', search);
    nid.addEventListener('keydown', (e) => { if (e.key === 'Enter') search(); });
    $('tab-manual').addEventListener('click', () => setMethod('manual'));
    $('tab-qr').addEventListener('click', () => setMethod('qr'));
    window.addEventListener('pagehide', stopScan);
    try { setMethod(localStorage.getItem('ohon.pos.method') === 'qr' ? 'qr' : 'manual'); } catch { setMethod('manual'); }
})();
</script>
@endsection
