# Pembayaran biaya booking lewat QRIS statis (GoPay Merchant)

`PAYMENT_DRIVER=qris_static` memakai QRIS statis milik merchant GoPay Merchant thriftLO untuk
menagih biaya booking COD (Rp2.000). Tidak ada API dan tidak ada webhook: pembeli mengunggah bukti
bayar, lalu **admin yang memverifikasi** di panel admin.

- **Mode `dynamic`** (default): QR statis dikonversi per booking menjadi QR dinamis dengan nominal
  terkunci (tag 54). Pembeli tinggal pindai dan bayar.
- **Mode `static_unique`**: QR statis asli ditampilkan apa adanya, pembeli mengetik sendiri nominal
  tepat (biaya booking + kode unik). Cadangan kalau aplikasi pembayar menolak QR dinamis.

QR dirender di server sebagai SVG (`bacon/bacon-qr-code`). Tidak ada layanan QR eksternal.

## Variabel env

Semua dibaca lewat `config/payment.php` (`payment.qris_static.*`), bukan `env()` langsung.

| Variabel | Default | Keterangan |
|---|---|---|
| `PAYMENT_DRIVER` | `simulation` | Isi `qris_static`. |
| `QRIS_STATIC_PAYLOAD` | (kosong) | Teks di balik QR statis merchant, diawali `000201`, diakhiri `6304` + 4 hex CRC. **Jangan di-commit, jangan ditempel di chat/log.** |
| `QRIS_STATIC_IMAGE` | (kosong) | Path gambar QR statis asli (PNG/JPG), absolut atau relatif ke folder proyek. Wajib untuk `static_unique`. Simpan di luar `public/`, mis. `storage/app/private/qris-static.png`. |
| `QRIS_MERCHANT_NAME` | `thriftLO` | Nama yang tampil di bawah QR. |
| `QRIS_MODE` | `dynamic` | `dynamic` atau `static_unique`. |
| `QRIS_UNIQUE_CODE` | `true` | Tambah 1–99 rupiah ke nominal supaya tiap pembayaran bisa dicocokkan ke satu booking. Selalu aktif di `static_unique`. |
| `QRIS_EXPIRE_HOURS` | `24` | Batas bayar + unggah bukti. Selama itu barang ditahan untuk pembeli. |

Setelah mengubah `.env` di server: `php artisan config:clear` (atau `config:cache`), lalu cek:

```bash
php artisan thriftlo:payment-check
```

Perintah ini menampilkan mode, status payload (hanya "terisi, N karakter, valid/TIDAK valid"; isinya
tidak pernah dicetak), keberadaan gambar, dan peringatan. Exit code 1 kalau ada masalah.

## Mengambil payload dari GoPay Merchant

1. Buka aplikasi **GoBiz / GoPay Merchant**, menu QRIS, lalu unduh/simpan gambar **QRIS statis** outlet.
2. Baca teks mentah QR itu di komputer sendiri, mis.:
   ```bash
   zbarimg --raw qris-static.png
   ```
   atau aplikasi pemindai QR biasa (bukan aplikasi pembayaran) yang menampilkan teks mentah.
   Jangan memakai situs decoder QR online: payload akan terkirim ke pihak lain.
3. Hasilnya satu baris panjang yang diawali `000201010211...` dan diakhiri `6304XXXX`.
   `010211` = statis (yang dibutuhkan). Kalau `010212`, itu QR dinamis: jangan dipakai.
4. Tempel ke `QRIS_STATIC_PAYLOAD=` di `.env` server (satu baris, tanpa spasi/kutip tambahan).
5. Simpan juga gambar aslinya (untuk mode cadangan) di `storage/app/private/qris-static.png`
   dan isi `QRIS_STATIC_IMAGE=storage/app/private/qris-static.png`.
6. Jalankan `php artisan thriftlo:payment-check` dan pastikan payload **valid**.

## Cara uji (uang sungguhan, nominal kecil)

