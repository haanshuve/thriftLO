<?php

namespace App\Services\Qris;

use InvalidArgumentException;

// Payload QRIS tidak bisa dipakai. Pesannya tidak pernah memuat isi payload.
class InvalidQrisPayload extends InvalidArgumentException
{
}
