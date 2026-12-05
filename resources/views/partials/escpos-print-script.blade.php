<script src="https://cdn.jsdelivr.net/npm/qz-tray@2.2.4/qz-tray.min.js" data-navigate-once></script>
<script>
    window.ensureQzLoaded = function() {
        if (typeof window.qz !== 'undefined') {
            return Promise.resolve(window.qz);
        }

        if (window.__qzScriptLoadingPromise) {
            return window.__qzScriptLoadingPromise;
        }

        window.__qzScriptLoadingPromise = new Promise(function(resolve, reject) {
            var script = document.createElement('script');
            script.src = 'https://cdn.jsdelivr.net/npm/qz-tray@2.2.4/qz-tray.min.js';
            script.async = true;
            script.onload = function() {
                if (typeof window.qz !== 'undefined') {
                    resolve(window.qz);
                } else {
                    window.__qzScriptLoadingPromise = null;
                    reject(new Error('Library QZ Tray gagal diinisialisasi.'));
                }
            };
            script.onerror = function() {
                window.__qzScriptLoadingPromise = null;
                reject(new Error('Gagal memuat library QZ Tray dari CDN.'));
            };
            document.head.appendChild(script);
        });

        return window.__qzScriptLoadingPromise;
    };

    // Setup QZ Security (Certificate & Signature Promises)
    window.setupQzSecurity = function() {
        if (typeof window.qz === 'undefined') return;
        if (window.__qzSecurityConfigured) return;

        window.__qzSecurityConfigured = true;

        // 1. Set Certificate Promise (Public Certificate)
        qz.security.setCertificatePromise(function(resolve, reject) {
            fetch('/qz/digital-certificate.txt?_t=' + Date.now(), { cache: 'no-store' })
                .then(function(response) {
                    if (!response.ok) throw new Error('Gagal memuat /qz/digital-certificate.txt');
                    return response.text();
                })
                .then(resolve)
                .catch(function(err) {
                    console.error('[QZ Security] Error memuat sertifikat:', err);
                    reject(err);
                });
        });

        // 2. Set Signature Algorithm & Promise (SHA512 signed via Laravel backend)
        qz.security.setSignatureAlgorithm("SHA512");
        qz.security.setSignaturePromise(function(toSign) {
            return function(resolve, reject) {
                fetch('/qz/sign?request=' + encodeURIComponent(toSign))
                    .then(function(response) {
                        if (!response.ok) throw new Error('Gagal mendapatkan signature dari server');
                        return response.text();
                    })
                    .then(resolve)
                    .catch(function(err) {
                        console.error('[QZ Security] Error mendapatkan signature:', err);
                        reject(err);
                    });
            };
        });
    };

    if (typeof window.qz !== 'undefined') {
        window.setupQzSecurity();
    }

    window.qzListPrinters = async function() {
        await window.ensureQzLoaded();
        window.setupQzSecurity();
        if (!qz.websocket.isActive()) {
            await qz.websocket.connect();
        }
        const printers = await qz.printers.find();
        return Array.isArray(printers) ? printers : (printers ? [printers] : []);
    };

    window.detectAndroidPrintClient = function() {
        var ua = navigator.userAgent || '';
        if (/Android/i.test(ua)) {
            return true;
        }
        if (navigator.userAgentData && navigator.userAgentData.platform === 'Android') {
            return true;
        }
        // Fallback jika Chrome di HP/Tablet Android menyalakan mode "Situs Desktop"
        var isLinuxDesktopUa = /Linux\s+(x86_64|aarch64|armv\w+|i686)/i.test(ua) && !/CrOS/i.test(ua);
        if (isLinuxDesktopUa && (navigator.maxTouchPoints || 0) > 0) {
            return true;
        }
        return false;
    };

    window.prosesPrintBase64 = function(base64Data, printerName) {
        if (typeof printerName === 'undefined') printerName = 'PrinterKasir';
        var namaPrinter = (printerName && printerName.trim() !== '') ? printerName.trim() : 'PrinterKasir';

        qz.printers.find(namaPrinter).then(function(printer) {
            console.log('Printer ditemukan: ' + printer);
            var config = qz.configs.create(printer);

            var dataStruk = [{
                type: 'raw',
                format: 'base64',
                data: base64Data
            }];

            return qz.print(config, dataStruk);
        }).then(function() {
            console.log('%c[QZ Tray] Struk berhasil dicetak tanpa dialog ke ' + namaPrinter + '!', 'color: green; font-weight: bold;');
        }).catch(function(err) {
            console.error('Gagal mencetak ke ' + namaPrinter + ': ', err);
            alert("Gagal mencetak ke printer '" + namaPrinter + "'. Pastikan QZ Tray aktif dan nama printer sesuai di menu Pengaturan Printer.");
        });
    };

    window.cetakDenganQZ = function(base64Data, printerName) {
        if (typeof printerName === 'undefined') printerName = 'PrinterKasir';

        window.ensureQzLoaded().then(function() {
            window.setupQzSecurity();

            if (!qz.websocket.isActive()) {
                console.log('[QZ Tray] Menghubungkan ke WebSocket QZ Tray...');
                qz.websocket.connect().then(function() {
                    console.log('%c[QZ Tray] Berhasil terhubung ke QZ Tray (Secured)!', 'color: green; font-weight: bold;');
                    window.prosesPrintBase64(base64Data, printerName);
                }).catch(function(err) {
                    console.error('Gagal terhubung ke QZ.', err);
                    alert('Pastikan aplikasi QZ Tray sudah berjalan di komputer ini!');
                });
            } else {
                window.prosesPrintBase64(base64Data, printerName);
            }
        }).catch(function(err) {
            console.error('Library QZ Tray gagal dimuat:', err);
            alert('Library QZ Tray belum dimuat di browser.');
        });
    };

    window.registerEscposPrintListeners = function() {
        if (window.__escposPrintListenerBound || typeof window.Livewire === 'undefined') {
            return;
        }
        window.__escposPrintListenerBound = true;

        // Handler tombol cetak bawaan
        Livewire.on('print-receipt', function(event) {
            console.log('Event cetak diterima:', event);

            // Parsing payload Livewire v3/v4
            var payload = Array.isArray(event) ? (event[0] || {}) : ((event && event.detail) ? event.detail : (event || {}));
            var base64Data = payload.base64Data || payload.base64;
            var orderNumber = payload.orderNumber || 'terbaru';
            var printerName = payload.printerName || 'PrinterKasir';
            var printMethod = String(payload.printMethod || 'auto').toLowerCase();

            if (!base64Data) {
                console.error('Gagal! Data base64 tidak ditemukan.', payload);
                alert('Data struk gagal dibuat.');
                return;
            }

            var useRawbt = printMethod === 'rawbt' || (printMethod !== 'qz' && window.detectAndroidPrintClient());

            if (useRawbt) {
                // ==========================================
                // JALUR ANDROID / RAWBT
                // ==========================================
                console.log('Membuka RawBT (mode: ' + printMethod + ', order: ' + orderNumber + ')...');
                window.location.href = 'rawbt:base64,' + base64Data;
            } else {
                // ==========================================
                // JALUR PC/DESKTOP: Gunakan QZ Tray
                // ==========================================
                console.log('Menggunakan QZ Tray (mode: ' + printMethod + ') ke printer:', printerName);
                window.cetakDenganQZ(base64Data, printerName);
            }
        });

        // Handler TOMBOL UJI COBA QZ SILENT PRINT
        Livewire.on('print-receipt-silent', function(event) {
            console.log('%c[QZ Silent Test] Event cetak diterima:', 'color: #9333ea; font-weight: bold;', event);

            var payload = Array.isArray(event) ? (event[0] || {}) : ((event && event.detail) ? event.detail : (event || {}));
            var base64Data = payload.base64Data || payload.base64;
            var orderNumber = payload.orderNumber || 'terbaru';
            var printerName = payload.printerName || 'PrinterKasir';

            if (!base64Data) {
                console.error('[QZ Silent Test] Gagal! Data base64 tidak ditemukan.', payload);
                alert('Data struk gagal dibuat.');
                return;
            }

            console.log('%c[QZ Silent Test] Menjalankan cetak dengan validasi sertifikat ke printer:', 'color: #9333ea;', printerName);
            window.cetakDenganQZ(base64Data, printerName);
        });
    };

    if (typeof window.Livewire !== 'undefined') {
        window.registerEscposPrintListeners();
    }
    document.addEventListener('livewire:init', window.registerEscposPrintListeners);
    document.addEventListener('livewire:initialized', window.registerEscposPrintListeners);
    document.addEventListener('livewire:navigated', window.registerEscposPrintListeners);
</script>