1. Set `PAYMENT_DRIVER=qris_static`, `QRIS_MODE=dynamic`, isi payload, lalu `php artisan config:clear`.
2. Jalankan migrasi: `php artisan migrate` (membuat tabel `qris_payments`).
3. Login sebagai **akun pembeli lain** (bukan admin), lalu booking COD sebuah barang.
4. Halaman bayar menampilkan QR, total tebal (mis. **Rp2.047** = Rp2.000 + kode unik 47) dan hitung
   mundur. Pindai dengan GoPay/OVO/DANA/m-banking **dari akun lain** (bukan akun merchant sendiri).
   Pastikan nominal di aplikasi pembayar otomatis terisi tepat Rp2.047 dan nama merchant benar.
5. Bayar, lalu unggah tangkapan layar transaksi berhasil (JPG/PNG, maks 2 MB).
6. Login sebagai admin, buka **Panel Admin → Verifikasi QRIS**. Cocokkan nominal tepat dan jam di bukti
   dengan mutasi di aplikasi GoPay Merchant, lalu **Setujui**.
7. Di akun pembeli, booking menjadi "Menunggu COD", token QR COD muncul di Tiket Saya, dan email
   "Pembayaran biaya booking diterima" terkirim (lihat `storage/logs` kalau `MAIL_MAILER=log`).

Uji juga penolakan (isi alasan; pembeli melihat alasannya dan bisa unggah ulang) dan kedaluwarsa
(set `QRIS_EXPIRE_HOURS=1`, jangan bayar, tunggu, lalu `php artisan thriftlo:qris-expire`).

## Pindah mode dynamic → static_unique

Kalau aplikasi pembayar menolak QR dinamis hasil konversi (mis. "QR tidak valid" atau nominal tidak
terkunci), pindah ke mode cadangan:

1. Pastikan gambar QR statis asli ada di server dan `QRIS_STATIC_IMAGE` menunjuk ke sana.
2. Ubah `.env`:
   ```
   QRIS_MODE=static_unique
   QRIS_UNIQUE_CODE=true
   ```
3. `php artisan config:clear`, lalu `php artisan thriftlo:payment-check`.
4. Booking baru menampilkan QR asli + instruksi **"Transfer tepat Rp<total>"**. Kode unik selalu
   aktif di mode ini karena nominal adalah satu-satunya pembeda antar pembayaran.

Pembayaran yang sudah dibuat tetap memakai mode saat dibuat (kolom `qris_payments.mode`).
Untuk kembali, cukup `QRIS_MODE=dynamic` + `config:clear`.

## Alur verifikasi admin

```
booking dibuat ─► pending ─(pembeli unggah bukti)─► submitted ─(admin Setujui)─► paid
                    │                                  │
                    │                                  └─(admin Tolak + alasan)─► rejected ─(unggah ulang)─► submitted
                    │                                                               │
                    └─(lewat expires_at)─► expired ◄──────────(lewat expires_at)────┘
```

- **Setujui** memakai jalur yang sama dengan webhook Midtrans (`Booking::markFeePaid`): booking
  menjadi aktif ("Menunggu COD") dan biaya booking tercatat lunas (`fee_status=paid`). Idempotent:
  klik ganda atau persetujuan kedua tidak memproses ulang dan tidak mengirim email kedua.
- **Tolak** wajib dengan alasan. Pembeli dapat email, melihat alasan di halaman bayar, dan boleh
  unggah ulang selama belum lewat batas. Kalau penolakan terjadi setelah batas, booking langsung dilepas.
- **Kedaluwarsa**: `thriftlo:qris-expire` (dijadwalkan tiap 10 menit) menandai pending/rejected yang
  lewat `expires_at` sebagai `expired` dan melepas barangnya. Pembayaran `paid` tidak disentuh.
  Pembayaran `submitted` juga **tidak** kedaluwarsa otomatis: pembeli sudah mengaku membayar, jadi
  admin yang memutuskan, dan barang tetap ditahan sampai diputuskan.
- Scheduler harus berjalan di server (`php artisan schedule:work`, atau cron `schedule:run` tiap menit).

Yang dicocokkan admin sebelum menyetujui:

1. **Nominal tepat** sama dengan total di panel (termasuk kode unik).
2. Transaksinya benar-benar ada di mutasi GoPay Merchant, dengan waktu sesudah booking dibuat.
3. Satu mutasi hanya untuk satu persetujuan. Kode unik menjamin dua pembayaran aktif tidak pernah
   punya total yang sama (dijaga unique index `qris_payments.active_total`).

