<?php

return [

    // Kategori produk dikelola admin di tabel `categories` (App\Models\Category).

    /*
    | Grade kondisi barang. Teks dalam kurung ditampilkan sebagai badge di kartu produk.
    */
    'grades' => [
        'Grade A (Like New)',
        'Grade B (Minus Pemakaian)',
        'Grade C (Need Repair)',
    ],

    /*
    | Pilihan lokasi lapak di Batam (dropdown registrasi & profil penjual). Semua pilihan
    | ini boleh COD; opsi "Luar Batam" ditambahkan di akhir oleh App\Support\SellerLocation.
    | "Batam lainnya" untuk kawasan Batam yang tidak ada di daftar.
    */
    'batam_areas' => [
        'Batam Center',
        'Batam Kota',
        'Nagoya',
        'Jodoh',
        'Lubuk Baja',
        'Baloi',
        'Batu Ampar',
        'Bengkong',
        'Botania',
        'Sei Panas',
        'Sekupang',
        'Tiban',
        'Batu Aji',
        'Sagulung',
        'Tanjung Uncang',
        'Mukakuning',
        'Sei Beduk',
        'Tanjung Piayu',
        'Nongsa',
        'Belakang Padang',
        'Batam lainnya',
    ],

    /*
    | Langganan penjual. Tanpa langganan, penjual hanya bisa menayangkan sejumlah
    | free_product_limit produk aktif (Available + Booked).
    | price/days: satu tagihan langganan. Dibayar lewat PAYMENT_DRIVER (qris_static atau midtrans);
    | masa aktif bertambah hanya setelah tagihan lunas (persetujuan admin atau webhook). Tidak ada
    | mode simulasi: dengan PAYMENT_DRIVER=simulation langganan tidak bisa dibeli.
    */
    'subscription' => [
        'free_product_limit' => 5,
        'price'              => 5000,
        'days'               => 30,
    ],

    /*
    | Escrow pesanan Kirim. Dana pembeli ditahan sampai pembeli konfirmasi barang diterima,
    | atau otomatis cair auto_release_days hari setelah penjual menandai dikirim (orders.dikirim_at).
    | platform_fee: komisi tetap per transaksi Kirim, dipotong dari dana yang cair ke
    | penjual (tidak ditambahkan ke tagihan pembeli).
    */
    'escrow' => [
        'auto_release_days' => 3,
        'platform_fee'      => 3000,
    ],

    /*
    | Ekspedisi yang bisa dipilih penjual saat menandai pesanan Kirim dikirim (kunci disimpan di
    | orders.kurir). tracking_url: halaman lacak resmi kurir, cukup tautan tanpa API. Pembeli
    | menyalin nomor resi lalu menempelkannya di sana. null = tidak ada halaman umum.
    */
    'kurir' => [
        'jne'      => ['label' => 'JNE', 'tracking_url' => 'https://www.jne.co.id/tracking-package'],
        'jnt'      => ['label' => 'J&T', 'tracking_url' => 'https://jet.co.id/track'],
        'sicepat'  => ['label' => 'SiCepat', 'tracking_url' => 'https://www.sicepat.com/checkAwb'],
        'anteraja' => ['label' => 'AnterAja', 'tracking_url' => 'https://anteraja.id/tracking'],
        'pos'      => ['label' => 'Pos Indonesia', 'tracking_url' => 'https://www.posindonesia.co.id/id/tracking'],
        'lainnya'  => ['label' => 'Lainnya', 'tracking_url' => null],
        // Hanya untuk penjual Batam ke tujuan "Dalam Batam" (orders.tujuan_batam). Resi tidak wajib; penjual boleh mengisi tautan
        // lacak dari aplikasi (lihat kurir_instan). Nomor telepon driver sengaja tidak disimpan.
        'instan'   => ['label' => 'Kurir instan (dalam kota)', 'tracking_url' => null],
    ],

    /*
    | Kecamatan di Kota Batam untuk pilihan "Tujuan pengiriman: Dalam Batam" saat checkout Kirim
    | (orders.kecamatan). Kurir instan hanya tersedia untuk penjual Batam ke tujuan Dalam Batam.
    */
    'kecamatan_batam' => [
        'batam_kota'      => 'Batam Kota',
        'batu_aji'        => 'Batu Aji',
        'batu_ampar'      => 'Batu Ampar',
        'belakang_padang' => 'Belakang Padang',
        'bengkong'        => 'Bengkong',
        'bulang'          => 'Bulang',
        'galang'          => 'Galang',
        'lubuk_baja'      => 'Lubuk Baja',
        'nongsa'          => 'Nongsa',
        'sagulung'        => 'Sagulung',
        'sei_beduk'       => 'Sei Beduk',
        'sekupang'        => 'Sekupang',
    ],

    // Layanan kurir instan (orders.layanan_instan), wajib dipilih kalau kurir = instan
    'kurir_instan' => [
        'gosend'   => 'GoSend',
        'grab'     => 'Grab Express',
        'lalamove' => 'Lalamove',
        'maxim'    => 'Maxim',
        'lainnya'  => 'Lainnya',
    ],

    /*
    | Video Proof: video singkat kondisi asli barang, wajib untuk setiap barang baru.
    | Batas upload PHP (upload_max_filesize & post_max_size) harus di atas max_mb
    | + foto produk (5MB), kalau tidak file ditolak server sebelum sampai validasi.
    */
    /*
    | Booking COD. fee: biaya booking yang dibayar pembeli lewat QRIS sebagai komitmen
    | (simulasi atau Midtrans, lihat config/payment.php). Setelah lunas selalu menjadi milik
    | platform dan tidak pernah dikembalikan, siapa pun yang membatalkan.
    */
    'booking' => [
        'fee' => 2000,
    ],

    'video_proof' => [
        'max_mb' => 50,
    ],

    /*
    | Titik COD penjual (pin peta Leaflet + OpenStreetMap, tanpa API key).
    | address_max: batas karakter patokan alamat, dipakai di maxlength form dan validasi server.
    | center/zoom: posisi awal peta sebelum penjual memasang pin (sekitar Batam Centre).
    | areas: wilayah yang boleh dipasangi pin (kotak lat/lng, batas ikut diterima). Titik COD
    | harus masuk salah satu kotak. Dibuat dua kotak, bukan satu kotak 0.95-1.30 / 103.85-104.25,
    | supaya selatan Singapura (lat > 1.215) dan Tanjung Uban, Bintan (lng > 104.20) tidak ikut,
    | sementara Rempang-Galang (masih Kota Batam, tersambung jembatan Barelang) tetap tercakup.
    | Batasnya perkiraan; cek ulang di peta kalau ada titik sah yang tertolak.
    | Aturan keadilan titik ketemuan (jarak garis lurus/Haversine, dibandingkan setelah dibulatkan 1 desimal):
    | max_each_km: jarak maksimal titik ketemuan ke penjual (lokasi acuan) dan ke pembeli, masing-masing.
    |   Pihak yang lokasinya tidak diketahui dilewati. Kalau jarak langsung pembeli-penjual lebih dari
    |   2 x max_each_km, COD ditolak dan pembeli diarahkan ke pengiriman.
    | suggestion_limit: jumlah saran tempat (dari cod_spots) yang ditampilkan di popup.
    | midpoint_snap_km: tombol "Titik tengah" menggeser hasilnya ke tempat cod_spots terdekat dalam radius ini.
    | meeting_note_max: batas keterangan tempat ketemuan di popup booking (per karakter).
    | fairness_warning_km: selisih jarak penjual vs pembeli yang memunculkan peringatan kuning.
    */
    'cod_point' => [
        'max_each_km'         => 6,
        'suggestion_limit'    => 3,
        'midpoint_snap_km'    => 1,
        'meeting_note_max'    => 60,
        'fairness_warning_km' => 2,
        'address_max' => 150,
        'center'      => ['lat' => 1.1301, 'lng' => 104.0529],
        'zoom'        => 12,
        'areas'       => [
            ['label' => 'Pulau Batam & Belakang Padang', 'lat' => [0.95, 1.215], 'lng' => [103.85, 104.20]],
            ['label' => 'Rempang & Galang',              'lat' => [0.65, 0.95],  'lng' => [103.95, 104.30]],
        ],
    ],

    /*
    | Tempat COD populer di Batam: tempat umum, ramai, dan mudah dicari, dipakai sebagai saran titik
    | ketemuan di popup booking (App\Support\CodSpots). Nama maksimal 60 karakter karena otomatis
    | menjadi keterangan tempat.
    |
    | VERIFIKASI: semua koordinat di bawah adalah PERKIRAAN (akurasi kira-kira beberapa ratus meter),
    | belum diukur langsung. Cek tiap titik di openstreetmap.org atau Google Maps (klik kanan pada
    | pintu masuk/area parkir utama, salin lat,lng) sebelum dipakai di produksi.
    */
    'cod_spots' => [
        // Batam Centre / Batam Kota
        ['name' => 'Mega Mall Batam Centre',     'lat' => 1.1290, 'lng' => 104.0530], // VERIFIKASI
        ['name' => 'Kepri Mall',                 'lat' => 1.1185, 'lng' => 104.0445], // VERIFIKASI
        ['name' => 'Pasar Botania',              'lat' => 1.1180, 'lng' => 104.0590], // VERIFIKASI
        ['name' => 'Ocarina Batam Centre',       'lat' => 1.1430, 'lng' => 104.0620], // VERIFIKASI
        // Nagoya / Lubuk Baja / Baloi
        ['name' => 'Nagoya Hill Shopping Mall',  'lat' => 1.1465, 'lng' => 104.0112], // VERIFIKASI
        ['name' => 'Grand Batam Mall',           'lat' => 1.1395, 'lng' => 104.0128], // VERIFIKASI
        ['name' => 'BCS Mall',                   'lat' => 1.1356, 'lng' => 104.0200], // VERIFIKASI
        ['name' => 'Harbour Bay Mall',           'lat' => 1.1555, 'lng' => 104.0030], // VERIFIKASI
        // Sekupang / Tiban
        ['name' => 'Tiban Center',               'lat' => 1.1130, 'lng' => 103.9590], // VERIFIKASI
        ['name' => 'Pelabuhan Sekupang',         'lat' => 1.1230, 'lng' => 103.9480], // VERIFIKASI
        // Mukakuning / Batu Aji / Sagulung
        ['name' => 'Panbil Mall',                'lat' => 1.0798, 'lng' => 104.0346], // VERIFIKASI
        ['name' => 'Top 100 Tembesi',            'lat' => 1.0400, 'lng' => 103.9900], // VERIFIKASI
        ['name' => 'SP Plaza Sagulung',          'lat' => 1.0450, 'lng' => 103.9600], // VERIFIKASI
        // Nongsa / Tanjung Piayu
        ['name' => 'Pasar Batu Besar Nongsa',    'lat' => 1.1500, 'lng' => 104.1100], // VERIFIKASI
        ['name' => 'Pasar Tanjung Piayu',        'lat' => 1.0460, 'lng' => 104.0700], // VERIFIKASI
    ],

    /*
    | Email tim thriftLO untuk pertanyaan kerja sama/beriklan (tautan kecil di slide hero).
    */
    'contact_email' => env('THRIFTLO_CONTACT_EMAIL', env('MAIL_FROM_ADDRESS', 'hello@thriftlo.test')),

    /*
    | Mega menu kategori di header (App\Support\CategoryMenu). Kategori produk tetap satu tingkat di
    | tabel `categories` (dikelola admin); di sini hanya pengelompokan untuk navigasi.
    | - Isi `categories` = slug yang tersimpan di products.kategori. Slug yang tidak ada di tabel
    |   diabaikan, dan kategori baru dari admin yang belum dipetakan otomatis masuk grup terakhir.
    | - Subkategori di panel = filter katalog yang benar-benar ada: merek yang punya barang di
    |   kategori itu (?kategori=..&merek=..) dan cara beli (?kategori=..&koleksi=cod|kirim|video).
    */
    'category_groups' => [
        'fashion'    => ['label' => 'Fashion',          'categories' => ['Fashion', 'Sepatu', 'Tas', 'Aksesoris']],
        'elektronik' => ['label' => 'Elektronik & Hobi', 'categories' => ['Vintage Tech']],
        'lainnya'    => ['label' => 'Lainnya',          'categories' => ['Lainnya']],
    ],

    // Ikon SVG per slug kategori (nama ikon di components/category-icon). Tanpa entri = ikon kotak.
    'category_icons' => [
        'Fashion'      => 'shirt',
        'Sepatu'       => 'shoe',
        'Tas'          => 'bag',
        'Aksesoris'    => 'watch',
        'Vintage Tech' => 'camera',
        'Lainnya'      => 'box',
    ],

    // Lama cache jumlah barang di mega menu (detik)
    'category_menu_ttl' => 300,

];
