# Integrasi Midtrans (sandbox → production)

Pembayaran thriftLO berjalan dalam dua mode:

| Mode | `PAYMENT_DRIVER` | Uang sungguhan? | Keterangan |
|---|---|---|---|
| **Simulasi** (default) | `simulation` | Tidak | QRIS contoh + tombol "Saya sudah bayar". Aman untuk demo dan pengembangan. |
| **Midtrans** | `midtrans` | Sandbox: tidak. Production: ya | QRIS asli lewat Midtrans Core API. Lunas setelah webhook `settlement` diterima. |

Default selalu `simulation`. Kalau `PAYMENT_DRIVER` tidak diisi, aplikasi tidak pernah memanggil Midtrans.

---

## 1. Apa yang dibayar lewat Midtrans, apa yang masih simulasi

| Pembayaran | Lewat Midtrans saat `PAYMENT_DRIVER=midtrans`? | Catatan |
|---|---|---|
| **Biaya booking COD** (`config/thriftlo.php` → `booking.fee`, saat ini Rp2.000) | **Ya** | QRIS dibuat lewat Core API, berlaku `MIDTRANS_EXPIRY_MINUTES` menit. Barang ditahan selama itu. |
| **Langganan penjual** (`thriftlo.subscription.price`, saat ini Rp5.000/30 hari) | **Ya** | Tombol Bayar/Perpanjang membuat tagihan QRIS (order_id `TL-SUB-...`); masa aktif bertambah hanya setelah webhook settlement. Tidak ada simulasi lagi: dengan `PAYMENT_DRIVER=simulation` langganan tidak bisa dibeli. |
| **Escrow pesanan Kirim** | **Belum (Midtrans)** | Pesanan Kirim dibayar lewat `PAYMENT_DRIVER=qris_static` (bukti + verifikasi admin, lihat `docs/QRIS_STATIC.md`); dengan driver lain checkout Kirim ditolak. Pencairan ke penjual hanya pencatatan status; tidak ada payout sungguhan. |

Kode terkait:

- `config/payment.php` – memilih driver (`simulation`/`midtrans`).
- `config/midtrans.php` – kunci, mode, acquirer QRIS, masa berlaku QR, timeout.
- `app/Providers/AppServiceProvider.php` – memilih `SimulationGateway` atau `MidtransGateway` untuk `BookingFeeGateway`.
- `app/Payments/MidtransGateway.php` – membuat charge QRIS (Core API).
- `app/Payments/MidtransSignature.php` – verifikasi `signature_key`.
- `app/Http/Controllers/MidtransNotificationController.php` – webhook notifikasi.
- `app/Http/Controllers/BookingPaymentController.php` + `resources/views/booking-pay.blade.php` – halaman bayar QRIS dan cek status.
- `app/Console/Commands/PaymentCheck.php` – `php artisan thriftlo:payment-check`.

---

## 2. Variabel `.env`

Isi nilainya hanya di `.env` server, **jangan pernah di-commit**.

| Variabel | Wajib untuk Midtrans? | Isi |
|---|---|---|
| `PAYMENT_DRIVER` | Ya | `simulation` (default) atau `midtrans` |
| `MIDTRANS_SERVER_KEY` | Ya | Server key dari dashboard Midtrans. Kunci sandbox lama berawalan `SB-Mid-server-`; akun yang lebih baru bisa mendapat kunci sandbox tanpa awalan `SB-`, jadi mode ditentukan `MIDTRANS_IS_PRODUCTION`, bukan awalan kunci |
| `MIDTRANS_SIGNATURE_KEY` | Ya (sangat disarankan) | **Signature Secret Key** untuk memverifikasi webhook. Kalau kosong, webhook memakai `MIDTRANS_SERVER_KEY` (cara lama), yang langsung gagal begitu kedua kunci berbeda |
| `MIDTRANS_CLIENT_KEY` | Tidak | Client key. Saat ini tidak dipakai (QRIS Core API cukup server key), boleh diisi untuk kebutuhan nanti |
| `MIDTRANS_IS_PRODUCTION` | Ya | `false` untuk sandbox, `true` untuk production |
| `MIDTRANS_QRIS_ACQUIRER` | Tidak | `gopay` (default) atau `airpay shopee` |
| `MIDTRANS_EXPIRY_MINUTES` | Tidak | Masa berlaku QR dalam menit, default `15` |
| `APP_URL` | Ya | Harus `https://thriftlo.my.id` di server, karena dipakai untuk URL webhook |