Notifikasi email: admin saat ada bukti baru; pembeli saat disetujui/ditolak. Kegagalan kirim email
dicatat di log tanpa isi pesan dan tidak membatalkan persetujuan/penolakan.

## Langganan penjual

Langganan penjual (`thriftlo.subscription.price` per `thriftlo.subscription.days` hari) memakai alur
yang sama. Tombol **Bayar / Perpanjang** di `/seller/langganan` hanya membuat tagihan pending
(`subscription_payments.status = pending`) lalu membuka halaman bayar: QR, total + kode unik, hitung
mundur, unggah bukti. **Masa aktif tidak berubah** sampai tagihan lunas.

- Lunas hanya lewat `SubscriptionPayment::markPaid()`: dipanggil saat admin menyetujui di
  **Verifikasi QRIS** (tagihan berlabel "Langganan penjual"), atau oleh webhook settlement kalau
  `PAYMENT_DRIVER=midtrans`.
- Masih aktif: +30 hari dari tanggal berakhir saat ini. Sudah habis: +30 hari dari saat disetujui.
  Persetujuan atau webhook ganda tidak menambah dua kali.
- Kalau masih ada tagihan pending yang belum kedaluwarsa, tombol membuka tagihan itu, bukan membuat baru.
- Tidak ada lagi mode simulasi (`SUBSCRIPTION_SIMULATION` dihapus). Dengan `PAYMENT_DRIVER=simulation`
  langganan tidak bisa dibeli.

## Pesanan Kirim (escrow)

Checkout pesanan Kirim (kurir biasa atau kurir instan dalam kota) juga memakai alur ini. Pesanan
**tidak lagi langsung "dibayar"** saat dibuat:

```
checkout ─► Menunggu Pembayaran ─(bukti + admin Setujui)─► Menunggu Dikirim (= dibayar, escrow mulai)
              │  barang ditahan (Booked)                      ─► Sudah Dikirim ─► Selesai (dana cair)
              └─(kedaluwarsa / ditolak setelah batas)─► Dibatalkan, barang Available lagi
```

- Nominal tagihan = harga barang + ongkir + kode unik (kalau aktif). Halaman bayar: `/order/{id}/bayar`.
- Penjual tidak melihat form "Tandai Sudah Dikirim" dan server menolak `order.ship` sampai pesanan dibayar.
- **Setujui** di Verifikasi QRIS (label "Pesanan Kirim") memanggil `Order::markPaid()`: status menjadi
  Menunggu Dikirim dan `orders.paid_at` terisi. Idempotent. Setelah itu escrow berjalan seperti biasa,
  termasuk auto-release `thriftlo.escrow.auto_release_days` hari setelah dikirim.
- `thriftlo:qris-expire` membatalkan pesanan pending/ditolak yang lewat batas dan melepas barangnya.
  Pesanan yang buktinya sedang diverifikasi tidak kedaluwarsa otomatis.
- Kartu pesanan di Tiket Saya menampilkan status pembayaran (menunggu pembayaran, menunggu verifikasi,
  ditolak + alasan, kedaluwarsa) dan tombol **Bayar sekarang** yang membuka tagihan yang sama.
- Hanya `PAYMENT_DRIVER=qris_static` yang bisa menagih pesanan Kirim. Dengan `simulation` atau `midtrans`
  checkout Kirim ditolak ("Pembayaran pesanan Kirim belum tersedia"); tidak ada jalan pesanan dibayar
  tanpa pembayaran.
- Pesanan lama (dibuat sebelum alur ini, `paid_at` kosong) tidak diubah dan tetap dianggap dibayar.
  Migrasi `2026_12_09_000002` hanya menambah `orders.paid_at` dan `qris_payments.order_id`, dan bisa
  di-rollback.

## Keamanan

- Bukti bayar disimpan di disk privat (`storage/app/private/qris-proofs`) dan hanya bisa dibuka lewat
  rute yang dicek policy: pembeli pemiliknya dan admin. Pengguna lain mendapat 403.
- Unggah bukti dibatasi 5 kali per menit per akun.
- Payload QRIS tidak disimpan di database (QR dirender ulang dari config) dan tidak pernah ditulis ke
  log; pesan error validasi payload tidak memuat isinya.
