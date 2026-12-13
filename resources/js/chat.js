import { createPoller, pollFetch } from './poller';

const NEAR_BOTTOM_PX = 120;

const pad = (n) => String(n).padStart(2, '0');
const clockNow = () => {
    const d = new Date();
    return `${pad(d.getHours())}:${pad(d.getMinutes())}`;
};
const newClientId = () => (window.crypto?.randomUUID
    ? window.crypto.randomUUID()
    : `c${Date.now().toString(36)}${Math.random().toString(36).slice(2, 10)}`);
const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/**
 * Ruang percakapan. Pesan lama dirender server; yang baru (polling tiap 3 dtk) dan yang sedang
 * dikirim ditambahkan ke `items` tanpa merender ulang yang lain. Kunci item: id pesan dari server,
 * atau client id untuk pesan optimistik (tetap dipakai setelah dikonfirmasi supaya DOM tidak diganti).
 */
export function chatRoom(config) {
    return {
        items: [],
        ids: new Set(),
        lastId: config.lastId,
        lastDay: config.lastDay,
        lastProductId: config.lastProductId,
        readUpTo: 0,
        newCount: 0,
        hasMessages: config.hasMessages,
        poller: null,

        init() {
            this.scrollToBottom();
            this.poller = createPoller(() => this.fetchNew(), { interval: 3000, maxInterval: 30000, backoff: true });
            this.poller.start();
        },

        destroy() {
            this.poller?.stop();
        },

        nearBottom() {
            const el = this.$refs.scroll;
            return el.scrollHeight - el.scrollTop - el.clientHeight < NEAR_BOTTOM_PX;
        },

        scrollToBottom() {
            const el = this.$refs.scroll;
            el.scrollTop = el.scrollHeight;
            this.newCount = 0;
        },

        onScroll() {
            if (this.newCount > 0 && this.nearBottom()) {
                this.newCount = 0;
            }
        },

        // Ambil semua pesan setelah lastId; server membatasi 50 per panggilan, sisanya diambil lanjut
        async fetchNew() {
            let more = true;
            while (more) {
                const data = await pollFetch(`${config.pollUrl}?after=${this.lastId}`);
                this.markReadUpTo(data.dibaca_sampai);
                await this.append(data.pesan);
                more = data.ada_lagi && data.pesan.length > 0;
            }
        },

        async append(list) {
            if (!list.length) {
                return;
            }
            const stick = this.nearBottom();
            let incoming = 0;

            for (const m of list) {
                this.lastId = Math.max(this.lastId, m.id);
                if (this.ids.has(m.id)) {
                    continue; // sudah ditampilkan (mis. pesan sendiri yang sudah dikonfirmasi)
                }
                // Pesan sendiri yang tiba lewat polling sebelum respons kirim selesai
                const pending = m.client_id ? this.items.find((i) => i.clientId === m.client_id) : null;
                if (pending) {
                    this.settle(pending, m);
                    continue;
                }
                this.insertConfirmed(this.fromServer(m));
                if (!m.milik_saya) {
                    incoming++;
                }
            }

            this.hasMessages = true;
            await this.$nextTick();
            if (stick) {
                this.scrollToBottom();
            } else if (incoming) {
                this.newCount += incoming; // sedang membaca ke atas: jangan geser layar
            }
            if (incoming) {
                // Server baru saja menandai pesan ini dibaca: perbarui lencana navbar
                window.Alpine?.store('chatUnread')?.refresh().catch(() => {});
            }
        },

        fromServer(m) {
            return {
                key: `m${m.id}`,
                id: m.id,
                clientId: m.client_id,
                mine: m.milik_saya,
                text: m.isi,
                time: m.jam,
                read: m.sudah_dibaca,
                status: 'sent',
                error: null,
                retryable: false,
                ...this.separators(m),
            };
        },

        // Pemisah hari dan label produk, dihitung terhadap pesan terkonfirmasi sebelumnya
        separators(m) {
            const showDay = m.tanggal !== this.lastDay;
            const showProduct = Boolean(m.produk) && m.produk_id !== this.lastProductId;
            this.lastDay = m.tanggal;
            if (m.produk_id) {
                this.lastProductId = m.produk_id;
            }
            return { showDay, dayLabel: m.label_hari, showProduct, product: m.produk };
        },

        // Pesan terkonfirmasi disisipkan sebelum pesan yang masih dikirim/gagal, supaya urutan tetap rapi
        insertConfirmed(item) {
            const firstPending = this.items.findIndex((i) => i.status !== 'sent');
            if (firstPending === -1) {
                this.items.push(item);
            } else {
                this.items.splice(firstPending, 0, item);
            }
            this.ids.add(item.id);
        },

        // Ganti pesan optimistik dengan data server, tanpa mengganti kuncinya (elemen DOM dipertahankan)
        settle(item, m) {
            const index = this.items.indexOf(item);
            const { key, ...data } = this.fromServer(m);
            Object.assign(item, data);
            this.ids.add(m.id);
            // Pindahkan ke posisi terkonfirmasi terakhir kalau ada pesan pending di depannya
            const firstPending = this.items.findIndex((i) => i.status !== 'sent');
            if (firstPending !== -1 && firstPending < index) {
                this.items.splice(index, 1);
                this.items.splice(firstPending, 0, item);
            }
        },

        markReadUpTo(upTo) {
            if (!upTo || upTo <= this.readUpTo) {
                return;
            }
            this.readUpTo = upTo;
            this.items.forEach((i) => {
                if (i.mine && i.id && i.id <= upTo) {
                    i.read = true;
                }
            });
            this.$refs.scroll.querySelectorAll('[data-receipt-id]').forEach((el) => {
                if (Number(el.dataset.receiptId) <= upTo && el.textContent.trim() !== '✓✓') {
                    el.textContent = '✓✓';
                    el.setAttribute('aria-label', 'Sudah dibaca');
                }
            });
        },

        // Kirim tanpa reload: tampil langsung (optimistic), lalu diganti data server
        async send() {
            const input = this.$refs.input;
            const text = input.value.trim();
            if (!text) {
                return;
            }
            const clientId = newClientId();
            this.items.push({
                key: `c${clientId}`,
                id: null,
                clientId,
                mine: true,
                text,
                time: clockNow(),
                read: false,
                status: 'sending',
                error: null,
                retryable: false,
                showDay: false,
                dayLabel: '',
                showProduct: false,
                product: null,
            });
            const item = this.items[this.items.length - 1]; // proxy reaktif
            this.hasMessages = true;
            input.value = '';
            await this.$nextTick();
            this.scrollToBottom();
            await this.deliver(item);
        },

        async deliver(item) {
            item.status = 'sending';
            item.error = null;

            let res;
            try {
                res = await fetch(config.sendUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        receiver_id: config.receiverId,
                        product_id: config.productId,
                        message: item.text,
                        client_id: item.clientId, // kirim ulang dengan id sama tidak membuat pesan ganda
                    }),
                });
            } catch {
                return this.fail(item, 'Gagal terkirim. Periksa koneksi internetmu.', true);
            }

            if (res.status === 422) {
                const data = await res.json().catch(() => ({}));
                const reason = data.errors?.message?.[0] ?? data.message ?? 'Pesan ditolak.';
                return this.fail(item, reason, false);
            }
            if (res.status === 419) {
                return this.fail(item, 'Sesi kedaluwarsa. Muat ulang halaman, lalu kirim lagi.', false);
            }
            if (!res.ok || res.redirected) {
                return this.fail(item, 'Gagal terkirim. Coba lagi sebentar.', true);
            }

            const data = await res.json().catch(() => null);
            if (!data?.pesan) {
                return this.fail(item, 'Gagal terkirim. Coba lagi sebentar.', true);
            }
            if (this.ids.has(data.pesan.id) && item.id !== data.pesan.id) {
                // Sudah tampil lewat polling sebagai item lain: buang yang optimistik
                this.discard(item);
                return;
            }
            if (item.status !== 'sent') {
                this.settle(item, data.pesan);
            }
        },

        fail(item, message, retryable) {
            item.status = 'failed';
            item.error = message;
            item.retryable = retryable;
        },

        discard(item) {
            const index = this.items.indexOf(item);
            if (index !== -1) {
                this.items.splice(index, 1);
            }
        },
    };
}

// Daftar percakapan: HTML parsial dari server tiap 10 dtk, diganti hanya kalau isinya berubah
export function chatList(url) {
    return {
        lastHtml: null,
        poller: null,

        init() {
            this.poller = createPoller(async () => {
                const html = await pollFetch(url, 'text/html');
                if (html !== this.lastHtml) {
                    this.lastHtml = html;
                    this.$el.innerHTML = html;
                }
            }, { interval: 10000 });
            this.poller.start();
        },

        destroy() {
            this.poller?.stop();
        },
    };
}

// Lencana pesan belum dibaca di navbar (semua halaman berlayout market), cek tiap 15 dtk
export function registerChatUnread(Alpine) {
    const meta = document.querySelector('meta[name="chat-unread-url"]');

    Alpine.store('chatUnread', {
        count: meta ? Number(meta.dataset.count) || 0 : 0,
        label() {
            return this.count > 99 ? '99+' : String(this.count);
        },
        async refresh() {
            if (!meta) {
                return;
            }
            const data = await pollFetch(meta.content);
            this.count = Number(data.count) || 0;
        },
    });

    if (meta) {
        const store = Alpine.store('chatUnread');
        createPoller(() => store.refresh(), { interval: 15000 }).start();
    }
}
