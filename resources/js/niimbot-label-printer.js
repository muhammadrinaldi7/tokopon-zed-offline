import {
    NiimbotBluetoothClient,
    NiimbotSerialClient,
    ImageEncoder,
    PageColorType,
    LabelType,
} from '@mmote/niimbluelib';
import JsBarcode from 'jsbarcode';
import QRCode from 'qrcode';

const STORAGE_KEY = 'zoffline_niimbot_b1_config_v3';
const LEGACY_V2_KEY = 'zoffline_niimbot_b1_config_v2';
const B1_MAX_HEAD_WIDTH_PX = 384; // 48mm @ 203 DPI (50mm roll max printable width)

export const LABEL_SIZE_PRESETS = {
    '50x30': { label: '50×30 mm', widthMm: 50, heightMm: 30 },
    '40x30': { label: '40×30 mm', widthMm: 40, heightMm: 30 },
    '50x20': { label: '50×20 mm', widthMm: 50, heightMm: 20 },
    '40x20': { label: '40×20 mm', widthMm: 40, heightMm: 20 },
    '50x50': { label: '50×50 mm', widthMm: 50, heightMm: 50 },
    custom: { label: 'Custom', widthMm: 50, heightMm: 30 },
};

export const LABEL_TYPE_OPTIONS = [
    { value: LabelType.WithGaps, label: 'Gap / Celah (Standar)' },
    { value: LabelType.Black, label: 'Black Mark (Garis Hitam)' },
    { value: LabelType.Continuous, label: 'Continuous (Tanpa Celah)' },
    { value: LabelType.Transparent, label: 'Transparan' },
];

const COMMON_BASE_ELEMENTS = {
    headerLeft: {
        label: 'Header Kiri',
        kind: 'text',
        visible: true,
        x: 12,
        y: 8,
        fontSize: 18,
        bold: true,
        align: 'left',
        maxWidth: 190,
        text: 'GSK STORE',
    },
    headerRight: {
        label: 'Header Kanan',
        kind: 'text',
        visible: true,
        x: 372,
        y: 8,
        fontSize: 16,
        bold: false,
        align: 'right',
        maxWidth: 190,
        text: '#BISADIPERCAYA',
    },
    productName: {
        label: 'Nama Produk',
        kind: 'text',
        visible: true,
        x: 192,
        y: 34,
        fontSize: 30,
        bold: true,
        align: 'center',
        maxWidth: 364,
    },
    pillGaransi: {
        label: 'Kapsul Garansi',
        kind: 'capsule',
        visible: true,
        x: 68,
        y: 78,
        title: 'Garansi',
        titleFontSize: 13,
        fontSize: 21,
        bold: true,
        boxW: 114,
        boxH: 38,
    },
    pillFisik: {
        label: 'Kapsul Fisik',
        kind: 'capsule',
        visible: true,
        x: 192,
        y: 78,
        title: 'Kondisi Fisik',
        titleFontSize: 13,
        fontSize: 19,
        bold: true,
        boxW: 118,
        boxH: 38,
    },
    price: {
        label: 'Harga Jual',
        kind: 'price',
        visible: true,
        x: 184,
        y: 156,
        fontSize: 38,
        bold: true,
        align: 'center',
        maxWidth: 340,
        prefix: 'Rp. ',
        priceFormat: 'full',
    },
    cornerTag: {
        label: 'Tag Kanan Bawah',
        kind: 'text',
        visible: true,
        x: 372,
        y: 200,
        fontSize: 22,
        bold: true,
        align: 'right',
        maxWidth: 140,
        text: '',
    },
    barcode: {
        label: 'Barcode / QR',
        kind: 'code',
        visible: false,
        x: 192,
        y: 192,
        codeType: 'barcode',
        boxW: 240,
        boxH: 36,
    },
    imeiText: {
        label: 'Teks IMEI',
        kind: 'text',
        visible: false,
        x: 192,
        y: 222,
        fontSize: 13,
        bold: true,
        align: 'center',
        maxWidth: 340,
    },
};

export const DEFAULT_IOS_ELEMENTS = {
    ...COMMON_BASE_ELEMENTS,
    pillBh: {
        label: 'Kapsul BH',
        kind: 'capsule',
        visible: true,
        x: 316,
        y: 78,
        title: 'BH',
        titleFontSize: 13,
        fontSize: 21,
        bold: true,
        boxW: 114,
        boxH: 38,
    },
};

export const DEFAULT_ANDROID_ELEMENTS = {
    ...COMMON_BASE_ELEMENTS,
    productName: {
        ...COMMON_BASE_ELEMENTS.productName,
        fontSize: 26,
    },
    pillRamInternal: {
        label: 'Kapsul RAM / Internal',
        kind: 'capsule',
        visible: true,
        x: 316,
        y: 78,
        title: 'RAM / Internal',
        titleFontSize: 12,
        fontSize: 18,
        bold: true,
        boxW: 116,
        boxH: 38,
    },
};

export const DEFAULT_ELEMENTS_BY_PROFILE = {
    ios: DEFAULT_IOS_ELEMENTS,
    android: DEFAULT_ANDROID_ELEMENTS,
};

export const ELEMENT_ORDER_BY_PROFILE = {
    ios: [
        'headerLeft',
        'headerRight',
        'productName',
        'pillGaransi',
        'pillFisik',
        'pillBh',
        'price',
        'cornerTag',
        'barcode',
        'imeiText',
    ],
    android: [
        'headerLeft',
        'headerRight',
        'productName',
        'pillGaransi',
        'pillFisik',
        'pillRamInternal',
        'price',
        'cornerTag',
        'barcode',
        'imeiText',
    ],
};

function cloneProfileElements(profile, src) {
    const p = profile === 'android' ? 'android' : 'ios';
    const defs = DEFAULT_ELEMENTS_BY_PROFILE[p];
    const order = ELEMENT_ORDER_BY_PROFILE[p];
    const out = {};
    for (const key of order) {
        out[key] = { ...defs[key], ...(src?.[key] || {}) };
    }
    return out;
}

