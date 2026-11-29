<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\FormToken;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    // Nilai pilihan "Tujuan pengiriman" di form checkout
    public const TUJUAN_BATAM = 'batam';
    public const TUJUAN_LUAR = 'luar';

    // Checkout lewat pengiriman: ongkir diambil dari data produk, bukan dari input pembeli
    public function store(Request $request, Product $product)
    {
        // Admin hanya mengelola platform, tidak ikut berbelanja
        if (Auth::user()->isAdmin()) {
            return redirect()->route('product.show', $product)->with('error', User::ADMIN_CANNOT_BUY_MESSAGE);
        }

        $request->validate([
            // Indeks opsi buatan penjual, atau "instan" untuk kurir instan dalam Batam
            'shipping_option'   => ['required', 'regex:/^(\d+|' . Order::INSTANT_OPTION . ')$/'],
            'shipping_address'  => 'required|string|max:500',
            // Tujuan dipilih pembeli, bukan ditebak dari teks alamat (menentukan boleh tidaknya kurir instan)
            'tujuan_pengiriman' => ['required', Rule::in([self::TUJUAN_BATAM, self::TUJUAN_LUAR])],
            'kecamatan'         => ['exclude_unless:tujuan_pengiriman,' . self::TUJUAN_BATAM, 'required', Rule::in(array_keys(Order::kecamatanOptions()))],
        ], [
            'shipping_option.required'   => 'Pilih salah satu opsi pengiriman.',
            'shipping_option.regex'      => 'Pilih opsi pengiriman yang tersedia.',
            'shipping_address.required'  => 'Alamat pengiriman wajib diisi.',
            'shipping_address.max'       => 'Alamat pengiriman maksimal 500 karakter.',
            'tujuan_pengiriman.required' => 'Pilih tujuan pengiriman: Dalam Batam atau Luar Batam.',
            'tujuan_pengiriman.in'       => 'Pilih tujuan pengiriman: Dalam Batam atau Luar Batam.',
            'kecamatan.required'         => 'Pilih kecamatan tujuan di Batam.',
            'kecamatan.in'               => 'Pilih kecamatan tujuan dari daftar kecamatan Batam.',
        ]);
        $formKey = FormToken::validate($request);

        // Kiriman ulang formulir yang sama: jangan buat pesanan kedua, tunjukkan pesanan yang sudah ada
        if ($existing = Order::where('idempotency_key', $formKey)->first()) {
            return $this->orderAlreadyCreated($existing, $product);
        }

        if ((int) $product->user_id === (int) Auth::id()) {
            return back()->with('error', 'Kamu tidak bisa membeli barangmu sendiri.');
        }

        try {
            $order = $this->createOrder($request, $product, $formKey);
        } catch (UniqueConstraintViolationException) {
            // Formulir yang sama selesai lebih dulu di request lain yang datang bersamaan
            $existing = Order::where('idempotency_key', $formKey)->first();

            return $existing
                ? $this->orderAlreadyCreated($existing, $product)
                : back()->with('error', 'Barang sudah tidak tersedia. Cek barang lain yang mirip, yuk!');
        }

        if (!$order) {
            return back()->with('error', 'Yah, barang ini sudah tidak tersedia. Cek barang lain yang mirip, yuk!');
        }

        return redirect()->route('bookings.index')->with('success',
            'Pesanan dibuat! Total Rp' . number_format($order->total_price, 0, ',', '.') . ' via ' . $order->courier . '. Penjual akan segera mengirim barangnya.');
    }

    private function orderAlreadyCreated(Order $existing, Product $product)
    {
        if ((int) $existing->user_id !== (int) Auth::id() || (int) $existing->product_id !== (int) $product->id) {
            return redirect()->route('product.show', $product)->with('error', FormToken::REUSED_MESSAGE);
        }

        return redirect()->route('bookings.index')->with('success', 'Pesanan ini sudah dibuat, jadi tidak dibuat dua kali. Total Rp' . number_format($existing->total_price, 0, ',', '.') . ' via ' . $existing->courier . '.');
    }

    /**
     * Opsi pengiriman yang dipilih pembeli. Kurir instan dibentuk sistem dari tarif penjual (ongkir_instan),
     * hanya untuk penjual Batam dengan tujuan Dalam Batam; selain itu opsi buatan penjual sesuai indeksnya.
     *
     * @return array{courier: string, cost: int}
     */
    private function chosenShippingOption(Request $request, Product $product): array
    {
        if ((string) $request->shipping_option === Order::INSTANT_OPTION) {
            $cost = $product->instantShippingCost();
            if ($cost === null) {
                throw ValidationException::withMessages(['shipping_option' => 'Kurir instan tidak tersedia untuk barang ini. Pilih opsi pengiriman lain.']);
            }
            if ($request->tujuan_pengiriman !== self::TUJUAN_BATAM) {
                throw ValidationException::withMessages(['shipping_option' => 'Kurir instan hanya untuk tujuan Dalam Batam. Ganti tujuan atau pilih opsi pengiriman lain.']);
            }

            return ['courier' => Order::INSTANT_OPTION_LABEL, 'cost' => $cost];
        }

        $option = $product->shippingOptions()[(int) $request->shipping_option] ?? null;
        if (!$option) {
            throw ValidationException::withMessages(['shipping_option' => 'Pilih opsi pengiriman yang tersedia.']);
        }

        return $option;
    }

    private function createOrder(Request $request, Product $product, string $formKey): ?Order
    {
        // Kunci baris produk supaya dua pembeli (atau booking COD) tidak bisa mengambil barang yang sama bersamaan
        return DB::transaction(function () use ($request, $product, $formKey) {
            $locked = Product::visibleInCatalog()->whereKey($product->id)->lockForUpdate()->first();

            if (!$locked || $locked->status !== 'Available') {
                return null;
            }

            $option = $this->chosenShippingOption($request, $locked);

            $locked->update(['status' => 'Booked']);

            return Order::create([
                'product_id'       => $locked->id,
                'user_id'          => Auth::id(),
                'courier'          => $option['courier'],
                'shipping_cost'    => $option['cost'],
                'item_price'       => $locked->price,
                'total_price'      => $locked->price + $option['cost'],
                'shipping_address' => $request->shipping_address,
                'tujuan_batam'     => $request->tujuan_pengiriman === self::TUJUAN_BATAM,
                'kecamatan'        => $request->tujuan_pengiriman === self::TUJUAN_BATAM ? $request->kecamatan : null,
                'status'           => Order::AWAITING_SHIPMENT,
                'idempotency_key'  => $formKey,
            ]);
        });
    }

    // Penjual menandai pesanan sudah dikirim: kurir dan nomor resi wajib diisi
    public function ship(Request $request, Order $order)
    {
        $this->authorizeSeller($order);
        $tracking = $this->validateTracking($request, $order);

        if (!$order->markShipped($tracking)) {
            return back()->with('error', 'Pesanan ini sudah ditandai dikirim.');
        }

        return back()->with('success', 'Pesanan "' . $order->product->title . '" ditandai sudah dikirim' . $this->trackingSummary($order) . '.');
    }

    // Penjual mengoreksi kurir/resi selama pembeli belum konfirmasi terima
    public function updateTracking(Request $request, Order $order)
    {
        $this->authorizeSeller($order);
        $tracking = $this->validateTracking($request, $order);

        if (!$order->updateTracking($tracking)) {
            return back()->with('error', $order->status === Order::AWAITING_SHIPMENT
                ? 'Pesanan ini belum ditandai dikirim.'
                : 'Resi tidak bisa diubah lagi karena pembeli sudah mengonfirmasi barang diterima.');
        }

        return back()->with('success', 'Info pengiriman pesanan "' . $order->product->title . '" diperbarui' . $this->trackingSummary($order) . '.');
    }

    private function trackingSummary(Order $order): string
    {
        return ' (' . $order->kurirLabel() . ($order->nomor_resi ? ', resi ' . $order->nomor_resi : '') . ')';
    }

    private function authorizeSeller(Order $order): void
    {
        abort_unless((int) $order->product->user_id === (int) Auth::id(), 403);
    }

    /**
     * Kurir biasa: resi wajib. Kurir instan (hanya dalam Batam): resi opsional, layanan wajib,
     * tautan lacak opsional http/https. Nomor telepon driver tidak pernah diminta atau disimpan.
     *
     * @return array{kurir: string, nomor_resi: ?string, layanan_instan: ?string, tautan_lacak: ?string}
     */
    private function validateTracking(Request $request, Order $order): array
    {
        $resi = strtoupper(trim((string) $request->input('nomor_resi')));
        $request->merge([
            'nomor_resi'   => $resi === '' ? null : $resi,
            'tautan_lacak' => trim((string) $request->input('tautan_lacak')) ?: null,
        ]);
        $instant = $request->input('kurir') === Order::KURIR_INSTAN;

        // Error bag per pesanan supaya pesan muncul di kartu pesanan yang benar
        $data = $request->validateWithBag('order' . $order->id, [
            'kurir'          => ['required', 'string', Rule::in(array_keys(config('thriftlo.kurir'))),
                function ($attribute, $value, $fail) use ($order) {
                    if ($value === Order::KURIR_INSTAN && !$order->allowsInstantCourier()) {
                        $fail('Kurir instan hanya untuk pengiriman dalam Batam (lapakmu di Batam dan pembeli memilih tujuan Dalam Batam saat checkout).');
                    }
                }],
            'nomor_resi'     => [$instant ? 'nullable' : 'required', 'string', 'regex:' . Order::RESI_PATTERN],
            'layanan_instan' => ['exclude_unless:kurir,' . Order::KURIR_INSTAN, 'required', 'string', Rule::in(array_keys(Order::layananInstanOptions()))],
            'tautan_lacak'   => ['exclude_unless:kurir,' . Order::KURIR_INSTAN, 'nullable', 'string', 'max:255', 'url:http,https'],
        ], [
            'kurir.required'          => 'Pilih kurir yang dipakai untuk mengirim.',
            'kurir.in'                => 'Pilih kurir dari daftar yang tersedia.',
            'nomor_resi.required'     => 'Nomor resi wajib diisi.',
            'nomor_resi.regex'        => 'Nomor resi harus 6-30 karakter berupa huruf dan angka saja, tanpa spasi atau tanda baca.',
            'layanan_instan.required' => 'Pilih layanan kurir instan yang dipakai (GoSend, Grab Express, dll.).',
            'layanan_instan.in'       => 'Pilih layanan kurir instan dari daftar yang tersedia.',
            'tautan_lacak.url'        => 'Tautan lacak harus alamat web yang diawali http:// atau https://.',
            'tautan_lacak.max'        => 'Tautan lacak maksimal 255 karakter.',
        ]);

        return [
            'kurir'          => $data['kurir'],
            'nomor_resi'     => $data['nomor_resi'] ?? null,
            'layanan_instan' => $data['layanan_instan'] ?? null,
            'tautan_lacak'   => $data['tautan_lacak'] ?? null,
        ];
    }

    // Pembeli konfirmasi barang diterima: dana escrow cair ke penjual (dipotong komisi platform)
    public function confirm(Order $order)
    {
        abort_unless((int) $order->user_id === (int) Auth::id(), 403);

        if (!$order->release(Order::RELEASED_BY_BUYER)) {
            return back()->with('error', $order->status === Order::AWAITING_SHIPMENT
                ? 'Pesanan ini belum dikirim penjual.'
                : 'Pesanan ini sudah selesai sebelumnya.');
        }

        return back()->with('success', 'Terima kasih! Pesanan "' . $order->product->title . '" selesai dan dana sudah diteruskan ke penjual.');
    }
}