### Dua kunci: Server Key dan Signature Secret Key

| Kunci | Dipakai untuk | Di thriftLO |
|---|---|---|
| **Server Key** | Memanggil API Midtrans (membuat charge QRIS, cek status transaksi) | `MIDTRANS_SERVER_KEY` |
| **Signature Secret Key** | Menghitung `signature_key` di setiap notifikasi (webhook) | `MIDTRANS_SIGNATURE_KEY` |

- Keduanya diambil dari dashboard Midtrans: **Settings → Access Keys**.
- Sejak 28 Oktober 2026 Midtrans menandatangani notifikasi dengan Signature Secret Key, bukan Server Key. Keduanya bernilai sama sampai salah satunya diganti (generate Server Key baru atau regenerate Signature Secret Key). Setelah itu, webhook yang masih memakai Server Key akan menolak semua notifikasi, sehingga pembayaran tidak pernah tercatat lunas.
- **Sandbox dan Production punya kunci sendiri-sendiri** (Server Key, Client Key, dan Signature Secret Key masing-masing). Ambil dari dashboard environment yang sesuai; jangan mencampur kunci sandbox dengan production.

---

## 3. URL notifikasi (webhook)

Isi di dashboard Midtrans: **Settings → Payment → Notification URL**

```
https://thriftlo.my.id/payments/midtrans/notification
```

- Route: `POST /payments/midtrans/notification` (nama route `payments.midtrans.notification`, lihat `routes/web.php`).
- Dikecualikan dari CSRF (`bootstrap/app.php`), dibatasi 120 permintaan/menit.
- Alamatnya sama untuk sandbox dan production (masing-masing diisi di dashboard sandbox/production).
- Cek URL yang diharapkan aplikasi kapan saja dengan `php artisan thriftlo:payment-check`.

### Keamanan webhook

- **Signature:** setiap notifikasi diverifikasi `signature_key = SHA512(order_id + status_code + gross_amount + Signature Secret Key)` dengan perbandingan waktu-konstan (`hash_equals`). Kuncinya `MIDTRANS_SIGNATURE_KEY`, atau `MIDTRANS_SERVER_KEY` kalau yang pertama kosong. Signature salah atau kedua kunci kosong → `403`.
- **Nominal & status:** `gross_amount` harus sama dengan biaya booking; `settlement`/`capture` harus ber-`status_code` 200. Kalau tidak → `422`.
- **Idempotent:** baris booking dikunci dan status awal dicek ulang, jadi notifikasi ganda atau yang datang tidak berurutan tidak memproses dua kali (lunas tetap lunas; `expire` yang datang belakangan tidak membatalkan pembayaran).
- **Respons tanpa detail:** isi respons selalu generik (`{"status":"ok"}`, `{"message":"Forbidden"}`, `{"message":"Unprocessable"}`). Alasan penolakan dan hasil proses hanya dicatat di log (`storage/logs/laravel.log`).
- Order yang tidak dikenal (mis. tombol *test notification* di dashboard) dijawab `200` dan diabaikan.

---

## 4. Mengaktifkan Midtrans sandbox

1. Daftar/masuk ke dashboard Midtrans, pilih environment **Sandbox**.
2. Ambil Server Key dan Signature Secret Key (dan client key kalau perlu) dari **Settings → Access Keys** di dashboard **Sandbox**.
3. Di `.env` server:
   ```
   PAYMENT_DRIVER=midtrans
   MIDTRANS_SERVER_KEY=<server key sandbox>
   MIDTRANS_SIGNATURE_KEY=<signature secret key sandbox>
   MIDTRANS_IS_PRODUCTION=false
   ```
4. Isi **Notification URL** (bagian 3) di dashboard sandbox.
5. Muat ulang konfigurasi:
   ```
   php artisan config:clear
   php artisan config:cache   # kalau server memakai cache config
   ```
6. Periksa:
   ```
   php artisan thriftlo:payment-check
   ```
   Harus tanpa `PERINGATAN`. Kunci hanya ditampilkan 4 karakter awal (Signature Secret Key juga panjangnya, untuk dicocokkan dengan dashboard). Ada peringatan kalau `MIDTRANS_SIGNATURE_KEY` kosong atau sama dengan server key. Exit code `1` kalau ada peringatan.
