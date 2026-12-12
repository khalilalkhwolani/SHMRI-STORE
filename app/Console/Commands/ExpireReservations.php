<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Console\Command;

class ExpireReservations extends Command
{
    protected $signature = 'shmri:expire-reservations';

    protected $description = 'Expire stock reservations for unconfirmed/unpaid orders past their configured deadline';

    public function handle(OrderService $orders): int
    {
        $expired = 0;
        Order::query()
            ->where('reservation_status', 'active')
            ->where('status', 'pending')
            ->whereNotIn('payment_status', ['paid', 'partially_paid'])
            ->whereNotNull('reservation_expires_at')
            ->where('reservation_expires_at', '<=', now())
            ->orderBy('id')
            ->each(function (Order $order) use ($orders, &$expired): void {
                if ($orders->expireReservation($order)) {
                    $expired++;
                }
            });

        $this->info("Expired {$expired} reservation(s).");

        return self::SUCCESS;
    }
}