export const DEFAULT_CONFIG = {
    sizePreset: '50x30',
    widthMm: 50,
    heightMm: 30,
    density: 3,
    labelType: LabelType.WithGaps,
    copies: 1,
    offsetX: 0,
    offsetY: 0,
    rotate180: false,
    threshold: 170,
    showBorder: false,
    profiles: {
        ios: cloneProfileElements('ios'),
        android: cloneProfileElements('android'),
    },
};

export const SAMPLE_UNIT_IOS = {
    sn_id: 0,
    device_profile: 'ios',
    product_name: 'iPhone 13 128',
    raw_product_name: 'HP 2ND IPHONE 13 - 128GB - BLACK - RESMI',
    sell_price: 8199000,
    imei: '356789012345678',
    sku: 'IP13-128-BLK',
    proyek: 'RESMI',
    warehouse_name: 'GSK STORE',
    garansi: 'RESMI',
    kondisi_fisik: '87-90',
    bh: '83%',
    ram_internal: '',
    corner_tag: 'TAM',
};

export const SAMPLE_UNIT_ANDROID = {
    sn_id: 0,
    device_profile: 'android',
    product_name: 'SAMSUNG GALAXY A57 5G',
    raw_product_name: 'HP 2ND SAMSUNG GALAXY A57 5G - 8/256GB - AWESOME LILAC',
    sell_price: 5499000,
    imei: '359012345678901',
    sku: 'SM-A576-256',
    proyek: 'RESMI',
    warehouse_name: 'GSK STORE',
    garansi: 'RESMI',
    kondisi_fisik: 'Normal',
    bh: '',
    ram_internal: '8/256GB',
    corner_tag: 'TAM',
};

export const SAMPLE_UNITS = {
    ios: SAMPLE_UNIT_IOS,
    android: SAMPLE_UNIT_ANDROID,
};

function deepCloneConfig(cfg) {
    return {
        ...cfg,
        profiles: {
            ios: cloneProfileElements('ios', cfg?.profiles?.ios),
            android: cloneProfileElements('android', cfg?.profiles?.android),
        },
    };
}

function detectCapabilities() {
    const hasNav = typeof navigator !== 'undefined';
    const ua = hasNav ? navigator.userAgent || '' : '';
    const isIos =
        /iPad|iPhone|iPod/i.test(ua) ||
        (hasNav && navigator.platform === 'MacIntel' && (navigator.maxTouchPoints || 0) > 1);

    let supportsFileShare = false;
    try {
        supportsFileShare =
            hasNav && typeof navigator.share === 'function' && typeof navigator.canShare === 'function';
    } catch {
        supportsFileShare = false;
    }

    return {
        supportsBluetooth: hasNav && typeof navigator.bluetooth !== 'undefined',
        supportsSerial: hasNav && typeof navigator.serial !== 'undefined',
        isIos,
        isSecureContext: typeof window !== 'undefined' ? Boolean(window.isSecureContext) : false,
        supportsFileShare,
    };
}

function clamp(val, min, max, fallback) {
    const num = Number(val);
    if (!Number.isFinite(num)) return fallback;
    return Math.min(max, Math.max(min, num));
}

function sanitizeElements(rawElements, profile) {
    const p = profile === 'android' ? 'android' : 'ios';
    const defs = DEFAULT_ELEMENTS_BY_PROFILE[p];
    const order = ELEMENT_ORDER_BY_PROFILE[p];
    const out = {};

    for (const key of order) {
        const def = defs[key];
        const inc = rawElements && typeof rawElements[key] === 'object' ? rawElements[key] : {};
        const el = {
            ...def,
            visible: inc.visible !== undefined ? Boolean(inc.visible) : def.visible,
            x: Math.round(clamp(inc.x, 0, 384, def.x)),
            y: Math.round(clamp(inc.y, 0, 800, def.y)),
        };

        if (def.fontSize !== undefined) {
            el.fontSize = Math.round(clamp(inc.fontSize, 10, 64, def.fontSize));
        }
        if (def.bold !== undefined) {
            el.bold = inc.bold !== undefined ? Boolean(inc.bold) : def.bold;
        }
        if (def.align !== undefined) {
            el.align = ['left', 'center', 'right'].includes(inc.align) ? inc.align : def.align;
        }
        if (def.maxWidth !== undefined) {
            el.maxWidth = Math.round(clamp(inc.maxWidth, 40, 384, def.maxWidth));
        }
        if (def.text !== undefined) {
            el.text = String(inc.text ?? def.text).slice(0, 60);
        }
        if (def.title !== undefined) {
            el.title = String(inc.title ?? def.title).slice(0, 30);
            el.titleFontSize = Math.round(clamp(inc.titleFontSize, 9, 24, def.titleFontSize));
        }
        if (def.boxW !== undefined) {
            el.boxW = Math.round(clamp(inc.boxW, 40, 380, def.boxW));
        }
        if (def.boxH !== undefined) {
            el.boxH = Math.round(clamp(inc.boxH, 18, 220, def.boxH));
        }
        if (def.prefix !== undefined) {
            el.prefix = String(inc.prefix ?? def.prefix).slice(0, 12);
        }
        if (def.priceFormat !== undefined) {
            el.priceFormat = inc.priceFormat === 'short' ? 'short' : 'full';
        }
        if (def.codeType !== undefined) {
            el.codeType = inc.codeType === 'qr' ? 'qr' : 'barcode';
        }

        out[key] = el;
    }
    return out;
}

