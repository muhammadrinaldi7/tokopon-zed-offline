export const SMART_VARIABLE_GROUPS = [
    {
        key: 'umum',
        label: 'Umum & Waktu',
        items: [
            { token: '{nama}', desc: 'Nama Pelanggan (fallback: Kak)', sample: 'Budi' },
            { token: '{salam}', desc: 'Sapaan otomatis (Pagi/Siang/Sore/Malam)', sample: null },
            { token: '{cs}', desc: 'Nama CS yang bertugas', sample: 'Rina' },
            { token: '{toko}', desc: 'Nama Toko / Unit Bisnis percakapan', sample: 'Syihab Store' },
            { token: '{tanggal}', desc: 'Tanggal hari ini (format Indonesia)', sample: null },
        ],
    },
    {
        key: 'produk',
        label: 'Produk & Unit',
        items: [
            { token: '{produk}', desc: 'Nama produk dipilih / ditanyakan', sample: 'iPhone 15 Pro 256GB' },
            { token: '{harga}', desc: 'Harga produk terformat (Rp ...)', sample: 'Rp 16.500.000' },
            { token: '{lokasi}', desc: 'Lokasi cabang / gudang unit ready', sample: 'SYB - Banjarbaru' },
            { token: '{sku}', desc: 'Kode SKU atau kode unit', sample: 'IP15P-256-NT' },
            { token: '{bh}', desc: 'Battery Health unit second', sample: '92%' },
            { token: '{imei_masked}', desc: 'IMEI tersensor (aman untuk pelanggan)', sample: '3568****4912' },
            { token: '{imei}', desc: 'IMEI lengkap unit second', sample: '356890112234912' },
        ],
    },
    {
        key: 'pelanggan',
        label: 'Pelanggan & CRM',
        items: [
            { token: '{hp}', desc: 'Nomor HP / WhatsApp pelanggan', sample: '081234567890' },
            { token: '{tier}', desc: 'Tier loyalty pelanggan', sample: 'GOLD' },
            { token: '{poin}', desc: 'Saldo poin loyalty pelanggan', sample: '1.250' },
            { token: '{domisili}', desc: 'Kota / domisili pelanggan', sample: 'Banjarbaru' },
            { token: '{no_order}', desc: 'Nomor pesanan terakhir pelanggan', sample: 'ORD-20261220-001' },
        ],
    },
];

export const SMART_VARIABLES = SMART_VARIABLE_GROUPS.flatMap((group) => group.items);

/**
 * Sapaan waktu otomatis berdasarkan jam lokal saat ini.
 */
export function getGreetingByHour(date = new Date()) {
    const hour = date.getHours();
    if (hour >= 4 && hour < 11) return 'Pagi';
    if (hour >= 11 && hour < 15) return 'Siang';
    if (hour >= 15 && hour < 18) return 'Sore';
    return 'Malam';
}

/**
 * Format tanggal hari ini dalam bahasa Indonesia (contoh: 23 Des 2026).
 */
export function formatIndonesianDate(date = new Date()) {
    try {
        return new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        }).format(date);
    } catch {
        return date.toLocaleDateString();
    }
}

function formatRupiah(value) {
    if (value === null || value === undefined || value === '') return '';
    if (typeof value === 'string') {
        const trimmed = value.trim();
        if (!trimmed) return '';
        if (/^rp/i.test(trimmed)) return trimmed;
        const numeric = Number(trimmed.replace(/[^0-9.-]/g, ''));
        if (Number.isFinite(numeric) && numeric > 0) {
            return `Rp ${numeric.toLocaleString('id-ID')}`;
        }
        return trimmed;
    }
    const numeric = Number(value);
    if (!Number.isFinite(numeric) || numeric <= 0) return '';
    return `Rp ${numeric.toLocaleString('id-ID')}`;
}

function formatBatteryHealth(raw) {
    if (raw === null || raw === undefined) return '';
    const str = String(raw).trim();
    if (!str) return '';
    return /^\d+(\.\d+)?$/.test(str) ? `${str}%` : str;
}

function resolveProductLocation(product) {
    if (!product) return '';
    const direct = product.warehouseName || product.warehouse_name || '';
    if (direct && String(direct).trim()) return String(direct).trim();

    if (Array.isArray(product.warehouse_stocks) && product.warehouse_stocks.length > 0) {
        const readyNames = product.warehouse_stocks
            .filter((w) => Number(w?.stock ?? 0) > 0 && w?.warehouse_name)
            .map((w) => String(w.warehouse_name).trim());
        if (readyNames.length > 0) {
            return [...new Set(readyNames)].slice(0, 3).join(', ');
        }
    }
    return '';
}

function resolveStoreName(activeConv, fallbackStoreName = 'Syihab Store') {
    const buName = String(activeConv?.businessUnitName || '').trim();
    const genericNames = ['', 'toko retail', 'umum', 'semua toko'];
    if (buName && !genericNames.includes(buName.toLowerCase())) {
        return buName;
    }
    return fallbackStoreName;
}

