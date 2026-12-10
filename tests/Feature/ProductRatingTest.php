<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductRatingTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_rate_a_delivered_purchase_and_update_the_same_rating(): void
    {
        [$customer, $product, $order] = $this->deliveredPurchase();

        $this->actingAs($customer)->post(route('customer.ratings.store', $product), ['rating' => 5])->assertRedirect();
        $this->actingAs($customer)->post(route('customer.ratings.store', $product), ['rating' => 4])->assertRedirect();

        $this->assertDatabaseCount('product_ratings', 1);
        $this->assertDatabaseHas('product_ratings', ['user_id' => $customer->id, 'product_id' => $product->id, 'rating' => 4]);
        $this->get(route('products.show', $product))->assertOk()->assertSee('4.0');
    }

    public function test_customer_cannot_rate_without_a_delivered_purchase(): void
    {
        [, $product] = $this->catalog();
        $customer = User::factory()->customer()->create();

        $this->actingAs($customer)->post(route('customer.ratings.store', $product), ['rating' => 5])->assertForbidden();
        $this->assertDatabaseCount('product_ratings', 0);
    }

    public function test_rating_must_be_between_one_and_five(): void
    {
        [$customer, $product] = $this->deliveredPurchase();

        $this->actingAs($customer)->post(route('customer.ratings.store', $product), ['rating' => 6])
            ->assertSessionHasErrors('rating');
    }

    private function deliveredPurchase(): array
    {
        [$seller, $product] = $this->catalog();
        $customer = User::factory()->customer()->create();
        $order = Order::factory()->create(['customer_id' => $customer, 'seller_id' => $seller, 'status' => 'delivered']);
        $order->items()->create(['product_id' => $product->id, 'product_name' => 'Product', 'fulfillment_type' => 'ready_stock', 'quantity' => 1, 'unit_price' => 50, 'subtotal' => 50]);

        return [$customer, $product, $order];
    }

    private function catalog(): array
    {
        $seller = User::factory()->seller()->create();
        $profile = SellerProfile::create(['user_id' => $seller->id, 'slug' => 'rating-store-'.$seller->id, 'business_type' => 'craft', 'is_active' => true, 'approval_status' => 'approved']);
        $profile->translations()->create(['locale' => 'ar', 'name' => 'متجر التقييم']);
        $category = Category::factory()->create(['is_active' => true]);
        $category->translations()->create(['locale' => 'ar', 'name' => 'تصنيف']);
        $product = Product::factory()->create(['seller_id' => $seller, 'category_id' => $category, 'quantity' => 5, 'is_available' => true]);
        $product->translations()->create(['locale' => 'ar', 'name' => 'منتج للتقييم']);

        return [$seller, $product];
    }
}
