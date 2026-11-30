<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OrderListTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $email, string $token, string $role = 'customer'): User
    {
        $user = User::create([
            'name' => 'User ' . $email,
            'email' => $email,
            'password' => Hash::make('password123'),
            'role' => $role,
            'is_active' => true,
        ]);
        $user->remember_token = hash('sha256', $token);
        $user->save();

        return $user;
    }

    private function makeOrder(?int $userId, array $attributes = [], ?string $createdAt = null): Order
    {
        $order = Order::create(array_merge([
            'user_id' => $userId,
            'total_price' => 15000,
            'items' => [['id' => 1, 'qty' => 1]],
            'status' => 'Completed',
            'payment_status' => 'Paid',
            'fulfillment_type' => 'Pickup',
        ], $attributes));

        if ($createdAt) {
            $order->created_at = $createdAt;
            $order->save();
        }

        return $order;
    }

    /** @test */
    public function without_parameters_the_list_is_still_a_plain_array_of_own_orders()
    {
        $alice = $this->makeUser('alice@email.com', 'alice_token');
        $bob = $this->makeUser('bob@email.com', 'bob_token');
        $this->makeOrder($alice->id);
        $this->makeOrder($alice->id);
        $this->makeOrder($bob->id);

        $response = $this->withHeaders(['Authorization' => 'Bearer alice_token'])
            ->getJson('/api/orders');

        $response->assertOk();
        $this->assertCount(2, $response->json());
        $this->assertTrue(collect($response->json())->every(fn ($o) => $o['user_id'] === $alice->id));
    }

    /** @test */
    public function customers_can_paginate_and_cannot_see_other_users_orders()
    {
        $alice = $this->makeUser('alice@email.com', 'alice_token');
        $bob = $this->makeUser('bob@email.com', 'bob_token');
        for ($i = 0; $i < 5; $i++) {
            $this->makeOrder($alice->id);
        }
        $this->makeOrder($bob->id);

        $response = $this->withHeaders(['Authorization' => 'Bearer alice_token'])
            ->getJson('/api/orders?per_page=2&page=1&user_id=' . $bob->id);

        $response->assertOk()
            ->assertJsonPath('total', 5)
            ->assertJsonPath('last_page', 3)
            ->assertJsonCount(2, 'data');
        $this->assertTrue(collect($response->json('data'))->every(fn ($o) => $o['user_id'] === $alice->id));
    }

    /** @test */
    public function from_and_status_filters_narrow_the_list()
    {
        $alice = $this->makeUser('alice@email.com', 'alice_token');
        $this->makeOrder($alice->id, [], now()->subDays(3)->toDateTimeString());
        $today = $this->makeOrder($alice->id, ['status' => 'Processing']);
        $todayDone = $this->makeOrder($alice->id);

        $from = urlencode(now()->subHour()->toIso8601String());

        $response = $this->withHeaders(['Authorization' => 'Bearer alice_token'])
            ->getJson("/api/orders?from={$from}&per_page=100");
        $response->assertOk()->assertJsonPath('total', 2);

        $response = $this->withHeaders(['Authorization' => 'Bearer alice_token'])
            ->getJson("/api/orders?from={$from}&status=Completed,Selesai");
        $response->assertOk();
        $this->assertSame([$todayDone->id], collect($response->json())->pluck('id')->all());
        $this->assertNotContains($today->id, collect($response->json())->pluck('id')->all());
    }

    /** @test */
    public function first_order_discount_endpoint_matches_the_checkout_rule()
    {
        $alice = $this->makeUser('alice@email.com', 'alice_token');

        $this->withHeaders(['Authorization' => 'Bearer alice_token'])
            ->getJson('/api/user/first-order-discount')
            ->assertOk()
            ->assertJson(['eligible' => true, 'percent' => 20]);

        $this->makeOrder($alice->id, ['status' => 'Processing']);

        $this->withHeaders(['Authorization' => 'Bearer alice_token'])
            ->getJson('/api/user/first-order-discount')
            ->assertOk()
            ->assertJson(['eligible' => false]);
    }

    /** @test */
    public function first_order_discount_endpoint_requires_login()
    {
        $this->getJson('/api/user/first-order-discount')->assertStatus(401);
    }

    /** @test */
    public function release_expired_command_deletes_old_unpaid_orders_and_restores_stock()
    {
        $product = Product::create([
            'name' => 'Test Espresso',
            'description' => 'Test',
            'price' => 15000,
            'stock' => 3,
            'image' => '',
            'category' => 'Hot Coffee',
        ]);

        $expired = $this->makeOrder(null, [
            'status' => 'Pending',
            'payment_status' => 'Unpaid',
            'guest_name' => 'Guest',
            'items' => [['id' => $product->id, 'qty' => 2]],
        ], now()->subMinutes(10)->toDateTimeString());

        $fresh = $this->makeOrder(null, [
            'status' => 'Pending',
            'payment_status' => 'Unpaid',
            'guest_name' => 'Guest',
            'items' => [['id' => $product->id, 'qty' => 1]],
        ]);

        $this->artisan('orders:release-expired')->assertSuccessful();

        $this->assertDatabaseMissing('orders', ['id' => $expired->id]);
        $this->assertDatabaseHas('orders', ['id' => $fresh->id]);
        $this->assertEquals(5, $product->fresh()->stock);
    }
}
