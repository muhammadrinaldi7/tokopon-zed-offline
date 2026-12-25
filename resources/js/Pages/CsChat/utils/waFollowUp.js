export async function copyTextToClipboard(text) {
    const value = String(text ?? '');
    if (!value) return false;

    try {
        if (navigator?.clipboard?.writeText && window.isSecureContext) {
            await navigator.clipboard.writeText(value);
            return true;
        }
    } catch {
        // Fallback di bawah
    }

    try {
        const el = document.createElement('textarea');
        el.value = value;
        el.setAttribute('readonly', '');
        el.style.position = 'fixed';
        el.style.left = '-9999px';
        document.body.appendChild(el);
        el.select();
        const ok = document.execCommand('copy');
        document.body.removeChild(el);
        return ok;
    } catch {
        return false;
    }
}

export function getWaFollowUpLabel(mode, { compact = false, long = false } = {}) {
    if (mode === 'wa_web') {
        if (compact) return 'WA';
        if (long) return 'Lanjut Chat via WhatsApp';
        return 'Lanjut via WhatsApp';
    }
    if (mode === 'mekari_api') {
        if (compact) return 'Mekari';
        if (long) return 'Follow Up via Mekari Qontak';
        return 'Follow Up via Mekari';
    }
    // default: mekari_web
    if (compact) return 'Mekari';
    if (long) return 'Buka Inbox Mekari Qontak';
    return 'Buka di Mekari Qontak';
}

export function getWaFollowUpHint(waFollowUp) {
    if (!waFollowUp) return '';
    if (waFollowUp.mode === 'wa_web') {
        return 'Membuka WhatsApp Web pribadi.';
    }
    if (waFollowUp.qontakRoomId) {
        return 'Room Mekari Qontak sudah terhubung — langsung membuka percakapan.';
    }
    if (waFollowUp.mode === 'mekari_api' && waFollowUp.canSendMekariApi) {
        return 'Kirim template resmi dari nomor Mekari Qontak & buka Inbox.';
    }
    return 'Menyalin nomor & membuka Inbox Mekari Qontak.';
}

/**
 * Jalankan aksi follow-up WhatsApp sesuai mode Hybrid:
 * - mekari_web: copy nomor ke clipboard + auto-lookup room Mekari (0 biaya template) + buka https://chat.qontak.com/inbox-v2 (atau ?room=<room_id>)
 * - mekari_api: buka modal kirim template Mekari (atau fallback mekari_web jika belum lengkap)
 * - wa_web: buka link https://wa.me/...
 */
export async function executeWaFollowUp(
    waFollowUp,
    { onToast, onOpenMekariModal, onLogOpen, onResolveRoom } = {}
) {
    if (!waFollowUp) {
        onToast?.('Nomor WhatsApp pelanggan belum tersedia.', 'error');
        return;
    }

    const mode = waFollowUp.mode || 'mekari_web';

    if (mode === 'wa_web') {
        if (waFollowUp.waWebUrl) {
            window.open(waFollowUp.waWebUrl, '_blank', 'noopener,noreferrer');
        }
        return;
    }

    if (mode === 'mekari_api' && waFollowUp.canSendMekariApi && onOpenMekariModal) {
        onOpenMekariModal(waFollowUp);
        return;
    }

    // Mode mekari_web (atau fallback): auto-lookup room jika belum tersimpan & kredensial API ada
    if (!waFollowUp.qontakRoomId && waFollowUp.canLookupMekariRoom && onResolveRoom) {
        // Buka tab secara sinkron agar tidak diblokir popup blocker browser
        const popup = window.open('about:blank', '_blank');
        if (popup) {
            try {
                popup.opener = null;
                popup.document.title = 'Membuka Mekari Qontak...';
                popup.document.body.innerHTML =
                    '<div style="font-family:system-ui,-apple-system,sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;color:#334155;font-size:14px;">Mencari room chat di Mekari Qontak...</div>';
            } catch {
                // Abaikan jika browser membatasi akses dokumen tab baru
            }
        }

        const copied = await copyTextToClipboard(waFollowUp.phone);
        let resolved = null;
        try {
            resolved = await onResolveRoom(waFollowUp);
        } catch {
            resolved = null;
        }

        const finalUrl = resolved?.open_url || waFollowUp.mekariInboxUrl || 'https://chat.qontak.com/inbox-v2';
        if (popup && !popup.closed) {
            popup.location.href = finalUrl;
        } else {
            window.open(finalUrl, '_blank', 'noopener,noreferrer');
        }

        if (resolved?.found_room) {
            onToast?.(`Room Mekari ditemukan! Membuka langsung chat ${waFollowUp.customerName}...`);
        } else if (copied) {
            onToast?.(
                `Belum ada room Mekari untuk ${waFollowUp.phone}. Nomor disalin — tempel (Ctrl+V) di Inbox Mekari.`,
                'info'
            );
        } else {
            onToast?.(`Membuka Inbox Mekari Qontak. Cari nomor: ${waFollowUp.phone}`, 'info');
        }
        return;
    }

    // Jalur sinkron jika room_id sudah tersimpan atau kredensial lookup API belum tersedia
    const copied = await copyTextToClipboard(waFollowUp.phone);
    const targetUrl = waFollowUp.mekariInboxUrl || 'https://chat.qontak.com/inbox-v2';
    window.open(targetUrl, '_blank', 'noopener,noreferrer');
    onLogOpen?.(waFollowUp);

    if (waFollowUp.qontakRoomId) {
        onToast?.(`Membuka room Mekari Qontak untuk ${waFollowUp.customerName}...`);
    } else if (mode === 'mekari_api' && !waFollowUp.canSendMekariApi) {
        onToast?.(
            copied
                ? `Nomor ${waFollowUp.phone} disalin & Inbox Mekari dibuka. (Lengkapi Template ID Qontak di Pengaturan CRM untuk kirim otomatis).`
                : 'Inbox Mekari dibuka. Lengkapi Template ID Qontak di Pengaturan CRM untuk kirim otomatis.',
            'info'
        );
    } else {
        onToast?.(
            copied
                ? `Nomor ${waFollowUp.phone} disalin! Tempel (Ctrl+V) di kolom cari Mekari Qontak.`
                : `Membuka Inbox Mekari Qontak. Cari nomor: ${waFollowUp.phone}`
        );
    }
}
