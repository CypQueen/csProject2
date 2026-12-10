<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_multi_seller_checkout_creates_separate_orders_with_server_prices(): void
    {
        $customer = User::factory()->customer()->create();
        $a = $this->seller('a');
        $b = $this->seller('b');
        $p1 = $this->product($a, 'p1', 25, 8);
        $p2 = $this->product($b, 'p2', 40, 6);
        $customer->cartItems()->createMany([['product_id' => $p1->id, 'quantity' => 2], ['product_id' => $p2->id, 'quantity' => 3]]);
        $this->actingAs($customer)->post(route('checkout.store'), ['delivery_address' => 'Riyadh, Al Yasmin district, street 1', 'payment_method' => 'cash_on_delivery', 'total' => 1])->assertRedirect(route('customer.orders.index'));
        $this->assertDatabaseCount('orders', 2);
        $this->assertDatabaseHas('orders', ['seller_id' => $a->id, 'total_amount' => 50]);
        $this->assertDatabaseHas('orders', ['seller_id' => $b->id, 'total_amount' => 120]);
        $this->assertDatabaseHas('order_items', ['product_id' => $p1->id, 'unit_price' => 25, 'quantity' => 2, 'subtotal' => 50]);
        $this->assertSame(6, $p1->fresh()->quantity);
        $this->assertSame(3, $p2->fresh()->quantity);
        $this->assertDatabaseCount('order_status_histories', 2);
        $this->assertDatabaseCount('cart_items', 0);
        $this->assertDatabaseCount('notifications', 4);
    }

    public function test_checkout_rejects_insufficient_stock_without_partial_writes(): void
    {
        $customer = User::factory()->customer()->create();
        $s = $this->seller('stock');
        $p = $this->product($s, 'stock-product', 30, 1);
        $customer->cartItems()->create(['product_id' => $p->id, 'quantity' => 2]);
        $this->actingAs($customer)->post(route('checkout.store'), ['delivery_address' => 'Riyadh, valid delivery address', 'payment_method' => 'bank_transfer'])->assertSessionHasErrors('cart');
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(1, $p->fresh()->quantity);
        $this->assertDatabaseCount('cart_items', 1);
    }

    public function test_inactive_seller_and_unavailable_product_cannot_checkout(): void
    {
        $customer = User::factory()->customer()->create();
        $s = $this->seller('inactive');
        $p = $this->product($s, 'hidden', 20, 5);
        $s->update(['status' => 'inactive']);
        $customer->cartItems()->create(['product_id' => $p->id, 'quantity' => 1]);
        $this->actingAs($customer)->post(route('checkout.store'), ['delivery_address' => 'Jeddah, valid delivery address', 'payment_method' => 'cash_on_delivery'])->assertSessionHasErrors('cart');
        $this->assertDatabaseCount('orders', 0);
    }

    private function seller(string $slug): User
    {
        $u = User::factory()->seller()->create();
        $p = SellerProfile::create(['user_id' => $u->id, 'slug' => $slug, 'business_type' => 'craft', 'is_active' => true]);
        $p->translations()->create(['locale' => 'ar', 'name' => 'متجر']);

        return $u;
    }

    private function product(User $s, string $slug, float $price, int $stock): Product
    {
        $c = Category::factory()->create(['is_active' => true]);
        $c->translations()->create(['locale' => 'ar', 'name' => 'تصنيف']);
        $p = Product::factory()->create(['seller_id' => $s, 'category_id' => $c, 'slug' => $slug, 'price' => $price, 'quantity' => $stock]);
        $p->translations()->create(['locale' => 'ar', 'name' => 'منتج']);

        return $p;
    }
}
