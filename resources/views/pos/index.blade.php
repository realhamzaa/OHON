@extends('layouts.app')
@section('title', 'التوزيع')
@section('content')
<div class="mb-3 text-sm text-slate-600">{{ $campaign->name }} - {{ $center->name }}</div>

<div id="banner" class="mb-3 hidden rounded-lg p-4 text-lg font-semibold" role="status" aria-live="polite"></div>

<section id="search" class="space-y-3 rounded-lg bg-white p-4 shadow">
    <div class="grid grid-cols-2 gap-2" role="tablist">
        <button type="button" id="tab-manual" class="rounded p-3 font-semibold">رقم الهوية</button>
        <button type="button" id="tab-qr" class="rounded p-3 font-semibold">مسح QR</button>
    </div>

    <div id="pane-manual">
        <label for="nid" class="mb-1 block text-sm font-medium">رقم الهوية</label>
        <div class="flex gap-2">
            <input id="nid" inputmode="numeric" autocomplete="off" dir="ltr"
                   class="min-w-0 flex-1 rounded border border-slate-300 p-4 text-xl">
            <button type="button" id="go" class="rounded bg-emerald-700 px-6 text-lg font-semibold text-white">بحث</button>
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
    const CSRF = document.querySelector('meta[name=csrf-token]').content;

    const $ = (id) => document.getElementById(id);
    const banner = $('banner'), result = $('result'), nid = $('nid');
    let stream = null, scanTimer = null, busy = false;

    const uuid = () => (crypto.randomUUID ? crypto.randomUUID() : 'k' + Date.now() + Math.random().toString(16).slice(2));

    function esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

    function showBanner(ok, text) {
        banner.className = 'mb-3 rounded-lg p-4 text-lg font-semibold ' + (ok ? 'bg-emerald-600 text-white' : 'bg-red-600 text-white');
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
            throw new Error(first || data.message || 'حدث خطأ (' + res.status + ')');
        }
        return data;
    }

    // ---- search method memory (per device) ----
    function setMethod(m) {
        localStorage.setItem('ohon.pos.method', m);
        $('pane-manual').classList.toggle('hidden', m !== 'manual');
        $('pane-qr').classList.toggle('hidden', m !== 'qr');
        $('tab-manual').className = 'rounded p-3 font-semibold ' + (m === 'manual' ? 'bg-slate-900 text-white' : 'bg-slate-200');
        $('tab-qr').className = 'rounded p-3 font-semibold ' + (m === 'qr' ? 'bg-slate-900 text-white' : 'bg-slate-200');
        if (m === 'qr') startScan(); else { stopScan(); nid.focus(); }
    }

    // ---- QR scanning (camera stops after a successful scan) ----
    function stopScan() {
        if (scanTimer) { clearInterval(scanTimer); scanTimer = null; }
        if (stream) { stream.getTracks().forEach((t) => t.stop()); stream = null; }
        $('video').srcObject = null;
    }
    async function startScan() {
        const msg = $('qr-msg');
        if (!('BarcodeDetector' in window) || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            msg.textContent = 'المسح غير مدعوم في هذا المتصفح أو الاتصال (يلزم HTTPS). استخدم رقم الهوية.';
            return;
        }
        try {
            const detector = new BarcodeDetector({ formats: ['qr_code'] });
            stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            const v = $('video');
            v.srcObject = stream;
            await v.play();
            msg.textContent = 'وجّه الكاميرا نحو رمز QR';
            scanTimer = setInterval(async () => {
                if (busy) return;
                try {
                    const codes = await detector.detect(v);
                    if (codes.length) {
                        stopScan();
                        nid.value = codes[0].rawValue.trim();
                        search();
                    }
                } catch (e) {}
            }, 300);
        } catch (e) {
            msg.textContent = 'تعذر فتح الكاميرا. استخدم رقم الهوية.';
        }
    }

    // ---- lookup ----
    async function search() {
        const value = nid.value.trim();
        if (!value || busy) return;
        busy = true;
        clearBanner();            // a new operation starts: the last message can go
        result.classList.add('hidden');
        try {
            const data = await post(LOOKUP, { national_id: value });
            render(data);
        } catch (e) {
            showBanner(false, e.message);
        } finally { busy = false; }
    }

    function render(data) {
        const b = data.beneficiary;
        let html = '<div class="rounded-lg bg-white p-4 shadow"><div class="text-2xl font-bold">' + esc(b.name) + '</div>'
            + '<div class="text-slate-600" dir="ltr">' + esc(b.national_id) + ' · ' + esc(b.number) + '</div>'
            + (data.is_household_head ? '<div class="mt-1 text-sm">رب الأسرة</div>' : '')
            + (b.active ? '' : '<div class="mt-1 font-semibold text-red-700">غير فعّال</div>') + '</div>';

        if (!data.entitlements.length) {
            html += '<div class="rounded-lg bg-amber-100 p-4 font-semibold">لا يوجد استحقاق في هذه الحملة.</div>';
        }
        data.entitlements.forEach((e, i) => {
            html += '<form class="space-y-3 rounded-lg bg-white p-4 shadow" data-ent="' + esc(e.entitlement_id) + '" data-key="' + uuid() + '">';
            if (!e.at_this_center) html += '<div class="rounded bg-red-100 p-3 font-semibold text-red-800">مسجّل لمركز توزيع آخر.</div>';
            if (e.status === 'complete' || e.status === 'closed') html += '<div class="rounded bg-slate-200 p-3 font-semibold">الحالة: ' + (e.status === 'complete' ? 'مكتمل' : 'مغلق') + '</div>';
            e.items.forEach((it) => {
                html += '<div class="flex items-center justify-between gap-3"><div><div class="font-semibold">' + esc(it.name) + '</div>'
                    + '<div class="text-sm text-slate-600">المتبقي: ' + esc(it.remaining) + ' ' + esc(it.unit) + '</div></div>'
                    + '<input type="number" step="0.01" min="0" max="' + esc(it.remaining) + '" value="' + esc(it.remaining) + '" data-type="' + esc(it.aid_type_id) + '" '
                    + 'class="w-28 rounded border border-slate-300 p-3 text-lg" dir="ltr" aria-label="' + esc(it.name) + '"></div>';
            });
            html += '<label class="flex items-center gap-2"><input type="checkbox" class="proxy h-5 w-5"> المستلم شخص آخر</label>'
                + '<div class="proxy-box hidden space-y-2"><input class="rname w-full rounded border border-slate-300 p-3" placeholder="اسم المستلم">'
                + '<input class="rnid w-full rounded border border-slate-300 p-3" placeholder="رقم هوية المستلم" inputmode="numeric" dir="ltr"></div>'
                + '<button type="submit" class="w-full rounded bg-emerald-700 p-4 text-xl font-bold text-white disabled:opacity-50">تأكيد التسليم</button></form>';
        });
        result.innerHTML = html;
        result.classList.remove('hidden');

        result.querySelectorAll('form').forEach((f) => {
            const cb = f.querySelector('.proxy');
            cb.addEventListener('change', () => f.querySelector('.proxy-box').classList.toggle('hidden', !cb.checked));
            f.addEventListener('submit', (ev) => { ev.preventDefault(); confirmDelivery(f); });
        });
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
            });
            showBanner(true, 'تم التسليم إلى: ' + data.recipient);
            setTimeout(() => {              // success: back to search after ~2 seconds, message stays
                result.classList.add('hidden'); result.innerHTML = '';
                nid.value = '';
                if (localStorage.getItem('ohon.pos.method') === 'qr') startScan(); else nid.focus();
            }, 2000);
        } catch (e) {
            showBanner(false, e.message);   // failure: screen is NOT reset
            btn.disabled = false;
        } finally { busy = false; }
    }

    $('go').addEventListener('click', search);
    nid.addEventListener('keydown', (e) => { if (e.key === 'Enter') search(); });
    $('tab-manual').addEventListener('click', () => setMethod('manual'));
    $('tab-qr').addEventListener('click', () => setMethod('qr'));
    setMethod(localStorage.getItem('ohon.pos.method') === 'qr' ? 'qr' : 'manual');
})();
</script>
@endsection