7. Pastikan scheduler berjalan (`* * * * * php artisan schedule:run`). `thriftlo:release-expired-payments` tiap menit melepas booking yang QR-nya kedaluwarsa kalau webhook `expire` tidak sampai.

### Uji sandbox

1. Masuk sebagai pembeli, buka barang penjual Batam, pilih **Booking COD**, isi jadwal/lokasi, lanjut bayar.
2. Halaman bayar menampilkan QRIS dan kotak **"Cara bayar di sandbox"**:
   - tekan **Salin alamat QR**,
   - tekan **Buka simulator Midtrans** (`https://simulator.sandbox.midtrans.com/v2/qris/index`), tempel alamatnya, bayar.
3. Kembali ke halaman bayar: status berubah otomatis setelah webhook diterima, dan booking masuk **Tiket Saya**.
4. Cek di dashboard Midtrans (**Transactions**) bahwa notifikasi terkirim dengan respons `200`.
5. Uji juga: biarkan QR kedaluwarsa (`MIDTRANS_EXPIRY_MINUTES`), barang harus kembali tersedia.
6. Kalau status tidak berubah: periksa `storage/logs/laravel.log`. Kalau tertulis "signature tidak valid", hampir pasti `MIDTRANS_SIGNATURE_KEY` salah atau kosong. Pastikan juga `APP_URL` https dan Notification URL sudah benar.
   - **Sementara** (TODO `midtrans-signature-debug`), setiap penolakan juga mencatat "Diagnostik signature Midtrans (sementara)". Isinya order_id, status_code, gross_amount dengan tipe datanya, nama field payload, 10 karakter awal signature yang diterima, serta 10 karakter awal signature yang diharapkan bila dihitung dengan `MIDTRANS_SIGNATURE_KEY` dan dengan `MIDTRANS_SERVER_KEY`. Panjang kedua kunci dan tanda spasi/kutip di tepinya juga ikut tercatat, tapi kunci dan hash penuh tidak pernah. Cara membacanya:
     - Awalan yang diterima sama dengan `expected_prefix_with_server_key`: Midtrans masih menandatangani dengan Server Key, jadi kosongkan `MIDTRANS_SIGNATURE_KEY`.
     - `edge_whitespace_or_quote: true`: ada spasi/kutip yang ikut tersalin ke `.env`.
     - Panjang kunci tidak sama dengan di dashboard: kunci terpotong atau salah salin.
     - Tidak cocok dengan keduanya: kunci salah environment (sandbox/production), atau `config:cache` belum diperbarui.

### Pindah ke production

Ganti `MIDTRANS_SERVER_KEY` dan `MIDTRANS_SIGNATURE_KEY` ke kunci dari dashboard **production** (bukan kunci sandbox), `MIDTRANS_IS_PRODUCTION=true`, isi Notification URL di dashboard **production**, lalu jalankan `php artisan thriftlo:payment-check`. Perintah ini memberi peringatan kalau `APP_ENV=production` masih memakai mode sandbox (`MIDTRANS_IS_PRODUCTION=false`) atau kunci berawalan `SB-`, dan kalau `MIDTRANS_IS_PRODUCTION=true` tapi kuncinya berawalan `SB-`. Kunci tanpa awalan `SB-` tidak bisa dipastikan sandbox atau production dari bentuknya, jadi pastikan sendiri kunci diambil dari dashboard environment yang benar.

---

## 5. Kembali ke mode simulasi

```
PAYMENT_DRIVER=simulation
```

lalu `php artisan config:clear` (dan `config:cache` kalau dipakai). Kunci Midtrans (termasuk `MIDTRANS_SIGNATURE_KEY`) boleh tetap di `.env`; tidak dipakai selama driver `simulation`. Booking yang sedang menunggu pembayaran Midtrans tetap bisa lunas lewat webhook, atau dilepas otomatis saat kedaluwarsa.

---

## 6. Test

Test tidak pernah memanggil API Midtrans sungguhan: `phpunit.xml` memaksa `PAYMENT_DRIVER=simulation` serta `MIDTRANS_SERVER_KEY` dan `MIDTRANS_SIGNATURE_KEY` kosong, gateway diganti fake di `tests/Feature/MidtransCheckoutTest.php`, dan webhook diuji dengan payload sintetis bertanda tangan kunci palsu (`tests/Feature/MidtransNotificationTest.php`). Command diuji di `tests/Feature/PaymentCheckCommandTest.php`.
