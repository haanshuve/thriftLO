<?php

return [

    /*
    | Cara membayar biaya booking COD.
    | simulation:  QRIS contoh + tombol "Saya sudah bayar", tanpa uang sungguhan (default, aman untuk demo).
    | midtrans:    QRIS sungguhan lewat Midtrans Core API, lunas setelah webhook settlement.
    | qris_static: QRIS statis merchant (GoPay Merchant) dikonversi per booking menjadi QRIS dinamis.
    |              Tidak ada notifikasi otomatis: pembeli mengunggah bukti, admin memverifikasi.
    |              Panduan: docs/QRIS_STATIC.md.
    | Langganan penjual dan escrow belum memakai pengaturan ini.
    */
    'driver' => env('PAYMENT_DRIVER', 'simulation'),

    /*
    | PAYMENT_DRIVER=qris_static. Payload QRIS adalah teks di balik QR statis merchant (diawali 000201).
    | Jangan pernah dicetak ke log atau di-commit; isi hanya lewat env.
    | mode:
    |   dynamic       QR dinamis hasil konversi payload statis, nominal terkunci (default).
    |   static_unique QR statis asli (image) + instruksi transfer nominal tepat. Kode unik selalu aktif
    |                 di mode ini, karena hanya nominal itu yang membedakan pembayaran antar booking.
    | image: path gambar QR statis asli, absolut atau relatif ke folder proyek (mis. storage/app/private/qris-static.png).
    | unique_code: tambah 1-99 rupiah ke nominal supaya mutasi mudah dicocokkan ke booking.
    | expire_hours: batas bayar + unggah bukti; selama itu barang ditahan untuk pembeli.
    */
    'qris_static' => [
        'payload'       => env('QRIS_STATIC_PAYLOAD'),
        'image'         => env('QRIS_STATIC_IMAGE'),
        'merchant_name' => env('QRIS_MERCHANT_NAME', 'thriftLO'),
        'mode'          => env('QRIS_MODE', 'dynamic'),
        'unique_code'   => (bool) env('QRIS_UNIQUE_CODE', true),
        'expire_hours'  => (int) env('QRIS_EXPIRE_HOURS', 24),

        // Bukti bayar: disk privat (storage/app/private), tidak pernah lewat /storage publik
        'proof_disk'      => 'local',
        'proof_directory' => 'qris-proofs',
        'proof_max_kb'    => 2048,
    ],

];
