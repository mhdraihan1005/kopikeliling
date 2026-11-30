<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Drink variants (size, sugar, ice) on orders. These tests only check what
 * is saved in the database, so they do not depend on Midtrans being reachable.
 */
class OrderVariantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::updateOrCreate(['key' => 'shop_status'], ['value' => 'open']);
    }

    private function makeProduct(array $overrides = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Iced Latte',
            'description' => 'Iced latte',
            'price' => 24000,
            'stock' => 10,
            'image' => '',
            'rating' => '4.8',
            'prepTime' => '2 min',
            'category' => 'Cold Coffee',
            'has_size_option' => true,
            'large_price_extra' => 5000,
            'has_sugar_option' => true,
            'has_ice_option' => true,
        ], $overrides));
    }

    private function placeGuestOrder(array $items)
    {
        return $this->postJson('/api/orders', [
            'guest_name' => 'Tester',
            'fulfillment_type' => 'Pickup',
            'total_price' => 0, // ignored, the backend calculates it
            'items' => $items,
        ]);
    }

    /** @test */
    public function large_size_adds_the_extra_price_and_variant_is_saved()
    {
        $product = $this->makeProduct();

        $this->placeGuestOrder([
            ['id' => $product->id, 'qty' => 2, 'price' => 1, 'variant' => ['size' => 'Large', 'sugar' => 'Less', 'ice' => 'No Ice']],
        ]);

        $order = Order::first();
        $this->assertNotNull($order);
        $this->assertEquals((24000 + 5000) * 2, $order->total_price);
        $this->assertEquals(29000, $order->items[0]['price']);
        $this->assertEquals(24000, $order->items[0]['base_price']);
        $this->assertEquals(['size' => 'Large', 'sugar' => 'Less', 'ice' => 'No Ice'], $order->items[0]['variant']);
        $this->assertEquals(8, $product->fresh()->stock);
    }

    /** @test */
    public function missing_variant_uses_defaults_and_options_the_product_lacks_are_dropped()
    {
        $hot = $this->makeProduct(['name' => 'Latte', 'category' => 'Hot Coffee', 'has_ice_option' => false]);
        $food = $this->makeProduct(['name' => 'Croissant', 'price' => 15000, 'has_size_option' => false, 'has_sugar_option' => false, 'has_ice_option' => false]);

        $this->placeGuestOrder([
            ['id' => $hot->id, 'qty' => 1, 'variant' => ['ice' => 'Less']],
            ['id' => $food->id, 'qty' => 1, 'variant' => ['size' => 'Large']],
        ]);

        $order = Order::first();
        $this->assertEquals(24000 + 15000, $order->total_price);
        $this->assertEquals(['size' => 'Regular', 'sugar' => 'Normal'], $order->items[0]['variant']);
        $this->assertEquals([], $order->items[1]['variant']);
    }

    /** @test */
    public function an_invalid_variant_value_is_rejected()
    {
        $product = $this->makeProduct();

        $this->placeGuestOrder([
            ['id' => $product->id, 'qty' => 1, 'variant' => ['size' => 'Venti']],
        ])->assertStatus(422);

        $this->assertEquals(0, Order::count());
        $this->assertEquals(10, $product->fresh()->stock);
    }

    /** @test */
    public function stock_is_checked_across_lines_of_the_same_product()
    {
        $product = $this->makeProduct(['stock' => 3]);

        $this->placeGuestOrder([
            ['id' => $product->id, 'qty' => 2, 'variant' => ['size' => 'Regular']],
            ['id' => $product->id, 'qty' => 2, 'variant' => ['size' => 'Large']],
        ])->assertStatus(422);

        $this->assertEquals(0, Order::count());
        $this->assertEquals(3, $product->fresh()->stock);
    }

    /** @test */
    public function first_order_discount_applies_to_the_variant_price()
    {
        $user = User::create([
            'name' => 'Member',
            'email' => 'member@example.com',
            'password' => Hash::make('password123'),
            'role' => 'customer',
            'is_active' => true,
        ]);
        $user->remember_token = hash('sha256', 'member_token');
        $user->save();

        $product = $this->makeProduct();

        $this->withHeaders(['Authorization' => 'Bearer member_token'])->postJson('/api/orders', [
            'user_id' => $user->id,
            'fulfillment_type' => 'Pickup',
            'total_price' => 0,
            'items' => [['id' => $product->id, 'qty' => 1, 'variant' => ['size' => 'Large']]],
        ]);

        // (24000 + 5000) - 20%
        $this->assertEquals(23200, Order::first()->total_price);
    }

    /** @test */
    public function admin_can_turn_variant_options_off_for_a_product()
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

        $product = $this->makeProduct();

        $this->withHeaders(['Authorization' => 'Bearer admin_token'])
            ->put("/api/products/{$product->id}", [
                'has_size_option' => '0',
                'large_price_extra' => '7000',
                'has_sugar_option' => '0',
                'has_ice_option' => '0',
            ], ['Accept' => 'application/json'])
            ->assertStatus(200);

        $product->refresh();
        $this->assertFalse($product->has_size_option);
        $this->assertFalse($product->has_sugar_option);
        $this->assertFalse($product->has_ice_option);
        $this->assertEquals(7000, $product->large_price_extra);
    }
}
