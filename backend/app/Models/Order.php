<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Order extends Model
{
    /**
     * Unpaid orders older than this many minutes are released
     * (matches the Midtrans Snap expiry set in OrderController@store).
     */
    public const UNPAID_EXPIRY_MINUTES = 5;

    protected $fillable = ['user_id', 'total_price', 'items', 'status', 'snap_token', 'payment_status', 'fulfillment_type', 'table_number', 'guest_name'];

    protected $casts = [
        'items' => 'array'
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    /**
     * Delete unpaid pending orders older than UNPAID_EXPIRY_MINUTES and
     * return their stock. Runs from the scheduler (routes/console.php).
     *
     * @return int Number of orders released.
     */
    public static function releaseExpired(): int
    {
        $expiredOrders = static::where('payment_status', 'Unpaid')
            ->where('status', 'Pending')
            ->where('created_at', '<', now()->subMinutes(self::UNPAID_EXPIRY_MINUTES))
            ->get();

        foreach ($expiredOrders as $order) {
            DB::transaction(function () use ($order) {
                foreach ($order->items as $item) {
                    $product = Product::find($item['id']);
                    if ($product) {
                        $product->increment('stock', $item['qty'] ?? $item['quantity'] ?? 1);
                    }
                }

                $order->delete();
            });
        }

        return $expiredOrders->count();
    }

    /**
     * Same as releaseExpired(), but at most once per minute. Used as a
     * fallback on GET /orders for setups where the scheduler is not running
     * (e.g. local `php artisan serve` without `php artisan schedule:work`).
     */
    public static function releaseExpiredThrottled(): void
    {
        if (Cache::add('orders:release-expired', true, 60)) {
            static::releaseExpired();
        }
    }

    /**
     * True when the user has no successful order yet, so their next order
     * gets the 20% first-order discount.
     */
    public static function isFirstOrderFor(int $userId): bool
    {
        return !static::where('user_id', $userId)
            ->where(function ($query) {
                $query->where('payment_status', 'Paid')
                      ->orWhereIn('status', ['Completed', 'Processing']);
            })
            ->exists();
    }
}