function sanitizeConfig(raw = {}) {
    const merged = { ...DEFAULT_CONFIG, ...(raw || {}) };
    merged.sizePreset = Object.prototype.hasOwnProperty.call(LABEL_SIZE_PRESETS, merged.sizePreset)
        ? merged.sizePreset
        : 'custom';
    merged.widthMm = clamp(merged.widthMm, 20, 50, DEFAULT_CONFIG.widthMm);
    merged.heightMm = clamp(merged.heightMm, 15, 100, DEFAULT_CONFIG.heightMm);
    merged.density = Math.round(clamp(merged.density, 1, 5, DEFAULT_CONFIG.density));
    merged.labelType = [
        LabelType.WithGaps,
        LabelType.Black,
        LabelType.Continuous,
        LabelType.Transparent,
    ].includes(Number(merged.labelType))
        ? Number(merged.labelType)
        : LabelType.WithGaps;
    merged.copies = Math.round(clamp(merged.copies, 1, 10, 1));
    merged.offsetX = Math.round(clamp(merged.offsetX, -40, 40, 0));
    merged.offsetY = Math.round(clamp(merged.offsetY, -40, 40, 0));
    merged.threshold = Math.round(clamp(merged.threshold, 80, 230, DEFAULT_CONFIG.threshold));
    merged.rotate180 = Boolean(merged.rotate180);
    merged.showBorder = Boolean(merged.showBorder);

    merged.profiles = {
        ios: sanitizeElements(raw?.profiles?.ios || raw?.elements, 'ios'),
        android: sanitizeElements(raw?.profiles?.android, 'android'),
    };
    delete merged.elements;
    return merged;
}

function getLabelPixelDimensions(config) {
    const c = sanitizeConfig(config);
    const rawW = Math.round(c.widthMm * 8);
    const widthPx = Math.min(B1_MAX_HEAD_WIDTH_PX, Math.max(160, Math.floor(rawW / 8) * 8));
    const heightPx = Math.min(800, Math.max(120, Math.round(c.heightMm * 8)));
    return { widthPx, heightPx };
}

function formatPriceValue(amount, prefix = 'Rp. ', format = 'full') {
    const num = Math.max(0, Number(amount) || 0);
    if (format === 'short') {
        if (num >= 1_000_000) {
            const jt = num / 1_000_000;
            const formatted = jt % 1 === 0 ? jt.toFixed(0) : jt.toFixed(2).replace(/\.?0+$/, '').replace('.', ',');
            return `${prefix}${formatted} Jt`;
        }
        if (num >= 1_000) {
            const rb = num / 1_000;
            const formatted = rb % 1 === 0 ? rb.toFixed(0) : rb.toFixed(1).replace(/\.0$/, '').replace('.', ',');
            return `${prefix}${formatted} Rb`;
        }
    }
    return prefix + Math.round(num).toLocaleString('id-ID');
}

function truncateText(ctx, text, maxWidth) {
    const clean = String(text || '').trim();
    if (!clean || !maxWidth || maxWidth <= 0) return clean;
    if (ctx.measureText(clean).width <= maxWidth) return clean;
    let out = clean;
    while (out.length > 1 && ctx.measureText(out + '…').width > maxWidth) {
        out = out.slice(0, -1);
    }
    return out.trimEnd() + '…';
}

function drawPillRect(ctx, x, y, w, h, r) {
    const radius = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + radius, y);
    ctx.lineTo(x + w - radius, y);
    ctx.arcTo(x + w, y, x + w, y + radius, radius);
    ctx.lineTo(x + w, y + h - radius);
    ctx.arcTo(x + w, y + h, x + w - radius, y + h, radius);
    ctx.lineTo(x + radius, y + h);
    ctx.arcTo(x, y + h, x, y + h - radius, radius);
    ctx.lineTo(x, y + radius);
    ctx.arcTo(x, y, x + radius, y, radius);
    ctx.closePath();
}

function binarizeCanvas(canvas, threshold = 170) {
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    if (!ctx) return;
    const imgData = ctx.getImageData(0, 0, canvas.width, canvas.height);
    const d = imgData.data;
    for (let i = 0; i < d.length; i += 4) {
        const a = d[i + 3];
        if (a < 128) {
            d[i] = 255;
            d[i + 1] = 255;
            d[i + 2] = 255;
            d[i + 3] = 255;
            continue;
        }
        const lum = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
        const v = lum < threshold ? 0 : 255;
        d[i] = v;
        d[i + 1] = v;
        d[i + 2] = v;
        d[i + 3] = 255;
    }
    ctx.putImageData(imgData, 0, 0);
}

function translatePrinterError(err) {
    const msg = String(err?.message || err || 'Terjadi kesalahan tidak diketahui.');
    const lower = msg.toLowerCase();
    if (lower.includes('user cancelled') || lower.includes('canceled')) {
        return 'Pemilihan perangkat dibatalkan.';
    }
    if (lower.includes('bluetooth adapter') || lower.includes('not available')) {
        return 'Bluetooth tidak aktif atau tidak tersedia di perangkat ini.';
    }
    if (lower.includes('lackpaper') || lower.includes('no paper') || lower.includes('out of paper')) {
        return 'Kertas label habis atau belum terpasang di printer.';
    }
    if (lower.includes('coveropen') || lower.includes('cover open')) {
        return 'Tutup printer Niimbot masih terbuka.';
    }
    if (lower.includes('lowbattery') || lower.includes('low battery')) {
        return 'Baterai printer lemah. Silakan charge terlebih dahulu.';
    }
    if (lower.includes('gatt') && lower.includes('disconnect')) {
        return 'Koneksi Bluetooth terputus. Coba hubungkan ulang ke Niimbot B1.';
    }
    if (lower.includes('printhead') || lower.includes('width')) {
        return `Ukuran lebar label melebihi batas cetak printer B1 (maks 384 px / 48-50 mm). Detail: ${msg}`;
    }
    return msg;
}

class NiimbotLabelPrinterManager {
    constructor() {
        this.client = null;
        this.transport = null;
        this.capabilities = detectCapabilities();
        this.config = this.loadConfig();
        this.status = {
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
        };
    }

    getCapabilities() {
        this.capabilities = detectCapabilities();
        return { ...this.capabilities };
    }

    getStatus() {
        return { ...this.status };
    }

    getConfig() {
        return deepCloneConfig(this.config);
    }

    loadConfig() {
        try {
            const rawV3 = window.localStorage.getItem(STORAGE_KEY);
            if (rawV3) return sanitizeConfig(JSON.parse(rawV3));

            // Migrate legacy v2 elements cleanly into profiles.ios if present
            const rawV2 = window.localStorage.getItem(LEGACY_V2_KEY);
            if (rawV2) {
                const parsedV2 = JSON.parse(rawV2);
                const migrated = sanitizeConfig({
                    ...parsedV2,
                    profiles: {
                        ios: parsedV2?.elements || DEFAULT_IOS_ELEMENTS,
                        android: DEFAULT_ANDROID_ELEMENTS,
                    },
                });
                return migrated;
            }
            return deepCloneConfig(DEFAULT_CONFIG);
        } catch {
            return deepCloneConfig(DEFAULT_CONFIG);
        }
    }

