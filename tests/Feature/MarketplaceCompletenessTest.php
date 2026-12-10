<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketplaceCompletenessTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_manages_owned_addresses_and_default_address(): void
    {
        $customer = User::factory()->customer()->create();
        $other = User::factory()->customer()->create();
        $payload = ['label' => 'Home', 'recipient_name' => 'Customer', 'phone' => '0500000000', 'city' => 'Riyadh', 'district' => 'Yasmin', 'street' => 'King Street', 'is_default' => 1];
        $this->actingAs($customer)->post(route('customer.addresses.store'), $payload)->assertRedirect();
        $address = $customer->addresses()->firstOrFail();
        $this->assertTrue($address->is_default);
        $this->actingAs($other)->delete(route('customer.addresses.destroy', $address))->assertForbidden();
        $this->assertDatabaseHas('addresses', ['id' => $address->id]);
    }

    public function test_customer_can_toggle_wishlist_but_seller_cannot(): void
    {
        [$seller, $product] = $this->catalog();
        $customer = User::factory()->customer()->create();
        $this->actingAs($customer)->post(route('customer.wishlist.toggle', $product))->assertRedirect();
        $this->assertDatabaseHas('wishlists', ['user_id' => $customer->id, 'product_id' => $product->id]);
        $this->post(route('customer.wishlist.toggle', $product))->assertRedirect();
        $this->assertDatabaseMissing('wishlists', ['user_id' => $customer->id, 'product_id' => $product->id]);
        $this->actingAs($seller)->post(route('customer.wishlist.toggle', $product))->assertForbidden();
    }

    public function test_wishlist_toggle_returns_instant_ui_payload_for_json_requests(): void
    {
        [, $product] = $this->catalog();
        $customer = User::factory()->customer()->create();

        $this->actingAs($customer)->postJson(route('customer.wishlist.toggle', $product))
            ->assertOk()
            ->assertJson(['active' => true, 'message' => __('features.added_to_wishlist')]);

        $this->postJson(route('customer.wishlist.toggle', $product))
            ->assertOk()
            ->assertJson(['active' => false, 'message' => __('features.removed_from_wishlist')]);
    }

    public function test_customer_can_cancel_only_a_new_owned_order(): void
    {
        [$seller] = $this->catalog();
        $customer = User::factory()->customer()->create();
        $order = Order::factory()->create(['customer_id' => $customer, 'seller_id' => $seller, 'status' => 'new']);
        $this->actingAs($customer)->patch(route('customer.orders.cancel', $order))->assertRedirect();
        $this->assertSame('cancelled', $order->fresh()->status->value);
        $this->assertDatabaseHas('order_status_histories', ['order_id' => $order->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $customer->id, 'action' => 'order.status_changed']);
        $processing = Order::factory()->create(['customer_id' => $customer, 'seller_id' => $seller, 'status' => 'processing']);
        $this->patch(route('customer.orders.cancel', $processing))->assertForbidden();
    }

    public function test_admin_approval_controls_public_selling_and_is_audited(): void
    {
        [$seller, $product] = $this->catalog('pending');
        $admin = User::factory()->admin()->create();
        $this->get(route('products.show', $product))->assertNotFound();
        $this->actingAs($admin)->patch(route('admin.sellers.approval', $seller), ['status' => 'approved'])->assertRedirect();
        $this->assertDatabaseHas('seller_profiles', ['user_id' => $seller->id, 'approval_status' => 'approved']);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $admin->id, 'action' => 'seller.approval_changed']);
        $this->get(route('products.show', $product))->assertOk();
    }

    private function catalog(string $approval = 'approved'): array
    {
        $seller = User::factory()->seller()->create();
        $profile = SellerProfile::create(['user_id' => $seller->id, 'slug' => 'store-'.$seller->id, 'business_type' => 'craft', 'is_active' => true, 'approval_status' => $approval]);
        $profile->translations()->create(['locale' => 'ar', 'name' => 'متجر']);
        $category = Category::factory()->create(['is_active' => true]);
        $category->translations()->create(['locale' => 'ar', 'name' => 'تصنيف']);
        $product = Product::factory()->create(['seller_id' => $seller, 'category_id' => $category, 'quantity' => 5, 'is_available' => true]);
        $product->translations()->create(['locale' => 'ar', 'name' => 'منتج']);

        return [$seller, $product];
    }
}
