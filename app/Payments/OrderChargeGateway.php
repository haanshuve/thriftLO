<?php

namespace App\Payments;

use App\Models\Order;

/*
 * Gateway yang bisa menagih pesanan Kirim (harga barang + ongkir) dengan uang sungguhan.
 * Saat ini hanya qris_static (verifikasi admin). Mode simulasi dan midtrans tidak mengimplementasikan
 * ini, jadi checkout Kirim ditolak dan pesanan tidak pernah "dibayar" tanpa pembayaran.
 */
interface OrderChargeGateway
{
    /**
     * Buat tagihan untuk pesanan yang masih Awaiting Payment.
     *
     * @throws PaymentException kalau tagihan tidak bisa dibuat
     */
    public function createOrderCharge(Order $order): QrisCharge;
}
