<?php

namespace App\Payments;

use App\Models\SubscriptionPayment;

/*
 * Gateway yang bisa menagih langganan penjual dengan uang sungguhan (midtrans, qris_static).
 * Mode simulasi sengaja TIDAK mengimplementasikan ini: langganan tidak pernah aktif tanpa bayar.
 */
interface SubscriptionChargeGateway
{
    /**
     * Buat tagihan untuk pembayaran langganan yang amount/days/payment_order_id-nya sudah terisi.
     *
     * @throws PaymentException kalau tagihan tidak bisa dibuat
     */
    public function createSubscriptionCharge(SubscriptionPayment $payment): QrisCharge;
}
