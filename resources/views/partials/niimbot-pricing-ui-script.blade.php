<script data-navigate-once>
    (function () {
        if (typeof window.createNiimbotPricingUI === 'function') {
            return;
        }

        const MODULE_MISSING_MSG =
            "Modul printer Niimbot B1 belum termuat di browser. Pastikan di server sudah dijalankan 'npm install && npm run build', lalu lakukan hard refresh (Ctrl+Shift+R).";

        const FALLBACK_PRESETS = {
            '50x30': { label: '50×30 mm', widthMm: 50, heightMm: 30 },
            '40x30': { label: '40×30 mm', widthMm: 40, heightMm: 30 },
            '50x20': { label: '50×20 mm', widthMm: 50, heightMm: 20 },
            '40x20': { label: '40×20 mm', widthMm: 40, heightMm: 20 },
            '50x50': { label: '50×50 mm', widthMm: 50, heightMm: 50 },
            custom: { label: 'Custom', widthMm: 50, heightMm: 30 },
        };

        const FALLBACK_LABEL_TYPES = [
            { value: 1, label: 'Gap / Celah (Standar)' },
            { value: 2, label: 'Black Mark (Garis Hitam)' },
            { value: 3, label: 'Continuous (Tanpa Celah)' },
            { value: 5, label: 'Transparan' },
        ];

        const FALLBACK_ORDER = {
            ios: ['headerLeft', 'headerRight', 'productName', 'pillGaransi', 'pillFisik', 'pillBh', 'price', 'warrantyUntil', 'cornerTag', 'barcode', 'imeiText'],
            android: ['headerLeft', 'headerRight', 'productName', 'pillGaransi', 'pillFisik', 'pillRamInternal', 'price', 'warrantyUntil', 'cornerTag', 'barcode', 'imeiText'],
        };

        const FALLBACK_COMMON = {
            headerLeft: { label: 'Header Kiri', kind: 'text', visible: true, x: 12, y: 8, fontSize: 18, bold: true, align: 'left', maxWidth: 190, text: 'GSK STORE' },
            headerRight: { label: 'Header Kanan', kind: 'text', visible: true, x: 372, y: 8, fontSize: 16, bold: false, align: 'right', maxWidth: 190, text: '#BISADIPERCAYA' },
            productName: { label: 'Nama Produk', kind: 'text', visible: true, x: 192, y: 34, fontSize: 30, bold: true, align: 'center', maxWidth: 364 },
            pillGaransi: { label: 'Kapsul Garansi', kind: 'capsule', visible: true, x: 68, y: 78, title: 'Garansi', titleFontSize: 13, fontSize: 21, bold: true, boxW: 114, boxH: 38 },
            pillFisik: { label: 'Kapsul Fisik', kind: 'capsule', visible: true, x: 192, y: 78, title: 'Kondisi Fisik', titleFontSize: 13, fontSize: 19, bold: true, boxW: 118, boxH: 38 },
            price: { label: 'Harga Jual', kind: 'price', visible: true, x: 184, y: 156, fontSize: 38, bold: true, align: 'center', maxWidth: 340, prefix: 'Rp. ', priceFormat: 'full' },
            warrantyUntil: { label: 'Garansi s/d', kind: 'warranty', visible: true, x: 12, y: 204, fontSize: 16, bold: true, align: 'left', maxWidth: 235, prefix: 'Garansi s/d ', text: '' },
            cornerTag: { label: 'Tag Kanan Bawah', kind: 'text', visible: true, x: 372, y: 200, fontSize: 22, bold: true, align: 'right', maxWidth: 140, text: '' },
            barcode: { label: 'Barcode / QR', kind: 'code', visible: false, x: 192, y: 192, codeType: 'barcode', boxW: 240, boxH: 36 },
            imeiText: { label: 'Teks IMEI', kind: 'text', visible: false, x: 192, y: 222, fontSize: 13, bold: true, align: 'center', maxWidth: 340 },
        };

        function cloneObj(obj) {
            try {
                return JSON.parse(JSON.stringify(obj));
            } catch (e) {
                return {};
            }
        }

        function createFallbackConfig() {
            return {
                sizePreset: '50x30',
                widthMm: 50,
                heightMm: 30,
                density: 3,
                labelType: 1,
                copies: 1,
                offsetX: 0,
                offsetY: 0,
                rotate180: false,
                threshold: 170,
                showBorder: false,
                profiles: {
                    ios: Object.assign(cloneObj(FALLBACK_COMMON), {
                        pillBh: { label: 'Kapsul BH', kind: 'capsule', visible: true, x: 316, y: 78, title: 'BH', titleFontSize: 13, fontSize: 21, bold: true, boxW: 114, boxH: 38 },
                    }),
                    android: Object.assign(cloneObj(FALLBACK_COMMON), {
                        productName: Object.assign(cloneObj(FALLBACK_COMMON.productName), { fontSize: 26 }),
                        pillRamInternal: { label: 'Kapsul RAM / Internal', kind: 'capsule', visible: true, x: 316, y: 78, title: 'RAM / Internal', titleFontSize: 12, fontSize: 18, bold: true, boxW: 116, boxH: 38 },
                    }),
                },
            };
        }

        function clampNum(val, min, max, fallback) {
            const num = Number(val);
            if (!Number.isFinite(num)) return fallback;
            return Math.min(max, Math.max(min, num));
        }

        function fallbackPixelSize(cfg) {
            const wMm = clampNum(cfg && cfg.widthMm, 20, 50, 50);
            const hMm = clampNum(cfg && cfg.heightMm, 15, 100, 30);
            const rawW = Math.round(wMm * 8);
            return {
                widthPx: Math.min(384, Math.max(160, Math.floor(rawW / 8) * 8)),
                heightPx: Math.min(800, Math.max(120, Math.round(hMm * 8))),
            };
        }

        window.createNiimbotPricingUI = function (wire) {
            const initialMgr = window.NiimbotLabelPrinter || null;
            const initialCfg = initialMgr ? initialMgr.getConfig() : createFallbackConfig();

            return {
                wire: wire,
                status: initialMgr
                    ? initialMgr.getStatus()
                    : {
                          connected: false,
                          connecting: false,
                          printing: false,
                          transport: null,
                          deviceName: '',
                          printerModel: '',
                          batteryPercent: null,
                          rfidLabelSize: '',
                          paperInserted: null,
                          lidClosed: null,
                          lastError: '',
                      },
                capabilities: initialMgr
                    ? initialMgr.getCapabilities()
                    : {
                          supportsBluetooth: typeof navigator !== 'undefined' && typeof navigator.bluetooth !== 'undefined',
                          supportsSerial: typeof navigator !== 'undefined' && typeof navigator.serial !== 'undefined',
                          isIos: typeof navigator !== 'undefined' && /iPad|iPhone|iPod/i.test(navigator.userAgent || ''),
                          isSecureContext: Boolean(window.isSecureContext),
                          supportsFileShare: typeof navigator !== 'undefined' && typeof navigator.share === 'function',
                      },
                presets: window.NiimbotPresets || FALLBACK_PRESETS,
                labelTypes: window.NiimbotLabelTypes || FALLBACK_LABEL_TYPES,

                showSettingsModal: false,
                showPrintModal: false,
                activeTab: 'layout',
                editingProfile: 'ios',

                config: initialCfg,
                draftConfig: cloneObj(initialCfg),
                selectedElementKey: 'price',
                printCopies: initialCfg.copies || 1,

                activeUnit: null,
                editLabel: {
                    device_profile: 'ios',
                    product_name: '',
                    garansi: '',
                    kondisi_fisik: '',
                    bh: '',
                    ram_internal: '',
                    warranty_until: '',
                    corner_tag: '',
                },

                pixelInfo: initialMgr ? initialMgr.getPixelSize(initialCfg) : fallbackPixelSize(initialCfg),
                settingsPixelInfo: initialMgr ? initialMgr.getPixelSize(initialCfg) : fallbackPixelSize(initialCfg),
                editorBoxes: {},

                draggingKey: null,
                dragOffsetX: 0,
                dragOffsetY: 0,

                feedbackMsg: '',
                feedbackType: 'info',
                actionBusy: false,
                exportedPngPendingMark: false,
                _statusHandler: null,
                _readyHandler: null,
                _previewTimer: null,
                _printPreviewTimer: null,

                getManager() {
                    return window.NiimbotLabelPrinter || null;
                },

                syncFromManager() {
                    const mgr = this.getManager();
                    if (!mgr) return false;
                    this.presets = window.NiimbotPresets || FALLBACK_PRESETS;
                    this.labelTypes = window.NiimbotLabelTypes || FALLBACK_LABEL_TYPES;
                    this.status = mgr.getStatus();
                    this.capabilities = mgr.getCapabilities();
                    this.config = mgr.getConfig();
                    this.draftConfig = mgr.getConfig();
                    this.printCopies = this.config.copies || 1;
                    this.updatePixelInfo();
                    this.ensureValidSelectedElement();
                    if (this.feedbackMsg === MODULE_MISSING_MSG) {
                        this.feedbackMsg = '';
                    }
                    return true;
                },

                init() {
                    this.syncFromManager();

                    this._statusHandler = (e) => {
                        if (e && e.detail && e.detail.status) this.status = e.detail.status;
                        if (e && e.detail && e.detail.capabilities) this.capabilities = e.detail.capabilities;
                    };
                    this._readyHandler = () => {
                        this.syncFromManager();
                        this.$nextTick(() => {
                            if (this.showSettingsModal) this.refreshSettingsPreview();
                            if (this.showPrintModal) this.refreshPrintPreview();
                        });
                    };

                    window.addEventListener('niimbot:status-changed', this._statusHandler);
                    window.addEventListener('niimbot:ready', this._readyHandler);
                },

                destroy() {
                    if (this._statusHandler) {
                        window.removeEventListener('niimbot:status-changed', this._statusHandler);
                        this._statusHandler = null;
                    }
                    if (this._readyHandler) {
                        window.removeEventListener('niimbot:ready', this._readyHandler);
                        this._readyHandler = null;
                    }
                    if (this._previewTimer) clearTimeout(this._previewTimer);
                    if (this._printPreviewTimer) clearTimeout(this._printPreviewTimer);
                },

                get activeElementOrder() {
                    const map = window.NiimbotElementOrderByProfile || FALLBACK_ORDER;
                    return map[this.editingProfile] || FALLBACK_ORDER.ios;
                },

                get activeDraftElements() {
                    return (this.draftConfig && this.draftConfig.profiles && this.draftConfig.profiles[this.editingProfile]) || {};
                },

                get selectedEl() {
                    return this.activeDraftElements[this.selectedElementKey] || null;
                },

                setFeedback(msg, type) {
                    this.feedbackMsg = msg;
                    this.feedbackType = type || 'info';
                },

                updatePixelInfo() {
                    const mgr = this.getManager();
                    if (mgr) {
                        this.pixelInfo = mgr.getPixelSize(this.config);
                        this.settingsPixelInfo = mgr.getPixelSize(this.draftConfig);
                    } else {
                        this.pixelInfo = fallbackPixelSize(this.config);
                        this.settingsPixelInfo = fallbackPixelSize(this.draftConfig);
                    }
                },

                getMergedActiveUnit() {
                    const samples = window.NiimbotSampleUnits || {};
                    if (!this.activeUnit) return samples[this.editingProfile] || samples.ios || {};
                    return Object.assign({}, this.activeUnit, {
                        device_profile: this.editLabel.device_profile === 'android' ? 'android' : 'ios',
                        product_name: this.editLabel.product_name,
                        garansi: this.editLabel.garansi,
                        kondisi_fisik: this.editLabel.kondisi_fisik,
                        bh: this.editLabel.bh,
                        ram_internal: this.editLabel.ram_internal,
                        warranty_until: this.editLabel.warranty_until,
                        corner_tag: this.editLabel.corner_tag,
                    });
                },

                getSettingsPreviewUnit() {
                    if (this.activeUnit && this.editLabel.device_profile === this.editingProfile) {
                        return this.getMergedActiveUnit();
                    }
                    const samples = window.NiimbotSampleUnits || {};
                    return samples[this.editingProfile] || samples.ios || {};
                },

                openSettingsModal(tab, profile) {
                    const mgr = this.getManager();
                    if (mgr) {
                        this.config = mgr.getConfig();
                        this.draftConfig = mgr.getConfig();
                        this.feedbackMsg = '';
                    } else {
                        this.setFeedback(MODULE_MISSING_MSG, 'error');
                    }
                    if (profile === 'ios' || profile === 'android') {
                        this.editingProfile = profile;
                    }
                    this.ensureValidSelectedElement();
                    this.activeTab = tab || 'layout';
                    this.updatePixelInfo();
                    this.showSettingsModal = true;
                    this.$nextTick(() => this.refreshSettingsPreview());
                },

                closeSettingsModal() {
                    this.showSettingsModal = false;
                    this.draggingKey = null;
                    this.feedbackMsg = '';
                },

                ensureValidSelectedElement() {
                    if (this.selectedElementKey === 'pillBh' && this.editingProfile === 'android') {
                        this.selectedElementKey = 'pillRamInternal';
                    } else if (this.selectedElementKey === 'pillRamInternal' && this.editingProfile === 'ios') {
                        this.selectedElementKey = 'pillBh';
                    } else if (!this.activeDraftElements[this.selectedElementKey]) {
                        this.selectedElementKey = 'price';
                    }
                },

                switchEditingProfile(profile) {
                    const next = profile === 'android' ? 'android' : 'ios';
                    if (this.editingProfile === next) return;
                    this.editingProfile = next;
                    this.ensureValidSelectedElement();
                    this.refreshSettingsPreview();
                },

                switchUnitProfile(profile) {
                    this.editLabel.device_profile = profile === 'android' ? 'android' : 'ios';
                    this.refreshPrintPreview();
                },

                selectElement(key) {
                    if (!this.activeDraftElements[key]) return;
                    this.selectedElementKey = key;
                    this.refreshSettingsPreview();
                },

                centerSelectedHorizontally() {
                    const el = this.selectedEl;
                    if (!el) return;
                    el.x = Math.round(this.settingsPixelInfo.widthPx / 2);
                    if (el.kind === 'text' || el.kind === 'price' || el.kind === 'warranty') {
                        el.align = 'center';
                    }
                    this.refreshSettingsPreview();
                },

                selectSizePreset(presetKey) {
                    const p = this.presets[presetKey];
                    if (!p) return;
                    this.draftConfig.sizePreset = presetKey;
                    if (presetKey !== 'custom') {
                        this.draftConfig.widthMm = p.widthMm;
                        this.draftConfig.heightMm = p.heightMm;
                    }
                    this.scheduleSettingsPreview();
                },

                onCustomSizeInput() {
                    this.draftConfig.sizePreset = 'custom';
                    this.scheduleSettingsPreview();
                },

                scheduleSettingsPreview() {
                    this.updatePixelInfo();
                    if (this._previewTimer) clearTimeout(this._previewTimer);
                    this._previewTimer = setTimeout(() => this.refreshSettingsPreview(), 25);
                },

                schedulePrintPreview() {
                    if (this._printPreviewTimer) clearTimeout(this._printPreviewTimer);
                    this._printPreviewTimer = setTimeout(() => this.refreshPrintPreview(), 25);
                },

                async refreshSettingsPreview() {
                    if (!this.showSettingsModal) return;
                    const mgr = this.getManager();
                    if (!mgr) {
                        this.setFeedback(MODULE_MISSING_MSG, 'error');
                        return;
                    }
                    const canvas = this.$refs.settingsPreviewCanvas;
                    if (!canvas) return;
                    const info = await mgr.renderLabel(canvas, this.getSettingsPreviewUnit(), this.draftConfig, {
                        binarize: true,
                        editorMode: true,
                        selectedKey: this.selectedElementKey,
                        profile: this.editingProfile,
                    });
                    if (info) {
                        this.settingsPixelInfo = { widthPx: info.widthPx, heightPx: info.heightPx };
                        this.editorBoxes = info.boxes || {};
                    }
                },

                async refreshPrintPreview() {
                    if (!this.showPrintModal || !this.activeUnit) return;
                    const mgr = this.getManager();
                    if (!mgr) {
                        this.setFeedback(MODULE_MISSING_MSG, 'error');
                        return;
                    }
                    const canvas = this.$refs.unitPreviewCanvas;
                    if (!canvas) return;
                    const info = await mgr.renderLabel(canvas, this.getMergedActiveUnit(), this.config, {
                        binarize: true,
                        editorMode: false,
                        selectedKey: null,
                        profile: this.editLabel.device_profile,
                    });
                    if (info) {
                        this.pixelInfo = { widthPx: info.widthPx, heightPx: info.heightPx };
                    }
                },

                getCanvasCoords(e) {
                    const canvas = this.$refs.settingsPreviewCanvas;
                    if (!canvas) return { x: 0, y: 0 };
                    const rect = canvas.getBoundingClientRect();
                    const scaleX = rect.width > 0 ? canvas.width / rect.width : 1;
                    const scaleY = rect.height > 0 ? canvas.height / rect.height : 1;
                    return {
                        x: (e.clientX - rect.left) * scaleX,
                        y: (e.clientY - rect.top) * scaleY,
                    };
                },

                onEditorPointerDown(e) {
                    const pt = this.getCanvasCoords(e);
                    const order = this.activeElementOrder;
                    const els = this.activeDraftElements;
                    let hitKey = null;
                    for (let i = order.length - 1; i >= 0; i--) {
                        const key = order[i];
                        const b = this.editorBoxes[key];
                        if (!b || !els[key] || !els[key].visible) continue;
                        if (pt.x >= b.x - 4 && pt.x <= b.x + b.w + 4 && pt.y >= b.y - 4 && pt.y <= b.y + b.h + 4) {
                            hitKey = key;
                            break;
                        }
                    }
                    if (!hitKey) return;

                    this.selectedElementKey = hitKey;
                    this.draggingKey = hitKey;
                    const el = els[hitKey];
                    this.dragOffsetX = el.x - pt.x;
                    this.dragOffsetY = el.y - pt.y;
                    try {
                        if (e.currentTarget && e.currentTarget.setPointerCapture) {
                            e.currentTarget.setPointerCapture(e.pointerId);
                        }
                    } catch (err) {}
                    this.refreshSettingsPreview();
                },

                onEditorPointerMove(e) {
                    if (!this.draggingKey) return;
                    const pt = this.getCanvasCoords(e);
                    const el = this.activeDraftElements[this.draggingKey];
                    if (!el) return;
                    el.x = Math.round(clampNum(pt.x + this.dragOffsetX, 0, this.settingsPixelInfo.widthPx, el.x));
                    el.y = Math.round(clampNum(pt.y + this.dragOffsetY, 0, this.settingsPixelInfo.heightPx, el.y));
                    this.refreshSettingsPreview();
                },

                onEditorPointerUp(e) {
                    if (!this.draggingKey) return;
                    try {
                        if (e && e.currentTarget && e.currentTarget.releasePointerCapture) {
                            e.currentTarget.releasePointerCapture(e.pointerId);
                        }
                    } catch (err) {}
                    this.draggingKey = null;
                },

                saveSettings() {
                    const mgr = this.getManager();
                    if (!mgr) {
                        this.setFeedback(MODULE_MISSING_MSG, 'error');
                        return;
                    }
                    this.config = mgr.saveConfig(this.draftConfig);
                    this.printCopies = this.config.copies || 1;
                    this.updatePixelInfo();
                    this.setFeedback('Desain iOS & Android serta pengaturan label disimpan di browser ini.', 'success');
                    if (this.showPrintModal) {
                        this.$nextTick(() => this.refreshPrintPreview());
                    }
                },

                resetActiveProfile() {
                    const mgr = this.getManager();
                    if (!mgr) {
                        this.setFeedback(MODULE_MISSING_MSG, 'error');
                        return;
                    }
                    const p = this.editingProfile;
                    this.config = mgr.resetProfileConfig(p);
                    this.draftConfig = mgr.getConfig();
                    this.ensureValidSelectedElement();
                    this.setFeedback(
                        'Profil ' + (p === 'android' ? 'Android (RAM/Internal)' : 'iOS / Apple (BH)') + ' dikembalikan ke default GSK 50×30 mm.',
                        'info'
                    );
                    this.$nextTick(() => this.refreshSettingsPreview());
                },

                async connectBt() {
                    const mgr = this.getManager();
                    if (!mgr) {
                        this.setFeedback(MODULE_MISSING_MSG, 'error');
                        return;
                    }
                    this.actionBusy = true;
                    this.feedbackMsg = '';
                    try {
                        await mgr.connectBluetooth();
                        this.setFeedback('Terhubung via Bluetooth ke ' + (this.status.deviceName || 'Niimbot B1') + '.', 'success');
                    } catch (err) {
                        this.setFeedback((err && err.message) || 'Gagal menghubungkan Bluetooth.', 'error');
                    } finally {
                        this.actionBusy = false;
                    }
                },

                async connectUsb() {
                    const mgr = this.getManager();
                    if (!mgr) {
                        this.setFeedback(MODULE_MISSING_MSG, 'error');
                        return;
                    }
                    this.actionBusy = true;
                    this.feedbackMsg = '';
                    try {
                        await mgr.connectSerial();
                        this.setFeedback('Terhubung via kabel USB ke ' + (this.status.deviceName || 'Niimbot B1') + '.', 'success');
                    } catch (err) {
                        this.setFeedback((err && err.message) || 'Gagal menghubungkan USB.', 'error');
                    } finally {
                        this.actionBusy = false;
                    }
                },

                async disconnectPrinter() {
                    const mgr = this.getManager();
                    if (!mgr) return;
                    this.actionBusy = true;
                    try {
                        await mgr.disconnect();
                        this.setFeedback('Koneksi printer diputuskan.', 'info');
                    } finally {
                        this.actionBusy = false;
                    }
                },

                openUnitPrintFromButton(el) {
                    let payload = null;
                    try {
                        payload = JSON.parse((el && el.dataset && el.dataset.unit) || 'null');
                    } catch (err) {
                        payload = null;
                    }
                    if (!payload) return;

                    const mgr = this.getManager();
                    if (mgr) {
                        this.config = mgr.getConfig();
                        this.feedbackMsg = '';
                    } else {
                        this.setFeedback(MODULE_MISSING_MSG, 'error');
                    }

                    this.activeUnit = payload;
                    this.editLabel = {
                        device_profile: payload.device_profile === 'android' ? 'android' : 'ios',
                        product_name: payload.product_name || '',
                        garansi: payload.garansi || '',
                        kondisi_fisik: payload.kondisi_fisik || '',
                        bh: payload.bh || '',
                        ram_internal: payload.ram_internal || '',
                        warranty_until: payload.warranty_until || '',
                        corner_tag: payload.corner_tag || '',
                    };
                    this.printCopies = this.config.copies || 1;
                    this.exportedPngPendingMark = false;
                    this.updatePixelInfo();

                    this.showPrintModal = true;
                    this.$nextTick(() => this.refreshPrintPreview());
                },

                closePrintModal() {
                    this.showPrintModal = false;
                    this.feedbackMsg = '';
                    this.exportedPngPendingMark = false;
                },

                openSettingsFromPrintModal() {
                    const targetProfile = this.editLabel.device_profile === 'android' ? 'android' : 'ios';
                    this.showPrintModal = false;
                    this.openSettingsModal('layout', targetProfile);
                },

                async saveActiveUnitMeta() {
                    if (!this.activeUnit || !this.activeUnit.sn_id || !this.wire || !this.wire.saveLabelMeta) return;
                    this.actionBusy = true;
                    try {
                        await this.wire.saveLabelMeta(this.activeUnit.sn_id, Object.assign({}, this.editLabel));
                        this.activeUnit = this.getMergedActiveUnit();
                        this.setFeedback('Info label unit disimpan ke database.', 'success');
                    } finally {
                        this.actionBusy = false;
                    }
                },

                async printActiveUnit() {
                    if (!this.activeUnit) return;
                    const mgr = this.getManager();
                    if (!mgr) {
                        this.setFeedback(MODULE_MISSING_MSG, 'error');
                        return;
                    }
                    this.actionBusy = true;
                    this.feedbackMsg = '';
                    try {
                        const unitData = this.getMergedActiveUnit();
                        const printCfg = Object.assign({}, this.config, { copies: this.printCopies });
                        await mgr.printUnit(unitData, printCfg, { profile: unitData.device_profile });
                        if (unitData.sn_id && this.wire && typeof this.wire.markLabelPrinted === 'function') {
                            await this.wire.markLabelPrinted(unitData.sn_id, Object.assign({}, this.editLabel));
                        }
                        this.activeUnit = unitData;
                        this.setFeedback('Label berhasil dicetak ke Niimbot B1!', 'success');
                        this.exportedPngPendingMark = false;
                    } catch (err) {
                        this.setFeedback((err && err.message) || 'Gagal mencetak label.', 'error');
                    } finally {
                        this.actionBusy = false;
                    }
                },

                async testPrintFromSettings() {
                    const mgr = this.getManager();
                    if (!mgr) {
                        this.setFeedback(MODULE_MISSING_MSG, 'error');
                        return;
                    }
                    this.actionBusy = true;
                    this.feedbackMsg = '';
                    try {
                        const targetUnit = this.getSettingsPreviewUnit();
                        const cfgToUse = Object.assign({}, this.draftConfig, { copies: 1 });
                        await mgr.printUnit(targetUnit, cfgToUse, { profile: this.editingProfile });
                        this.setFeedback('Test print berhasil dikirim ke Niimbot B1.', 'success');
                    } catch (err) {
                        this.setFeedback((err && err.message) || 'Gagal test print.', 'error');
                    } finally {
                        this.actionBusy = false;
                    }
                },

                async exportActiveUnitPng(preferShare) {
                    if (!this.activeUnit) return;
                    const mgr = this.getManager();
                    if (!mgr) {
                        this.setFeedback(MODULE_MISSING_MSG, 'error');
                        return;
                    }
                    this.actionBusy = true;
                    this.feedbackMsg = '';
                    try {
                        const unitData = this.getMergedActiveUnit();
                        const res = await mgr.exportPng(unitData, this.config, preferShare !== false, {
                            profile: unitData.device_profile,
                        });
                        if (res && res.cancelled) {
                            this.setFeedback('Share gambar dibatalkan.', 'info');
                        } else if (res && res.method === 'share') {
                            this.setFeedback('Gambar siap dibagikan ke aplikasi Niimbot / Foto.', 'success');
                            this.exportedPngPendingMark = true;
                        } else {
                            this.setFeedback('File PNG label diunduh. Buka di aplikasi Niimbot untuk cetak.', 'success');
                            this.exportedPngPendingMark = true;
                        }
                    } catch (err) {
                        this.setFeedback((err && err.message) || 'Gagal membuat gambar PNG.', 'error');
                    } finally {
                        this.actionBusy = false;
                    }
                },

                async exportSettingsPng() {
                    const mgr = this.getManager();
                    if (!mgr) {
                        this.setFeedback(MODULE_MISSING_MSG, 'error');
                        return;
                    }
                    this.actionBusy = true;
                    this.feedbackMsg = '';
                    try {
                        const targetUnit = this.getSettingsPreviewUnit();
                        await mgr.exportPng(targetUnit, this.draftConfig, false, {
                            profile: this.editingProfile,
                        });
                        this.setFeedback('File PNG preview diunduh.', 'success');
                    } catch (err) {
                        this.setFeedback((err && err.message) || 'Gagal mengunduh PNG.', 'error');
                    } finally {
                        this.actionBusy = false;
                    }
                },

                async markExportedAsPrinted() {
                    if (!this.activeUnit || !this.activeUnit.sn_id || !this.wire) return;
                    this.actionBusy = true;
                    try {
                        const ok = await this.wire.markLabelPrinted(this.activeUnit.sn_id, Object.assign({}, this.editLabel));
                        if (ok) {
                            this.exportedPngPendingMark = false;
                            this.setFeedback('Status unit ditandai Sudah Print & info label tersimpan.', 'success');
                        }
                    } finally {
                        this.actionBusy = false;
                    }
                },
            };
        };
    })();
</script>
