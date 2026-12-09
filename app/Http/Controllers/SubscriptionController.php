<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Payments\BookingFeeGateway;
use App\Payments\PaymentException;
use App\Payments\SubscriptionChargeGateway;
use App\Support\FormToken;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/*
 * Langganan penjual. Tombol Bayar/Perpanjang hanya membuat tagihan pending lewat PAYMENT_DRIVER
 * (qris_static atau midtrans) dan TIDAK mengubah masa aktif. Masa aktif bertambah hanya lewat
 * SubscriptionPayment::markPaid (persetujuan admin atau webhook Midtrans). Tidak ada mode simulasi.
 */
class SubscriptionController extends Controller
{
    // Halaman paket: kuota gratis, harga langganan, sisa masa aktif, dan status tagihan terakhir
    public function show()
    {
        $user = Auth::user();

        if ($user->role !== 'penjual') {
            return redirect()->route('dashboard');
        }

        SubscriptionPayment::expireOverdue();

        return view('subscription.show', [
            'user'             => $user,
            'activeCount'      => $user->activeProductCount(),
            'plan'             => config('thriftlo.subscription'),
            'openPayment'      => SubscriptionPayment::openFor($user),
            'lastPayment'      => SubscriptionPayment::with('qrisPayment')->where('user_id', $user->id)->latest('id')->first(),
            'gatewayAvailable' => app(BookingFeeGateway::class) instanceof SubscriptionChargeGateway,
        ]);
    }

    // Klik Bayar/Perpanjang: buat (atau tampilkan) tagihan pending, lalu ke halaman pembayaran
    public function pay(Request $request)
    {
        $user = Auth::user();
        $plan = config('thriftlo.subscription');

        abort_unless($user->role === 'penjual', 403);

        if ($user->seller_status !== 'verified') {
            return redirect()->route('subscription.show')
                ->with('error', 'Langganan bisa dibeli setelah verifikasi KYC kamu disetujui admin.');
        }

        // Mode simulasi tidak bisa menagih langganan: tidak ada jalan aktif tanpa bayar
        $gateway = app(BookingFeeGateway::class);
        if (!$gateway instanceof SubscriptionChargeGateway) {
            return redirect()->route('subscription.show')
                ->with('error', 'Pembayaran langganan belum tersedia. Coba lagi nanti, ya.');
        }

        $formKey = FormToken::validate($request);

        // Formulir yang sama dikirim lagi (klik ganda/refresh): tampilkan tagihan yang sudah dibuat
        if ($existing = SubscriptionPayment::where('idempotency_key', $formKey)->first()) {
            return $this->showExisting($existing);
        }

        SubscriptionPayment::expireOverdue();

        try {
            // Kunci baris penjual: dua klik bersamaan tidak membuat dua tagihan pending
            [$payment, $created] = DB::transaction(function () use ($user, $plan, $formKey) {
                User::whereKey($user->id)->lockForUpdate()->first();

                if ($open = SubscriptionPayment::openFor($user)) {
                    return [$open, false];
                }

                return [SubscriptionPayment::create([
                    'user_id'          => $user->id,
                    'idempotency_key'  => $formKey,
                    'amount'           => (int) $plan['price'],
                    'days'             => (int) $plan['days'],
                    'status'           => SubscriptionPayment::PENDING,
                    'source'           => (string) config('payment.driver'),
                    'payment_order_id' => SubscriptionPayment::ORDER_ID_PREFIX . Str::ulid(),
                ]), true];
            });
        } catch (UniqueConstraintViolationException) {
            return $this->showExisting(SubscriptionPayment::where('idempotency_key', $formKey)->firstOrFail());
        }

        if (!$created) {
            return redirect()->route('subscription.payment', $payment)
                ->with('success', 'Kamu masih punya tagihan langganan yang belum selesai. Selesaikan yang ini dulu, ya.');
        }

        // Tagihan dibuat di luar transaksi supaya panggilan ke gateway tidak menahan kunci baris
        try {
            $charge = $gateway->createSubscriptionCharge($payment);
        } catch (PaymentException $e) {
            Log::error('Tagihan langganan gagal dibuat', ['subscription_payment_id' => $payment->id, 'error' => $e->getMessage()]);
            $payment->fail('error');

            return redirect()->route('subscription.show')
                ->with('error', 'Pembayaran langganan sedang tidak bisa dibuat. Masa aktifmu tidak berubah. Coba lagi sebentar lagi, ya.');
        }

        $payment->forceFill([
            'payment_qr_string'  => $charge->qrString,
            'payment_expires_at' => $charge->expiresAt,
            'payment_status'     => $charge->status,
        ])->save();

        return redirect()->route('subscription.payment', $payment);
    }

    // Halaman bayar tagihan langganan: QR, nominal, hitung mundur, unggah bukti (QRIS statis)
    public function payment(SubscriptionPayment $subscriptionPayment)
    {
        abort_unless((int) $subscriptionPayment->user_id === (int) Auth::id(), 403);
        SubscriptionPayment::expireOverdue();
        $subscriptionPayment->refresh()->load('qrisPayment');

        return match ($subscriptionPayment->status) {
            SubscriptionPayment::PENDING => view('subscription.pay', [
                'payment' => $subscriptionPayment,
                'qris'    => $subscriptionPayment->qrisPayment,
            ]),
            SubscriptionPayment::PAID => redirect()->route('subscription.show')->with('success',
                'Pembayaran langganan sudah diterima. Langganan aktif sampai ' . self::formatDate(Auth::user()->fresh()->subscription_expires_at) . ' WIB.'),
            default => redirect()->route('subscription.show')
                ->with('error', 'Tagihan langganan ini sudah kedaluwarsa dan masa aktifmu tidak berubah. Buat tagihan baru kalau mau berlangganan.'),
        };
    }

    // Dipanggil berkala oleh halaman bayar; halaman dimuat ulang begitu status berubah
    public function status(SubscriptionPayment $subscriptionPayment): JsonResponse
    {
        abort_unless((int) $subscriptionPayment->user_id === (int) Auth::id(), 403);
        SubscriptionPayment::expireOverdue();
        $subscriptionPayment->refresh();

        return response()->json([
            'status' => match ($subscriptionPayment->status) {
                SubscriptionPayment::PENDING => 'awaiting',
                SubscriptionPayment::PAID    => 'paid',
                default                      => 'failed',
            },
        ]);
    }

    private function showExisting(SubscriptionPayment $payment)
    {
        if ((int) $payment->user_id !== (int) Auth::id()) {
            return redirect()->route('subscription.show')->with('error', FormToken::REUSED_MESSAGE);
        }

        return redirect()->route('subscription.payment', $payment);
    }

    private static function formatDate($date): string
    {
        return $date->locale('id')->translatedFormat('j F Y, H:i');
    }
}