    saveConfig(nextConfig) {
        this.config = sanitizeConfig(nextConfig);
        try {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(this.config));
        } catch {
            // noop
        }
        this.emitStatus();
        return deepCloneConfig(this.config);
    }

    resetProfileConfig(profile) {
        const p = profile === 'android' ? 'android' : 'ios';
        const next = deepCloneConfig(this.config);
        next.profiles[p] = cloneProfileElements(p);
        return this.saveConfig(next);
    }

    resetConfig() {
        this.config = deepCloneConfig(DEFAULT_CONFIG);
        try {
            window.localStorage.removeItem(STORAGE_KEY);
        } catch {
            // noop
        }
        this.emitStatus();
        return deepCloneConfig(this.config);
    }

    getPixelSize(configOverride = null) {
        return getLabelPixelDimensions(configOverride || this.config);
    }

    emitStatus() {
        if (typeof window === 'undefined') return;
        window.dispatchEvent(
            new CustomEvent('niimbot:status-changed', {
                detail: {
                    status: this.getStatus(),
                    capabilities: this.getCapabilities(),
                },
            })
        );
    }

    setStatus(patch) {
        this.status = { ...this.status, ...patch };
        this.emitStatus();
    }

    bindClientEvents(client) {
        client.on('disconnect', () => {
            if (this.client !== client) return;
            this.client = null;
            this.transport = null;
            this.setStatus({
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
            });
        });

        client.on('heartbeat', (event) => {
            if (this.client !== client) return;
            const d = event?.data || {};
            const patch = {};
            if (typeof d.batteryPercents === 'number') patch.batteryPercent = d.batteryPercents;
            if (typeof d.paperInserted === 'boolean') patch.paperInserted = d.paperInserted;
            if (typeof d.lidClosed === 'boolean') patch.lidClosed = d.lidClosed;
            if (Object.keys(patch).length > 0) this.setStatus(patch);
        });
    }

    async connectClient(transport) {
        this.capabilities = detectCapabilities();
        if (transport === 'bluetooth' && !this.capabilities.supportsBluetooth) {
            const msg = this.capabilities.isIos
                ? 'Safari/Chrome di iOS tidak mendukung Web Bluetooth. Gunakan aplikasi browser Bluefy di App Store untuk print langsung via Bluetooth, atau gunakan tombol Share/Simpan PNG ke aplikasi Niimbot.'
                : 'Browser ini tidak mendukung Web Bluetooth. Gunakan Google Chrome atau Microsoft Edge.';
            this.setStatus({ lastError: msg });
            throw new Error(msg);
        }

        if (transport === 'serial' && !this.capabilities.supportsSerial) {
            const msg = 'Browser ini tidak mendukung Web Serial (kabel USB). Gunakan Chrome/Edge di PC Windows/Mac.';
            this.setStatus({ lastError: msg });
            throw new Error(msg);
        }

        if (this.client) {
            await this.disconnect();
        }

        this.setStatus({ connecting: true, lastError: '' });

        const client = transport === 'serial' ? new NiimbotSerialClient() : new NiimbotBluetoothClient();
        this.bindClientEvents(client);

        try {
            const info = await client.connect();
            this.client = client;
            this.transport = transport;

            const printerInfo = client.getPrinterInfo?.() || {};
            const modelMeta = client.getModelMetadata?.();
            const rfid = client.getRfidInfo?.() || {};
            let rfidLabelSize = '';
            if (rfid.paperInfo?.paperWidth && rfid.paperInfo?.paperHeight) {
                rfidLabelSize = `${rfid.paperInfo.paperWidth}×${rfid.paperInfo.paperHeight} mm`;
            }

            this.setStatus({
                connected: true,
                connecting: false,
                transport,
                deviceName: info?.deviceName || (transport === 'serial' ? 'USB Niimbot' : 'Niimbot B1'),
                printerModel: modelMeta?.model || 'B1',
                batteryPercent:
                    typeof printerInfo.batteryPercents === 'number' ? printerInfo.batteryPercents : null,
                rfidLabelSize,
                lastError: '',
            });

            return this.getStatus();
        } catch (err) {
            const message = translatePrinterError(err);
            try {
                if (client.isConnected?.()) await client.disconnect();
            } catch {
                // noop
            }
            this.client = null;
            this.transport = null;
            this.setStatus({
                connected: false,
                connecting: false,
                transport: null,
                lastError: message,
            });
            throw new Error(message);
        }
    }

    connectBluetooth() {
        return this.connectClient('bluetooth');
    }

    connectSerial() {
        return this.connectClient('serial');
    }

    async disconnect() {
        const old = this.client;
        this.client = null;
        this.transport = null;
        if (old) {
            try {
                old.stopHeartbeat?.();
                await old.disconnect();
            } catch {
                // noop
            }
        }
        this.setStatus({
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
        });
    }

    getElementDisplayValue(key, el, unitData) {
        switch (key) {
            case 'headerLeft':
            case 'headerRight':
                return String(el.text || '').trim();
            case 'productName':
                return String(unitData?.product_name || 'Unit Second').trim();
            case 'pillGaransi':
                return String(unitData?.garansi || '').trim();
            case 'pillFisik':
                return String(unitData?.kondisi_fisik || '').trim();
            case 'pillBh':
                return String(unitData?.bh || '').trim();
            case 'pillRamInternal':
                return String(unitData?.ram_internal || '').trim();
            case 'price':
                return formatPriceValue(unitData?.sell_price || 0, el.prefix ?? 'Rp. ', el.priceFormat || 'full');
            case 'cornerTag': {
                const u = String(unitData?.corner_tag || '').trim();
                return u !== '' ? u : String(el.text || '').trim();
            }
            case 'imeiText':
                return String(unitData?.imei || '').trim();
            default:
                return '';
        }
    }

    async renderLabel(canvas, unitData = SAMPLE_UNIT_IOS, configOverride = null, options = {}) {
        if (!canvas) return null;
        const cfg = sanitizeConfig(configOverride || this.config);
        const profile = options.profile === 'android' || (!options.profile && unitData?.device_profile === 'android')
            ? 'android'
            : 'ios';
        const elements = cfg.profiles[profile];
        const order = ELEMENT_ORDER_BY_PROFILE[profile];
        const { widthPx, heightPx } = getLabelPixelDimensions(cfg);
        const editorMode = Boolean(options.editorMode);
        const selectedKey = editorMode ? (options.selectedKey || null) : null;

        canvas.width = widthPx;
        canvas.height = heightPx;
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        if (!ctx) return null;

        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, widthPx, heightPx);

        const fontFamily = 'Inter, Arial, Helvetica, sans-serif';
        const monoFamily = 'Consolas, "Courier New", monospace';
        const boxes = {};

        ctx.save();
        if (cfg.rotate180 && !editorMode) {
            ctx.translate(widthPx, heightPx);
            ctx.rotate(Math.PI);
        }
        if (!editorMode) {
            ctx.translate(cfg.offsetX, cfg.offsetY);
        }

        if (cfg.showBorder) {
            ctx.strokeStyle = '#000000';
            ctx.lineWidth = 2;
            ctx.strokeRect(2, 2, widthPx - 4, heightPx - 4);
        }

        for (const key of order) {
            const el = elements[key];
            if (!el || !el.visible) continue;

            if (el.kind === 'capsule') {
                const title = String(el.title || '').trim();
                const value = this.getElementDisplayValue(key, el, unitData) || '-';
                const tSize = el.titleFontSize || 13;
                const pillY = el.y + (title ? tSize + 4 : 0);
                const pillX = el.x - el.boxW / 2;

                if (title) {
                    ctx.font = `600 ${tSize}px ${fontFamily}`;
                    ctx.fillStyle = '#000000';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'top';
                    const clippedTitle = truncateText(ctx, title, el.boxW + 10);
                    ctx.fillText(clippedTitle, el.x, el.y);
                }

                ctx.strokeStyle = '#000000';
                ctx.lineWidth = 2;
                drawPillRect(ctx, pillX, pillY, el.boxW, el.boxH, el.boxH / 2);
                ctx.stroke();

                let vSize = el.fontSize || 20;
                const weight = el.bold ? '700' : '500';
                const maxTextW = Math.max(20, el.boxW - 14);
                ctx.font = `${weight} ${vSize}px ${fontFamily}`;
                while (vSize > 11 && ctx.measureText(value).width > maxTextW) {
                    vSize -= 1;
                    ctx.font = `${weight} ${vSize}px ${fontFamily}`;
                }
                ctx.fillStyle = '#000000';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText(truncateText(ctx, value, maxTextW), el.x, pillY + el.boxH / 2 + 0.5);

                boxes[key] = {
                    x: pillX,
                    y: el.y,
                    w: el.boxW,
                    h: (pillY - el.y) + el.boxH,
                };
                continue;
            }

            if (el.kind === 'code') {
                const imei = String(unitData?.imei || '').trim();
                if (!imei) {
                    if (editorMode) {
                        boxes[key] = { x: el.x - el.boxW / 2, y: el.y - el.boxH / 2, w: el.boxW, h: el.boxH };
                    }
                    continue;
                }

                if (el.codeType === 'qr') {
                    const size = Math.min(el.boxW, el.boxH, 160);
                    const qrCanvas = document.createElement('canvas');
                    await QRCode.toCanvas(qrCanvas, imei, {
                        width: size,
                        margin: 1,
                        errorCorrectionLevel: 'M',
                        color: { dark: '#000000', light: '#ffffff' },
                    });
                    const dx = Math.round(el.x - size / 2);
                    const dy = Math.round(el.y - size / 2);
                    ctx.drawImage(qrCanvas, dx, dy, size, size);
                    boxes[key] = { x: dx, y: dy, w: size, h: size };
                } else {
                    const bcCanvas = document.createElement('canvas');
                    const barWidth = el.boxW >= 220 ? 2 : 1;
                    try {
                        JsBarcode(bcCanvas, imei, {
                            format: 'CODE128',
                            width: barWidth,
                            height: Math.max(18, el.boxH),
                            displayValue: false,
                            margin: 0,
                            background: '#ffffff',
                            lineColor: '#000000',
                        });
                        const destW = Math.min(el.boxW, bcCanvas.width);
                        const destH = Math.max(18, el.boxH);
                        const dx = Math.round(el.x - destW / 2);
                        const dy = Math.round(el.y - destH / 2);
                        ctx.imageSmoothingEnabled = false;
                        ctx.drawImage(bcCanvas, dx, dy, destW, destH);
                        ctx.imageSmoothingEnabled = true;
                        boxes[key] = { x: dx, y: dy, w: destW, h: destH };
                    } catch {
                        // Skip invalid barcode chars
                    }
                }
                continue;
            }

            const text = this.getElementDisplayValue(key, el, unitData);
            if (!text) {
                if (editorMode && key === 'cornerTag') {
                    const pw = 56;
                    const ph = 22;
                    const px = el.align === 'right' ? el.x - pw : el.align === 'center' ? el.x - pw / 2 : el.x;
                    boxes[key] = { x: px, y: el.y, w: pw, h: ph };
                }
                continue;
            }

            let fSize = el.fontSize || 18;
            const weight = el.bold ? '800' : '500';
            const fam = key === 'imeiText' ? monoFamily : fontFamily;
            const maxW = el.maxWidth || 360;

            ctx.font = `${weight} ${fSize}px ${fam}`;
            while (fSize > 11 && ctx.measureText(text).width > maxW) {
                fSize -= 1;
                ctx.font = `${weight} ${fSize}px ${fam}`;
            }

            const renderedText = truncateText(ctx, text, maxW);
            const metrics = ctx.measureText(renderedText);
            const tw = Math.max(16, metrics.width);
            const th = Math.round(fSize * 1.15);

            ctx.fillStyle = '#000000';
            ctx.textAlign = el.align || 'left';
            ctx.textBaseline = 'top';
            ctx.fillText(renderedText, el.x, el.y);

            const bx = el.align === 'right' ? el.x - tw : el.align === 'center' ? el.x - tw / 2 : el.x;
            boxes[key] = { x: bx - 3, y: el.y - 2, w: tw + 6, h: th + 4 };
        }

        ctx.restore();

        if (options.binarize !== false) {
            binarizeCanvas(canvas, cfg.threshold);
        }

        if (editorMode) {
            const cornerBox = boxes.cornerTag;
            const cornerVal = this.getElementDisplayValue('cornerTag', elements.cornerTag, unitData);
            if (elements.cornerTag?.visible && cornerBox && !cornerVal) {
                ctx.save();
                ctx.strokeStyle = '#94a3b8';
                ctx.lineWidth = 1;
                ctx.setLineDash([3, 3]);
                ctx.strokeRect(cornerBox.x, cornerBox.y, cornerBox.w, cornerBox.h);
                ctx.font = `600 11px ${fontFamily}`;
                ctx.fillStyle = '#64748b';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText('[Tag]', cornerBox.x + cornerBox.w / 2, cornerBox.y + cornerBox.h / 2);
                ctx.restore();
            }

            if (selectedKey && boxes[selectedKey]) {
                const b = boxes[selectedKey];
                ctx.save();
                ctx.strokeStyle = '#4f46e5';
                ctx.lineWidth = 2;
                ctx.setLineDash([5, 3]);
                ctx.strokeRect(b.x - 2, b.y - 2, b.w + 4, b.h + 4);
                ctx.setLineDash([]);
                ctx.fillStyle = '#4f46e5';
                const hs = 5;
                ctx.fillRect(b.x - 4, b.y - 4, hs, hs);
                ctx.fillRect(b.x + b.w - 1, b.y - 4, hs, hs);
                ctx.fillRect(b.x - 4, b.y + b.h - 1, hs, hs);
                ctx.fillRect(b.x + b.w - 1, b.y + b.h - 1, hs, hs);
                ctx.restore();
            }
        }

        return { widthPx, heightPx, config: cfg, profile, boxes };
    }

    async printUnit(unitData = SAMPLE_UNIT_IOS, configOverride = null, options = {}) {
        if (!this.client || !this.client.isConnected?.()) {
            throw new Error('Printer Niimbot B1 belum terhubung. Klik hubungkan Bluetooth atau USB terlebih dahulu.');
        }

        const cfg = sanitizeConfig(configOverride || this.config);
        const canvas = document.createElement('canvas');
        await this.renderLabel(canvas, unitData, cfg, {
            binarize: true,
            editorMode: false,
            selectedKey: null,
            profile: options.profile,
        });

        const modelMeta = this.client.getModelMetadata?.();
        const printDirection = modelMeta?.printDirection || 'top';
        const taskName = this.client.getPrintTaskType?.() || 'B1';
        const copies = Math.max(1, Math.round(cfg.copies || 1));

        const encoded = ImageEncoder.encodeCanvas(canvas, PageColorType.SingleColor, printDirection);

        const task = this.client.protocol.newPrintTask(taskName, {
            density: cfg.density,
            labelType: cfg.labelType,
            totalPages: copies,
            pageColor: PageColorType.SingleColor,
            statusPollIntervalMs: 150,
            statusTimeoutMs: 10000,
            pageTimeoutMs: 15000,
        });

        this.setStatus({ printing: true, lastError: '' });
        const wasHeartbeat = this.client.isHeartbeatStarted?.() || false;

        try {
            this.client.stopHeartbeat?.();
            await task.printInit();
            await task.printPage(encoded, copies);
            await task.waitForPageFinished();
            await task.waitForFinished();
            return { ok: true, copies };
        } catch (err) {
            const message = translatePrinterError(err);
            this.setStatus({ lastError: message });
            throw new Error(message);
        } finally {
            try {
                await task.printEnd();
            } catch {
                // noop
            }
            if (wasHeartbeat && this.client?.isConnected?.()) {
                this.client.startHeartbeat?.();
            }
            this.setStatus({ printing: false });
        }
    }

    async exportPng(unitData = SAMPLE_UNIT_IOS, configOverride = null, preferShare = true, options = {}) {
        const cfg = sanitizeConfig(configOverride || this.config);
        const canvas = document.createElement('canvas');
        await this.renderLabel(canvas, unitData, cfg, {
            binarize: true,
            editorMode: false,
            selectedKey: null,
            profile: options.profile,
        });

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
        if (!blob) {
            throw new Error('Gagal membuat file gambar PNG label.');
        }

        const safeImei = String(unitData?.imei || 'test')
            .replace(/[^a-zA-Z0-9_-]/g, '')
            .slice(0, 32);
        const fileName = `label_${safeImei || 'unit'}.png`;

        if (preferShare && this.getCapabilities().supportsFileShare) {
            try {
                const file = new File([blob], fileName, { type: 'image/png' });
                if (navigator.canShare({ files: [file] })) {
                    await navigator.share({
                        files: [file],
                        title: `Label ${unitData?.product_name || safeImei}`,
                    });
                    return { ok: true, method: 'share' };
                }
            } catch (err) {
                if (err?.name === 'AbortError') {
                    return { ok: false, cancelled: true, method: 'share' };
                }
            }
        }

        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = fileName;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
        return { ok: true, method: 'download' };
    }
}

