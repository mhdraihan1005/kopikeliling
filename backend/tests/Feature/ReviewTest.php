<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\User;
use App\Models\Product;
use App\Models\Order;
use Illuminate\Support\Facades\Hash;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $email, string $token): User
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

    private function makeProduct(string $name = 'Test Espresso'): Product
    {
        return Product::create([
            'name' => $name,
            'description' => 'Test product.',
            'price' => 15000,
            'stock' => 5,
            'image' => '/espresso.jpg',
            'rating' => '0',
            'prepTime' => '2 min',
            'category' => 'Hot Coffee',
        ]);
    }

    private function makeOrder(?User $user, Product $product, string $paymentStatus = 'Paid'): Order
    {
        return Order::create([
            'user_id' => $user?->id,
            'guest_name' => $user ? null : 'Guest',
            'total_price' => 15000,
            'items' => [['id' => $product->id, 'name' => $product->name, 'qty' => 1]],
            'status' => $paymentStatus === 'Paid' ? 'Completed' : 'Pending',
            'payment_status' => $paymentStatus,
            'fulfillment_type' => 'Dine In',
            'table_number' => '5',
        ]);
    }

    private function postReview(array $payload, ?string $token = null)
    {
        $headers = $token ? ['Authorization' => 'Bearer ' . $token] : [];
        return $this->withHeaders($headers)->postJson('/api/reviews', $payload);
    }

    /** @test */
    public function owner_of_a_paid_order_can_review_a_product_in_it()
    {
        $user = $this->makeUser('owner@email.com', 'owner_token');
        $product = $this->makeProduct();
        $order = $this->makeOrder($user, $product);

        $response = $this->postReview([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'rating' => 4,
            'comment' => 'Enak!',
        ], 'owner_token');

        $response->assertStatus(201);
        $this->assertDatabaseHas('reviews', ['order_id' => $order->id, 'product_id' => $product->id, 'rating' => 4]);
        $this->assertEquals('4.0', $product->fresh()->rating);
    }

    /** @test */
    public function unauthenticated_request_is_rejected()
    {
        $user = $this->makeUser('owner@email.com', 'owner_token');
        $product = $this->makeProduct();
        $order = $this->makeOrder($user, $product);

        $this->postReview(['order_id' => $order->id, 'product_id' => $product->id, 'rating' => 5])
            ->assertStatus(401);
        $this->assertDatabaseCount('reviews', 0);
    }

    /** @test */
    public function another_user_cannot_review_someone_elses_order()
    {
        $owner = $this->makeUser('owner@email.com', 'owner_token');
        $this->makeUser('other@email.com', 'other_token');
        $product = $this->makeProduct();
        $order = $this->makeOrder($owner, $product);

        $this->postReview(['order_id' => $order->id, 'product_id' => $product->id, 'rating' => 1], 'other_token')
            ->assertStatus(403);
        $this->assertDatabaseCount('reviews', 0);
    }

    /** @test */
    public function guest_orders_cannot_be_reviewed_by_logged_in_users()
    {
        $this->makeUser('other@email.com', 'other_token');
        $product = $this->makeProduct();
        $order = $this->makeOrder(null, $product);

        $this->postReview(['order_id' => $order->id, 'product_id' => $product->id, 'rating' => 1], 'other_token')
            ->assertStatus(403);
        $this->assertDatabaseCount('reviews', 0);
    }

    /** @test */
    public function unpaid_orders_cannot_be_reviewed()
    {
        $user = $this->makeUser('owner@email.com', 'owner_token');
        $product = $this->makeProduct();
        $order = $this->makeOrder($user, $product, 'Unpaid');

        $this->postReview(['order_id' => $order->id, 'product_id' => $product->id, 'rating' => 5], 'owner_token')
            ->assertStatus(422);
        $this->assertDatabaseCount('reviews', 0);
    }

    /** @test */
    public function product_not_in_the_order_cannot_be_reviewed()
    {
        $user = $this->makeUser('owner@email.com', 'owner_token');
        $ordered = $this->makeProduct('Ordered');
        $other = $this->makeProduct('Not Ordered');
        $order = $this->makeOrder($user, $ordered);

        $this->postReview(['order_id' => $order->id, 'product_id' => $other->id, 'rating' => 5], 'owner_token')
            ->assertStatus(422);
        $this->assertDatabaseCount('reviews', 0);
        $this->assertEquals('0', $other->fresh()->rating);
    }

    /** @test */
    public function the_same_product_cannot_be_reviewed_twice_for_one_order()
    {
        $user = $this->makeUser('owner@email.com', 'owner_token');
        $product = $this->makeProduct();
        $order = $this->makeOrder($user, $product);
        $payload = ['order_id' => $order->id, 'product_id' => $product->id, 'rating' => 5];

        $this->postReview($payload, 'owner_token')->assertStatus(201);
        $this->postReview($payload, 'owner_token')->assertStatus(400);
        $this->assertDatabaseCount('reviews', 1);
    }
}
