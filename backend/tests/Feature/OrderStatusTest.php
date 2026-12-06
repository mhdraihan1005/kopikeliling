<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Admin status changes: an order can only be brewed or completed once paid.
 */
class OrderStatusTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'is_active' => true,
        ]);
        $admin->remember_token = hash('sha256', 'admin_token');
        $admin->save();
    }

    private function order(string $status, string $paymentStatus): Order
    {
        return Order::create([
            'total_price' => 20000,
            'items' => [['id' => 1, 'qty' => 1]],
            'status' => $status,
            'payment_status' => $paymentStatus,
            'fulfillment_type' => 'Pickup',
        ]);
    }

    private function setStatus(Order $order, array $data)
    {
        return $this->withHeaders(['Authorization' => 'Bearer admin_token'])
            ->putJson("/api/orders/{$order->id}/status", $data);
    }

    /** @test */
    public function admin_cannot_start_or_complete_an_unpaid_order()
    {
        $this->admin();
        $order = $this->order('Pending', 'Unpaid');

        $this->setStatus($order, ['status' => 'Processing'])->assertStatus(422);
        $this->setStatus($order, ['status' => 'Completed'])->assertStatus(422);

        $this->assertEquals('Pending', $order->fresh()->status);
    }

    /** @test */
    public function admin_can_brew_and_complete_a_paid_order()
    {
        $this->admin();
        $order = $this->order('Pending', 'Paid');

        $this->setStatus($order, ['status' => 'Processing'])->assertStatus(200);
        $this->setStatus($order, ['status' => 'Completed'])->assertStatus(200);

        $this->assertEquals('Completed', $order->fresh()->status);
    }

    /** @test */
    public function admin_can_still_cancel_an_unpaid_order()
    {
        $this->admin();
        $order = $this->order('Pending', 'Unpaid');

        $this->setStatus($order, ['status' => 'Cancelled'])->assertStatus(200);

        $this->assertEquals('Cancelled', $order->fresh()->status);
    }
}