if (typeof window !== 'undefined') {
    window.NiimbotLabelPrinter = window.NiimbotLabelPrinter || new NiimbotLabelPrinterManager();
    window.NiimbotPresets = LABEL_SIZE_PRESETS;
    window.NiimbotLabelTypes = LABEL_TYPE_OPTIONS;
    window.NiimbotDefaultConfig = DEFAULT_CONFIG;
    window.NiimbotElementOrderByProfile = ELEMENT_ORDER_BY_PROFILE;
    window.NiimbotSampleUnits = SAMPLE_UNITS;

    window.createNiimbotPricingUI = function (wire) {
        const mgr = window.NiimbotLabelPrinter;
        return {
            wire,
            status: mgr.getStatus(),
            capabilities: mgr.getCapabilities(),
            presets: LABEL_SIZE_PRESETS,
            labelTypes: LABEL_TYPE_OPTIONS,

            showSettingsModal: false,
            showPrintModal: false,
            activeTab: 'layout', // layout | size | connect
            editingProfile: 'ios', // ios | android

            config: mgr.getConfig(),
            draftConfig: mgr.getConfig(),
            selectedElementKey: 'price',
            printCopies: 1,

            activeUnit: null,
            editLabel: {
                device_profile: 'ios',
                product_name: '',
                garansi: '',
                kondisi_fisik: '',
                bh: '',
                ram_internal: '',
                corner_tag: '',
            },

            pixelInfo: mgr.getPixelSize(),
            settingsPixelInfo: mgr.getPixelSize(),
            editorBoxes: {},

            draggingKey: null,
            dragOffsetX: 0,
            dragOffsetY: 0,

            feedbackMsg: '',
            feedbackType: 'info',
            actionBusy: false,
            exportedPngPendingMark: false,
            _statusHandler: null,
            _previewTimer: null,
            _printPreviewTimer: null,

            init() {
                this.status = mgr.getStatus();
                this.capabilities = mgr.getCapabilities();
                this.config = mgr.getConfig();
                this.draftConfig = mgr.getConfig();
                this.printCopies = this.config.copies || 1;
                this.updatePixelInfo();

                this._statusHandler = (e) => {
                    if (e?.detail?.status) this.status = e.detail.status;
                    if (e?.detail?.capabilities) this.capabilities = e.detail.capabilities;
                };
                window.addEventListener('niimbot:status-changed', this._statusHandler);
            },

            destroy() {
                if (this._statusHandler) {
                    window.removeEventListener('niimbot:status-changed', this._statusHandler);
                    this._statusHandler = null;
                }
                if (this._previewTimer) clearTimeout(this._previewTimer);
                if (this._printPreviewTimer) clearTimeout(this._printPreviewTimer);
            },

            get activeElementOrder() {
                return ELEMENT_ORDER_BY_PROFILE[this.editingProfile] || ELEMENT_ORDER_BY_PROFILE.ios;
            },

            get activeDraftElements() {
                return this.draftConfig?.profiles?.[this.editingProfile] || {};
            },

            get selectedEl() {
                return this.activeDraftElements?.[this.selectedElementKey] || null;
            },

            setFeedback(msg, type = 'info') {
                this.feedbackMsg = msg;
                this.feedbackType = type;
            },

            updatePixelInfo() {
                this.pixelInfo = mgr.getPixelSize(this.config);
                this.settingsPixelInfo = mgr.getPixelSize(this.draftConfig);
            },

            getMergedActiveUnit() {
                if (!this.activeUnit) return SAMPLE_UNITS[this.editingProfile] || SAMPLE_UNIT_IOS;
                return {
                    ...this.activeUnit,
                    device_profile: this.editLabel.device_profile === 'android' ? 'android' : 'ios',
                    product_name: this.editLabel.product_name,
                    garansi: this.editLabel.garansi,
                    kondisi_fisik: this.editLabel.kondisi_fisik,
                    bh: this.editLabel.bh,
                    ram_internal: this.editLabel.ram_internal,
                    corner_tag: this.editLabel.corner_tag,
                };
            },

            getSettingsPreviewUnit() {
                if (this.activeUnit && this.editLabel.device_profile === this.editingProfile) {
                    return this.getMergedActiveUnit();
                }
                return SAMPLE_UNITS[this.editingProfile] || SAMPLE_UNIT_IOS;
            },

            openSettingsModal(tab = 'layout', profile = null) {
                this.config = mgr.getConfig();
                this.draftConfig = mgr.getConfig();
                if (profile === 'ios' || profile === 'android') {
                    this.editingProfile = profile;
                }
                this.ensureValidSelectedElement();
                this.activeTab = tab;
                this.feedbackMsg = '';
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
                } else if (!this.activeDraftElements?.[this.selectedElementKey]) {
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
                const next = profile === 'android' ? 'android' : 'ios';
                this.editLabel.device_profile = next;
                this.refreshPrintPreview();
            },

            selectElement(key) {
                if (!this.activeDraftElements?.[key]) return;
                this.selectedElementKey = key;
                this.refreshSettingsPreview();
            },

            centerSelectedHorizontally() {
                const el = this.selectedEl;
                if (!el) return;
                const { widthPx } = this.settingsPixelInfo;
                el.x = Math.round(widthPx / 2);
                if (el.kind === 'text' || el.kind === 'price') {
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
                const canvas = this.$refs.settingsPreviewCanvas;
                if (!canvas) return;
                const targetUnit = this.getSettingsPreviewUnit();
                const info = await mgr.renderLabel(canvas, targetUnit, this.draftConfig, {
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
                    if (!b || !els[key]?.visible) continue;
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
                    e.currentTarget.setPointerCapture?.(e.pointerId);
                } catch {
                    // noop
                }
                this.refreshSettingsPreview();
            },

            onEditorPointerMove(e) {
                if (!this.draggingKey) return;
                const pt = this.getCanvasCoords(e);
                const el = this.activeDraftElements?.[this.draggingKey];
                if (!el) return;
                el.x = Math.round(clamp(pt.x + this.dragOffsetX, 0, this.settingsPixelInfo.widthPx, el.x));
                el.y = Math.round(clamp(pt.y + this.dragOffsetY, 0, this.settingsPixelInfo.heightPx, el.y));
                this.refreshSettingsPreview();
            },

            onEditorPointerUp(e) {
                if (!this.draggingKey) return;
                try {
                    e?.currentTarget?.releasePointerCapture?.(e.pointerId);
                } catch {
                    // noop
                }
                this.draggingKey = null;
            },

            saveSettings() {
                this.config = mgr.saveConfig(this.draftConfig);
                this.printCopies = this.config.copies || 1;
                this.updatePixelInfo();
                this.setFeedback('Desain iOS & Android serta pengaturan label disimpan di browser ini.', 'success');
                if (this.showPrintModal) {
                    this.$nextTick(() => this.refreshPrintPreview());
                }
            },

            resetActiveProfile() {
                const p = this.editingProfile;
                this.config = mgr.resetProfileConfig(p);
                this.draftConfig = mgr.getConfig();
                this.ensureValidSelectedElement();
                this.setFeedback(
                    `Profil ${p === 'android' ? 'Android (RAM/Internal)' : 'iOS / Apple (BH)'} dikembalikan ke default GSK 50×30 mm.`,
                    'info'
                );
                this.$nextTick(() => this.refreshSettingsPreview());
            },

            async connectBt() {
                this.actionBusy = true;
                this.feedbackMsg = '';
                try {
                    await mgr.connectBluetooth();
                    this.setFeedback('Terhubung via Bluetooth ke ' + (this.status.deviceName || 'Niimbot B1') + '.', 'success');
                } catch (err) {
                    this.setFeedback(err?.message || 'Gagal menghubungkan Bluetooth.', 'error');
                } finally {
                    this.actionBusy = false;
                }
            },

            async connectUsb() {
                this.actionBusy = true;
                this.feedbackMsg = '';
                try {
                    await mgr.connectSerial();
                    this.setFeedback('Terhubung via kabel USB ke ' + (this.status.deviceName || 'Niimbot B1') + '.', 'success');
                } catch (err) {
                    this.setFeedback(err?.message || 'Gagal menghubungkan USB.', 'error');
                } finally {
                    this.actionBusy = false;
                }
            },

            async disconnectPrinter() {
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
                    payload = JSON.parse(el?.dataset?.unit || 'null');
                } catch {
                    payload = null;
                }
                if (!payload) return;

                this.config = mgr.getConfig();
                this.activeUnit = payload;
                this.editLabel = {
                    device_profile: payload.device_profile === 'android' ? 'android' : 'ios',
                    product_name: payload.product_name || '',
                    garansi: payload.garansi || '',
                    kondisi_fisik: payload.kondisi_fisik || '',
                    bh: payload.bh || '',
                    ram_internal: payload.ram_internal || '',
                    corner_tag: payload.corner_tag || '',
                };
                this.printCopies = this.config.copies || 1;
                this.exportedPngPendingMark = false;
                this.feedbackMsg = '';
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
                if (!this.activeUnit?.sn_id || !this.wire?.saveLabelMeta) return;
                this.actionBusy = true;
                try {
                    await this.wire.saveLabelMeta(this.activeUnit.sn_id, { ...this.editLabel });
                    this.activeUnit = this.getMergedActiveUnit();
                    this.setFeedback('Info label unit disimpan ke database.', 'success');
                } finally {
                    this.actionBusy = false;
                }
            },

            async printActiveUnit() {
                if (!this.activeUnit) return;
                this.actionBusy = true;
                this.feedbackMsg = '';
                try {
                    const unitData = this.getMergedActiveUnit();
                    const printCfg = { ...this.config, copies: this.printCopies };
                    await mgr.printUnit(unitData, printCfg, { profile: unitData.device_profile });
                    if (unitData.sn_id && this.wire && typeof this.wire.markLabelPrinted === 'function') {
                        await this.wire.markLabelPrinted(unitData.sn_id, { ...this.editLabel });
                    }
                    this.activeUnit = unitData;
                    this.setFeedback('Label berhasil dicetak ke Niimbot B1!', 'success');
                    this.exportedPngPendingMark = false;
                } catch (err) {
                    this.setFeedback(err?.message || 'Gagal mencetak label.', 'error');
                } finally {
                    this.actionBusy = false;
                }
            },

            async testPrintFromSettings() {
                this.actionBusy = true;
                this.feedbackMsg = '';
                try {
                    const targetUnit = this.getSettingsPreviewUnit();
                    const cfgToUse = { ...this.draftConfig, copies: 1 };
                    await mgr.printUnit(targetUnit, cfgToUse, { profile: this.editingProfile });
                    this.setFeedback('Test print berhasil dikirim ke Niimbot B1.', 'success');
                } catch (err) {
                    this.setFeedback(err?.message || 'Gagal test print.', 'error');
                } finally {
                    this.actionBusy = false;
                }
            },

            async exportActiveUnitPng(preferShare = true) {
                if (!this.activeUnit) return;
                this.actionBusy = true;
                this.feedbackMsg = '';
                try {
                    const unitData = this.getMergedActiveUnit();
                    const res = await mgr.exportPng(unitData, this.config, preferShare, {
                        profile: unitData.device_profile,
                    });
                    if (res?.cancelled) {
                        this.setFeedback('Share gambar dibatalkan.', 'info');
                    } else if (res?.method === 'share') {
                        this.setFeedback('Gambar siap dibagikan ke aplikasi Niimbot / Foto.', 'success');
                        this.exportedPngPendingMark = true;
                    } else {
                        this.setFeedback('File PNG label diunduh. Buka di aplikasi Niimbot untuk cetak.', 'success');
                        this.exportedPngPendingMark = true;
                    }
                } catch (err) {
                    this.setFeedback(err?.message || 'Gagal membuat gambar PNG.', 'error');
                } finally {
                    this.actionBusy = false;
                }
            },

            async exportSettingsPng() {
                this.actionBusy = true;
                this.feedbackMsg = '';
                try {
                    const targetUnit = this.getSettingsPreviewUnit();
                    await mgr.exportPng(targetUnit, this.draftConfig, false, {
                        profile: this.editingProfile,
                    });
                    this.setFeedback('File PNG preview diunduh.', 'success');
                } catch (err) {
                    this.setFeedback(err?.message || 'Gagal mengunduh PNG.', 'error');
                } finally {
                    this.actionBusy = false;
                }
            },

            async markExportedAsPrinted() {
                if (!this.activeUnit?.sn_id || !this.wire) return;
                this.actionBusy = true;
                try {
                    const ok = await this.wire.markLabelPrinted(this.activeUnit.sn_id, { ...this.editLabel });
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
}

export default typeof window !== 'undefined' ? window.NiimbotLabelPrinter : null;
