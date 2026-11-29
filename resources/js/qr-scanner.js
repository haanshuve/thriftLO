// Scan token QR COD lewat kamera di kartu "Verifikasi token QR" dashboard penjual.
// html5-qrcode baru di-import saat tombol ditekan, jadi tidak ikut ke bundle halaman lain.
// Hasil scan hanya mengisi kolom token; penjual tetap menekan tombol Verifikasi sendiri.

export const TOKEN_PATTERN = /^TL-[A-Z0-9]{8}$/;

export function normalizeToken(text) {
    return String(text ?? '').trim().toUpperCase();
}

export default function initQrScanner(root) {
    const startBtn = root.querySelector('[data-qr-start]');
    const stopBtn = root.querySelector('[data-qr-stop]');
    const area = root.querySelector('[data-qr-area]');
    const reader = root.querySelector('[data-qr-reader]');
    const status = root.querySelector('[data-qr-status]');
    const input = document.getElementById(root.dataset.qrTarget);
    if (!startBtn || !stopBtn || !area || !reader || !status || !input) return;

    let scanner = null;
    let busy = false;

    const setStatus = (message, tone = 'info') => {
        const tones = {
            info: 'text-slate-600',
            success: 'text-emerald-700',
            error: 'text-red-600',
        };
        status.className = `mt-2 text-xs font-medium ${tones[tone] ?? tones.info}`;
        status.textContent = message;
        status.hidden = !message;
    };

    const stop = async () => {
        const current = scanner;
        scanner = null;
        if (current) {
            try {
                if (current.isScanning) await current.stop();
                current.clear();
            } catch {
                // Kamera sudah mati; tidak ada yang perlu dibersihkan lagi
            }
        }
        area.hidden = true;
        startBtn.classList.remove('hidden');
    };

    const describeError = (err) => {
        const name = err?.name ?? '';
        const text = String(err?.message ?? err ?? '');
        if (name === 'NotAllowedError' || name === 'SecurityError' || /permission|denied|notallowed/i.test(text)) {
            return 'Izin kamera ditolak. Izinkan akses kamera di pengaturan browser lalu coba lagi, atau ketik token secara manual.';
        }
        if (name === 'NotFoundError' || name === 'OverconstrainedError' || /notfound|no camera|device not found/i.test(text)) {
            return 'Kamera tidak ditemukan di perangkat ini. Ketik token secara manual.';
        }
        if (name === 'NotReadableError' || /notreadable|could not start/i.test(text)) {
            return 'Kamera sedang dipakai aplikasi lain. Tutup aplikasi tersebut lalu coba lagi.';
        }
        return 'Kamera tidak bisa dibuka. Ketik token secara manual.';
    };

    const onDecoded = async (decodedText) => {
        if (!scanner) return;
        const token = normalizeToken(decodedText);
        if (!TOKEN_PATTERN.test(token)) {
            setStatus('QR terbaca, tapi bukan token ThriftLO (format TL-XXXXXXXX). Arahkan kamera ke QR di HP pembeli.', 'error');
            return; // kamera tetap menyala supaya bisa scan ulang
        }
        await stop();
        input.value = token;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.focus();
        setStatus(`Token ${token} terbaca. Periksa lalu tekan Verifikasi.`, 'success');
    };

    startBtn.addEventListener('click', async () => {
        if (busy || scanner) return;

        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            setStatus('Browser ini tidak bisa mengakses kamera (butuh HTTPS atau localhost). Ketik token secara manual.', 'error');
            return;
        }

        busy = true;
        startBtn.disabled = true;
        setStatus('Membuka kamera…');
        try {
            const { Html5Qrcode } = await import('html5-qrcode');
            area.hidden = false;
            startBtn.classList.add('hidden');
            scanner = new Html5Qrcode(reader.id, { verbose: false });
            await scanner.start(
                { facingMode: 'environment' },
                {
                    fps: 10,
                    qrbox: (w, h) => {
                        const size = Math.floor(Math.min(w, h) * 0.7);
                        return { width: size, height: size };
                    },
                },
                onDecoded,
                () => {}, // frame tanpa QR: abaikan
            );
            setStatus('Arahkan kamera ke QR di HP pembeli.');
        } catch (err) {
            await stop();
            setStatus(describeError(err), 'error');
        } finally {
            busy = false;
            startBtn.disabled = false;
        }
    });

    stopBtn.addEventListener('click', async () => {
        await stop();
        setStatus('Kamera dimatikan.');
    });

    // Matikan kamera kalau penjual meninggalkan halaman
    window.addEventListener('pagehide', () => { stop(); });
}
