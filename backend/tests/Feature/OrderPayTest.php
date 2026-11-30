<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * POST /api/orders/{id}/pay: pay an unpaid order again from My Orders.
 * The success path calls Midtrans, so only the rejections are tested here.
 */
class OrderPayTest extends TestCase
{
    use RefreshDatabase;

    private function customer(string $email, string $token): User
    {
        $user = User::create([
            'name' => 'Customer ' . $email,
            'email' => $email,
            'password' => Hash::make('password123'),
            'role' => 'customer',
            'is_active' => true,
        ]);
        $user->remember_token = hash('sha256', $token);
        $user->save();

        return $user;
    }

    private function order(User $owner, array $attributes = []): Order
    {
        $product = Product::create([
            'name' => 'Test Latte',
            'description' => 'Latte',
            'price' => 22000,
            'stock' => 5,
            'image' => '/latte.jpg',
            'rating' => '4.8',
            'prepTime' => '2 min',
            'category' => 'Hot Coffee',
        ]);

        return Order::create(array_merge([
            'user_id' => $owner->id,
            'total_price' => 22000,
            'items' => [['id' => $product->id, 'qty' => 1]],
            'status' => 'Pending',
            'payment_status' => 'Unpaid',
            'fulfillment_type' => 'Pickup',
        ], $attributes));
    }

    /** @test */
    public function another_customer_cannot_pay_someone_elses_order()
    {
        $owner = $this->customer('owner@email.com', 'owner_token');
        $this->customer('other@email.com', 'other_token');
        $order = $this->order($owner);

        $this->withHeaders(['Authorization' => 'Bearer other_token'])
            ->postJson("/api/orders/{$order->id}/pay")
            ->assertStatus(403);

        $this->postJson("/api/orders/{$order->id}/pay")->assertStatus(403);
    }

    /** @test */
    public function a_paid_order_cannot_be_paid_again()
    {
        $owner = $this->customer('owner@email.com', 'owner_token');
        $order = $this->order($owner, ['payment_status' => 'Paid', 'status' => 'Processing']);

        $this->withHeaders(['Authorization' => 'Bearer owner_token'])
            ->postJson("/api/orders/{$order->id}/pay")
            ->assertStatus(422);
    }

    /** @test */
    public function an_order_past_its_payment_window_is_released()
    {
        $owner = $this->customer('owner@email.com', 'owner_token');
        $order = $this->order($owner);
        $order->created_at = now()->subMinutes(Order::UNPAID_EXPIRY_MINUTES + 1);
        $order->save();

        $this->withHeaders(['Authorization' => 'Bearer owner_token'])
            ->postJson("/api/orders/{$order->id}/pay")
            ->assertStatus(410);

        $this->assertNull(Order::find($order->id));
    }

    /** @test */
    public function an_expired_older_transaction_does_not_cancel_a_paid_order()
    {
        $owner = $this->customer('owner@email.com', 'owner_token');
        $order = $this->order($owner, ['payment_status' => 'Paid', 'status' => 'Processing']);

        $midtransOrderId = $order->id . '-1700000000';
        $statusCode = '407';
        $grossAmount = '22000.00';
        $signature = hash('sha512', $midtransOrderId . $statusCode . $grossAmount . env('MIDTRANS_SERVER_KEY', ''));

        $this->postJson('/api/webhook/midtrans', [
            'order_id' => $midtransOrderId,
            'status_code' => $statusCode,
            'transaction_status' => 'expire',
            'gross_amount' => $grossAmount,
            'signature_key' => $signature,
        ])->assertStatus(200);

        $this->assertEquals('Paid', $order->fresh()->payment_status);
        $this->assertEquals('Processing', $order->fresh()->status);
    }
}
