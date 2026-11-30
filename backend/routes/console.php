<?php

use Illuminate\Foundation\Inspiring;
use App\Models\Order;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Delete unpaid orders whose Midtrans payment window (5 minutes) has passed
// and return their stock. Run `php artisan schedule:work` locally, or the
// cron entry `* * * * * php artisan schedule:run` on a server.
Artisan::command('orders:release-expired', function () {
    $count = Order::releaseExpired();
    $this->info("Released {$count} expired order(s).");
})->purpose('Delete expired unpaid orders and restore their stock');

Schedule::command('orders:release-expired')->everyMinute()->withoutOverlapping();
