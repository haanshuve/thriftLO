<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\QrisPayment;
use App\Notifications\QrisPaymentApproved;
use App\Notifications\QrisPaymentRejected;
use App\Support\Notify;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

// Verifikasi manual pembayaran QRIS statis: cocokkan bukti dengan mutasi GoPay Merchant, lalu setujui/tolak
class QrisPaymentController extends Controller
{
    public function index()
    {
        Gate::authorize('verify', QrisPayment::class);
        QrisPayment::expireOverdue();

        // Biaya booking, langganan penjual, dan pesanan Kirim dalam satu antrean, diberi label jenisnya
        $waiting = QrisPayment::with(['booking.product.user', 'subscriptionPayment', 'order.product.user', 'user'])
            ->where('status', QrisPayment::SUBMITTED)
            ->orderBy('proof_uploaded_at')
            ->get();

        $recent = QrisPayment::with(['booking.product', 'subscriptionPayment', 'order.product', 'user', 'reviewer'])
            ->whereIn('status', [QrisPayment::PAID, QrisPayment::REJECTED])
            ->whereNotNull('reviewed_at')
            ->latest('reviewed_at')
            ->limit(20)
            ->get();

        return view('admin.qris-payments', compact('waiting', 'recent'));
    }

    public function approve(QrisPayment $qrisPayment)
    {
        Gate::authorize('verify', $qrisPayment);

        $result = $qrisPayment->approve(Auth::user());
        $rupiah = 'Rp' . number_format($qrisPayment->total_amount, 0, ',', '.');

        if ($result === 'already_paid') {
            return redirect()->route('admin.qris')->with('success', "Pembayaran {$rupiah} sudah disetujui sebelumnya; tidak diproses ulang.");
        }
        if ($result !== 'paid') {
            return redirect()->route('admin.qris')->with('error', 'Pembayaran ini tidak sedang menunggu verifikasi, jadi tidak bisa disetujui.');
        }

        Notify::quietly($qrisPayment->user, new QrisPaymentApproved($qrisPayment->load(['booking.product', 'subscriptionPayment', 'order.product'])));

        return redirect()->route('admin.qris')->with('success', "Pembayaran {$rupiah} disetujui. " . match (true) {
            $qrisPayment->isOrder()        => 'Pesanan Kirim sudah dibayar; penjual sekarang bisa mengirim barangnya (dana ditahan escrow).',
            $qrisPayment->isSubscription() => 'Masa aktif langganan penjual sudah diperpanjang.',
            default                        => 'Booking pembeli sekarang aktif.',
        });
    }

    public function reject(Request $request, QrisPayment $qrisPayment)
    {
        Gate::authorize('verify', $qrisPayment);

        $data = $request->validate([
            'alasan' => ['required', 'string', 'max:255'],
        ], [
            'alasan.required' => 'Tulis alasan penolakan supaya pembeli tahu apa yang harus diperbaiki.',
            'alasan.max'      => 'Alasan penolakan maksimal 255 karakter.',
        ]);

        if (!$qrisPayment->reject(Auth::user(), trim($data['alasan']))) {
            return redirect()->route('admin.qris')->with('error', 'Pembayaran ini tidak sedang menunggu verifikasi, jadi tidak bisa ditolak.');
        }

        Notify::quietly($qrisPayment->user, new QrisPaymentRejected($qrisPayment));

        return redirect()->route('admin.qris')->with('success', 'Bukti bayar ditolak dan pemilik tagihan sudah diberi tahu.');
    }
}
