/**
 * Format angka Rupiah untuk input form dengan pemisah ribuan titik (contoh: 250000 -> "250.000").
 */
export function formatRupiahInput(value) {
    if (value === null || value === undefined || value === '') {
        return '';
    }
    const digits = String(value).replace(/\D/g, '');
    if (!digits) {
        return '';
    }
    return Number(digits).toLocaleString('id-ID');
}

/**
 * Ambil digit angka murni saja dalam bentuk string (contoh: "250.000" -> "250000").
 */
export function parseRupiahDigits(value) {
    return String(value ?? '').replace(/\D/g, '');
}

/**
 * Konversi input berformat titik menjadi integer (contoh: "250.000" -> 250000).
 */
export function parseRupiahNumber(value) {
    const digits = parseRupiahDigits(value);
    return digits ? parseInt(digits, 10) : 0;
}