/**
 * Substitusi seluruh variabel pintar template balas cepat.
 */
export function resolveTemplateVariables(
    rawText,
    {
        activeConv = null,
        selectedProduct = null,
        customerCrm = null,
        currentUserName = 'CS',
        fallbackStoreName = 'Syihab Store',
        now = new Date(),
    } = {}
) {
    if (!rawText) return '';

    const rawCustomerName = activeConv?.userName || customerCrm?.fullName || '';
    const isGenericGuest =
        !rawCustomerName ||
        rawCustomerName.toLowerCase().includes('tamu') ||
        rawCustomerName.toLowerCase().includes('pengunjung');
    const customerName = isGenericGuest ? 'Kak' : rawCustomerName.trim();

    const storeName = resolveStoreName(activeConv, fallbackStoreName);
    const csName = (currentUserName || 'CS').trim();
    const greeting = getGreetingByHour(now);
    const todayDate = formatIndonesianDate(now);

    // Prioritaskan produk yang sedang dipilih di Product Picker, lalu fallback ke konteks produk percakapan
    const product = selectedProduct || activeConv?.product || null;
    const productName = (product?.name || '').trim() || 'unit yang ditanyakan';
    const productPrice =
        formatRupiah(product?.formatted_price || product?.price_label || product?.price || product?.numericPrice) ||
        '-';
    const productLocation = resolveProductLocation(product) || storeName;
    const productSku = (product?.unit_code || product?.itemNo || product?.item_no || '').trim() || '-';
    const productBh = formatBatteryHealth(product?.batteryHealth ?? product?.battery_health) || '-';
    const productImeiMasked = (product?.masked_imei || product?.imei || '').trim() || '-';
    const productImei = (product?.imei || product?.masked_imei || '').trim() || '-';

    // Data Pelanggan & CRM
    const customerPhone = (activeConv?.userPhone || activeConv?.guestPhone || customerCrm?.phone || '').trim() || '-';
    const customerTier = (customerCrm?.loyalty?.tier || activeConv?.loyaltyTier || 'BRONZE').toString().trim();
    const rawPoints = customerCrm?.loyalty?.pointsBalance ?? activeConv?.loyaltyPoints ?? 0;
    const customerPoints = Number(rawPoints || 0).toLocaleString('id-ID');
    const rawDomisili = (customerCrm?.domisili || customerCrm?.address || '').trim();
    const customerDomisili =
        rawDomisili && rawDomisili.toLowerCase() !== 'belum diisi' ? rawDomisili : '-';
    const latestOrderNumber =
        (Array.isArray(customerCrm?.recentOrders) && customerCrm.recentOrders[0]?.orderNumber) || '-';

    const replacements = {
        '{nama}': customerName,
        '{customer_name}': customerName,
        '{salam}': greeting,
        '{toko}': storeName,
        '{store_name}': storeName,
        '{unit_bisnis}': storeName,
        '{cs}': csName,
        '{cs_name}': csName,
        '{tanggal}': todayDate,
        '{produk}': productName,
        '{product_name}': productName,
        '{harga}': productPrice,
        '{price}': productPrice,
        '{lokasi}': productLocation,
        '{cabang}': productLocation,
        '{sku}': productSku,
        '{bh}': productBh,
        '{battery}': productBh,
        '{imei_masked}': productImeiMasked,
        '{imei}': productImei,
        '{hp}': customerPhone,
        '{telepon}': customerPhone,
        '{tier}': customerTier,
        '{poin}': customerPoints,
        '{domisili}': customerDomisili,
        '{no_order}': latestOrderNumber,
    };

    return rawText.replace(/\{[a-z_]+\}/gi, (match) => {
        const key = match.toLowerCase();
        return Object.prototype.hasOwnProperty.call(replacements, key) ? replacements[key] : match;
    });
}

/**
 * Konteks contoh untuk preview live pada modal pengelola template.
 */
export function buildSamplePreviewContext({ businessUnitName = '', currentUserName = 'CS' } = {}) {
    const storeName = businessUnitName?.trim() || 'Syihab Store';
    return {
        activeConv: {
            userName: 'Budi',
            userPhone: '081234567890',
            businessUnitName: storeName,
            product: {
                name: 'iPhone 15 Pro 256GB Natural Titanium',
                price: 'Rp 16.500.000',
                warehouseName: 'SYB - Banjarbaru',
                itemNo: 'IP15P-256-NT',
                batteryHealth: '92%',
                masked_imei: '3568****4912',
                imei: '356890112234912',
            },
        },
        customerCrm: {
            fullName: 'Budi',
            phone: '081234567890',
            domisili: 'Banjarbaru',
            loyalty: {
                tier: 'GOLD',
                pointsBalance: 1250,
            },
            recentOrders: [{ orderNumber: 'ORD-20261220-001' }],
        },
        currentUserName: currentUserName || 'Rina',
        fallbackStoreName: storeName,
    };
}
