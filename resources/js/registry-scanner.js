import {localize} from './locale';
const form = document.querySelector('[data-registry-search]');

if (form) {
    const launch = form.querySelector('[data-scan-registry]');
    const status = form.querySelector('[data-scan-status]');
    const dialog = form.querySelector('[data-scan-dialog]');
    const video = dialog.querySelector('video');
    let stream;
    let interval;
    let session = 0;

    function stop() {
        session++;
        clearInterval(interval);
        stream?.getTracks().forEach(track => track.stop());
        stream = undefined;
        video.srcObject = null;
    }

    dialog.addEventListener('close', stop);
    window.addEventListener('pagehide', stop);

    launch.addEventListener('click', async () => {
        if (!('BarcodeDetector' in window) || !navigator.mediaDevices?.getUserMedia) {
            status.textContent = localize('المسح بالكاميرا غير متاح في هذا المتصفح. اكتب الهوية أو استخدم قارئ QR متصلًا بالجهاز.');
            form.elements.q.focus();
            return;
        }
        launch.disabled = true;
        status.textContent = '';
        const active = ++session;
        try {
            const detector = new BarcodeDetector({formats: ['qr_code']});
            const camera = await navigator.mediaDevices.getUserMedia({video: {facingMode: {ideal: 'environment'}}});
            if (session !== active) {
                camera.getTracks().forEach(track => track.stop());
                return;
            }
            stream = camera;
            dialog.showModal();
            video.srcObject = camera;
            await video.play();
            let scanning = false;
            interval = setInterval(async () => {
                if (scanning || video.readyState < 2) return;
                scanning = true;
                try {
                    const [code] = await detector.detect(video);
                    if (session !== active || !code?.rawValue || code.rawValue.length > 30) return;
                    dialog.close();
                    form.elements.q.value = code.rawValue;
                    form.elements.field.value = 'qr';
                    form.requestSubmit();
                } catch {
                    if (session === active) status.textContent = localize('تعذّرت قراءة الرمز. جرّب إدخال الهوية.');
                } finally {
                    scanning = false;
                }
            }, 275);
        } catch {
            if (dialog.open) dialog.close();
            stop();
            status.textContent = localize('تعذّر تشغيل الكاميرا. اكتب رقم الهوية في خانة البحث.');
        } finally {
            launch.disabled = false;
        }
    });
}
