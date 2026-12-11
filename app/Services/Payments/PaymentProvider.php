<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\PaymentAttempt;

/**
 * Small provider contract. Real providers are added behind this interface
 * only after merchant contracting/approval; none is active by default.
 */
interface PaymentProvider
{
    public function key(): string;

    /** Create a pending attempt for the order total. */
    public function initiate(Order $order): PaymentAttempt;
}
