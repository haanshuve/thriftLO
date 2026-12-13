// Polling ringan yang hanya berjalan saat tab terlihat.
// - Tab disembunyikan: timer dihentikan, tidak ada request sama sekali.
// - Tab aktif lagi: langsung cek sekali, lalu lanjut sesuai jadwal.
// - backoff: true -> jeda naik bertahap saat gagal (interval, x2, x4, ... maks maxInterval),
//   lalu kembali ke interval begitu berhasil. Tanpa backoff jeda selalu sama.
export function createPoller(task, { interval, maxInterval = 30000, backoff = false }) {
    let timer = null;
    let delay = interval;
    let inFlight = false;
    let stopped = false;

    const schedule = () => {
        clearTimeout(timer);
        timer = null;
        if (!stopped && !document.hidden) {
            timer = setTimeout(tick, delay);
        }
    };

    async function tick() {
        timer = null;
        if (stopped || document.hidden || inFlight) {
            return;
        }
        inFlight = true;
        try {
            await task();
            delay = interval;
        } catch {
            delay = backoff ? Math.min(delay * 2, maxInterval) : interval;
        } finally {
            inFlight = false;
        }
        schedule();
    }

    const onVisibility = () => {
        if (document.hidden) {
            clearTimeout(timer);
            timer = null;
        } else {
            clearTimeout(timer);
            tick();
        }
    };
    document.addEventListener('visibilitychange', onVisibility);

    return {
        start: schedule,
        // Cek sekarang juga (mis. setelah mengirim pesan), jadwal berikutnya dihitung ulang
        now() {
            clearTimeout(timer);
            return tick();
        },
        stop() {
            stopped = true;
            clearTimeout(timer);
            document.removeEventListener('visibilitychange', onVisibility);
        },
    };
}

// fetch JSON/HTML untuk polling: gagal (jaringan, 4xx/5xx, 429) dilempar supaya poller memperlambat diri
export async function pollFetch(url, accept = 'application/json') {
    const res = await fetch(url, {
        headers: { Accept: accept, 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        cache: 'no-store',
    });
    // redirected: sesi habis -> diarahkan ke halaman login; jangan sampai HTML-nya ditempel ke halaman
    if (!res.ok || res.redirected) {
        throw new Error(`HTTP ${res.status}`);
    }
    return accept === 'application/json' ? res.json() : res.text();
}
