import { createPoller, pollFetch } from './poller';

const LABELS = {
    pending: 'Menunggu pembayaran',
    menunggu_verifikasi: 'Menunggu verifikasi admin',
    paid: 'Disetujui',
    rejected: 'Bukti ditolak',
    expired: 'Kedaluwarsa',
};

const REDIRECT_SECONDS = 3;
const pad = (n) => String(n).padStart(2, '0');

/**
 * Panel bayar QRIS (<x-qris-pay-panel>): poll status tiap 3 dtk selama tab terlihat (berhenti saat
 * tersembunyi, cek sekali saat aktif lagi; jeda naik 3/6/12/24/30 dtk saat error), tanpa reload.
 * paid -> overlay "Pembayaran berhasil" lalu pindah ke redirect_url setelah 3 dtk.
 */
export default function qrisPayPanel(config) {
    return {
        status: config.status,
        reason: config.reason,
        redirectUrl: config.redirectUrl,
        retryUrl: config.retryUrl,
        hasPayForm: config.hasPayForm,
        countdown: '--:--:--',
        redirectIn: REDIRECT_SECONDS,
        poller: null,
        timers: [],

        init() {
            this.startCountdown();
            if (this.status === 'paid') {
                this.celebrate();
                return;
            }
            if (this.status === 'expired') {
                return; // tagihan sudah ditutup, tidak ada yang perlu ditunggu
            }
            this.poller = createPoller(() => this.check(), { interval: 3000, maxInterval: 30000, backoff: true });
            this.poller.start();
        },

        destroy() {
            this.poller?.stop();
            this.timers.forEach(clearInterval);
        },

        statusLabel() {
            return LABELS[this.status] ?? this.status;
        },

        startCountdown() {
            const expires = new Date(config.expiresAt).getTime();
            let id = null;
            const tick = () => {
                const left = Math.max(0, Math.floor((expires - Date.now()) / 1000));
                this.countdown = `${pad(Math.floor(left / 3600))}:${pad(Math.floor((left % 3600) / 60))}:${pad(left % 60)}`;
                if (left === 0) {
                    clearInterval(id);
                    // Waktu habis: tanyakan server sekarang supaya kedaluwarsa langsung tampil
                    if (this.status === 'pending' || this.status === 'rejected') {
                        this.poller?.now();
                    }
                }
            };
            id = setInterval(tick, 1000);
            this.timers.push(id);
            tick();
        },

        async check() {
            const data = await pollFetch(config.statusUrl);

            this.reason = data.alasan_tolak ?? this.reason;
            this.retryUrl = data.tagihan_baru_url ?? this.retryUrl;
            this.redirectUrl = data.redirect_url ?? this.redirectUrl;
            this.status = data.status;

            if (data.status === 'paid') {
                this.poller.stop();
                this.celebrate();
            } else if (data.status === 'expired') {
                this.poller.stop();
            }
        },

        // Overlay sukses (form unggah ikut tersembunyi lewat x-show), lalu pindah halaman
        celebrate() {
            this.redirectIn = REDIRECT_SECONDS;
            this.$nextTick(() => this.$refs.continue?.focus());
            const id = setInterval(() => {
                this.redirectIn = Math.max(0, this.redirectIn - 1);
                if (this.redirectIn === 0) {
                    clearInterval(id);
                    window.location.assign(this.redirectUrl);
                }
            }, 1000);
            this.timers.push(id);
        },
    };
}
