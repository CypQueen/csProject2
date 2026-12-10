<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_areas_are_protected(): void
    {
        $customer = User::factory()->customer()->create();
        $seller = $this->seller();
        $this->actingAs($customer)->get('/seller')->assertForbidden();
        $this->actingAs($customer)->get('/admin')->assertForbidden();
        $this->actingAs($seller)->get('/admin')->assertForbidden();
        $this->actingAs($seller)->get(route('seller.reports'))->assertOk();
    }

    public function test_seller_cannot_edit_another_sellers_product(): void
    {
        $owner = $this->seller();
        $other = $this->seller();
        $product = $this->product($owner);
        $this->actingAs($other)->get(route('seller.products.edit', $product))->assertForbidden();
    }

    public function test_order_access_is_scoped_to_owner(): void
    {
        $customer = User::factory()->customer()->create();
        $other = User::factory()->customer()->create();
        $seller = $this->seller();
        $order = Order::factory()->create(['customer_id' => $customer, 'seller_id' => $seller]);
        $this->actingAs($other)->get(route('customer.orders.show', $order))->assertForbidden();
        $otherSeller = $this->seller();
        $this->actingAs($otherSeller)->get(route('seller.orders.show', $order))->assertForbidden();
    }

    public function test_admin_access_and_self_deactivation_guard(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->get(route('admin.reports'))->assertOk();
        $this->patch(route('admin.users.status', $admin))->assertStatus(422);
    }

    private function seller(): User
    {
        $u = User::factory()->seller()->create();
        SellerProfile::create(['user_id' => $u->id, 'slug' => 'store-'.$u->id, 'business_type' => 'craft', 'is_active' => true]);

        return $u;
    }

    private function product(User $s): Product
    {
        $c = Category::factory()->create();

        return Product::factory()->create(['seller_id' => $s, 'category_id' => $c]);
    }
}
