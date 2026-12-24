/**
 * Format ukuran file menjadi string mudah dibaca (KB / MB).
 */
export function formatFileSize(bytes) {
    const n = Number(bytes || 0);
    if (!Number.isFinite(n) || n <= 0) return '0 KB';
    if (n < 1024 * 1024) return `${Math.max(1, Math.round(n / 1024))} KB`;
    return `${(n / (1024 * 1024)).toFixed(2)} MB`;
}

/**
 * Muat sumber gambar yang dapat digambar ke canvas + fungsi pembersih memori.
 * Mendukung auto-orientasi EXIF di iOS/Android/macOS/Windows.
 */
async function loadDrawableImage(file) {
    if (typeof createImageBitmap === 'function') {
        try {
            const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
            return {
                source: bitmap,
                width: bitmap.width,
                height: bitmap.height,
                cleanup: () => {
                    try {
                        bitmap.close();
                    } catch {
                        // abaikan
                    }
                },
            };
        } catch {
            // Fallback ke HTMLImageElement (mis. Safari lama atau opsi tidak didukung)
        }
    }

    const objectUrl = URL.createObjectURL(file);
    try {
        const img = await new Promise((resolve, reject) => {
            const el = new Image();
            el.onload = () => resolve(el);
            el.onerror = () => reject(new Error('Gagal membaca gambar'));
            el.src = objectUrl;
        });
        return {
            source: img,
            width: img.naturalWidth || img.width,
            height: img.naturalHeight || img.height,
            cleanup: () => URL.revokeObjectURL(objectUrl),
        };
    } catch (err) {
        URL.revokeObjectURL(objectUrl);
        throw err;
    }
}

/**
 * Kompres file gambar di sisi browser sebelum diunggah (Windows, macOS, Android, iOS).
 * - Chrome / Edge / Firefox / Android: encode WebP.
 * - Safari macOS / iOS (WebKit tidak mendukung canvas WebP encode):
 *   otomatis fallback ke JPEG (dengan background putih bila preserveTransparency=false)
 *   sehingga screenshot PNG Retina macOS 4-8 MB tetap menyusut jadi ~150-250 KB.
 * - Juga mengonversi HEIC/HEIF ke JPEG di Safari macOS/iOS bila browser mendukung decode-nya.
 */
export async function compressImageFile(
    file,
    {
        maxWidth = 1600,
        maxHeight = 1600,
        quality = 0.82,
        jpegQuality = 0.84,
        preserveTransparency = false,
        skipBelowBytes = 140 * 1024,
    } = {}
) {
    if (!file) {
        throw new Error('File gambar tidak valid.');
    }

    const originalSize = file.size || 0;
    const ext = (file.name?.split('.').pop() || '').toLowerCase();
    const isHeic = ['heic', 'heif'].includes(ext) || ['image/heic', 'image/heif'].includes((file.type || '').toLowerCase());

    if (ext === 'svg' || ext === 'gif') {
        return {
            file,
            originalBytes: originalSize,
            compressedBytes: originalSize,
            skipped: true,
        };
    }

    let loaded;
    try {
        loaded = await loadDrawableImage(file);
    } catch {
        if (isHeic) {
            throw new Error(
                `Format HEIC (${file.name}) tidak didukung oleh browser ini. Buka lewat Safari atau ubah ke JPG/PNG terlebih dahulu.`
            );
        }
        throw new Error(`File "${file.name}" tidak dapat dibaca sebagai gambar.`);
    }

    const canvas = document.createElement('canvas');
    try {
        const origW = Math.max(1, loaded.width || 1);
        const origH = Math.max(1, loaded.height || 1);
        const scale = Math.min(1, maxWidth / origW, maxHeight / origH);

        // Jika bukan HEIC, sudah ringkas, dimensi sudah aman, dan formatnya sudah diterima backend
        const acceptedMime = ['image/jpeg', 'image/png', 'image/webp'].includes((file.type || '').toLowerCase());
        if (!isHeic && acceptedMime && scale >= 1 && originalSize <= skipBelowBytes) {
            return {
                file,
                originalBytes: originalSize,
                compressedBytes: originalSize,
                width: origW,
                height: origH,
                skipped: true,
            };
        }

        const targetW = Math.max(1, Math.round(origW * scale));
        const targetH = Math.max(1, Math.round(origH * scale));
        canvas.width = targetW;
        canvas.height = targetH;

        const ctx = canvas.getContext('2d');
        if (!ctx) {
            return {
                file,
                originalBytes: originalSize,
                compressedBytes: originalSize,
                width: origW,
                height: origH,
                skipped: true,
            };
        }

        // Isi background putih untuk screenshot agar fallback JPEG tidak punya pinggiran hitam
        if (!preserveTransparency) {
            ctx.fillStyle = '#FFFFFF';
            ctx.fillRect(0, 0, targetW, targetH);
        }

        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(loaded.source, 0, 0, targetW, targetH);

        const toBlobAsync = (mime, q) =>
            new Promise((resolve) => {
                try {
                    canvas.toBlob((b) => resolve(b), mime, q);
                } catch {
                    resolve(null);
                }
            });

        // 1. Coba WebP dulu (Chrome, Edge, Firefox, Android)
        let blob = await toBlobAsync('image/webp', quality);
        let outExt = 'webp';
        let outMime = 'image/webp';

        // 2. Fallback untuk Safari macOS / iOS yang tidak mendukung WebP encode di canvas
        if (!blob || blob.type !== 'image/webp') {
            if (preserveTransparency && (ext === 'png' || file.type === 'image/png')) {
                blob = await toBlobAsync('image/png');
                outExt = 'png';
                outMime = 'image/png';
            } else {
                blob = await toBlobAsync('image/jpeg', jpegQuality);
                outExt = 'jpg';
                outMime = 'image/jpeg';
            }
        }

        if (!blob) {
            return {
                file,
                originalBytes: originalSize,
                compressedBytes: originalSize,
                width: origW,
                height: origH,
                skipped: true,
            };
        }

        // Jika hasil kompresi ternyata lebih besar dan tidak perlu konversi format/resize, pakai file asli
        if (!isHeic && acceptedMime && scale >= 1 && blob.size >= originalSize) {
            return {
                file,
                originalBytes: originalSize,
                compressedBytes: originalSize,
                width: origW,
                height: origH,
                skipped: true,
            };
        }

        const baseName = (file.name || 'screenshot').replace(/\.[^.]+$/, '') || 'screenshot';
        const compressedFile = new File([blob], `${baseName}.${outExt}`, {
            type: outMime,
            lastModified: Date.now(),
        });

        return {
            file: compressedFile,
            originalBytes: originalSize,
            compressedBytes: compressedFile.size,
            width: targetW,
            height: targetH,
            format: outExt.toUpperCase(),
            skipped: false,
        };
    } finally {
        loaded.cleanup();
        // Bebaskan memori buffer canvas segera (penting di Safari iOS/macOS saat proses 20 gambar)
        canvas.width = 0;
        canvas.height = 0;
    }
}
