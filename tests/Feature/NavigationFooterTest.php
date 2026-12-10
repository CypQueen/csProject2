<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NavigationFooterTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_navigation_footer_and_information_pages_are_bilingual(): void
    {
        $this->get('/')->assertOk()
            ->assertSee(route('categories.index'), false)
            ->assertSee(route('search'), false)
            ->assertSee(route('register', ['account_type' => 'seller']), false)
            ->assertSee(route('pages.show', 'privacy'), false)
            ->assertSee('ابدأ البيع');

        $this->get(route('pages.show', 'about'))->assertOk()->assertSee('من نحن');
        $this->get(route('categories.index'))->assertOk();
        $this->get(route('search', ['q' => 'craft']))->assertOk()->assertSee('نتائج البحث');
        $this->withSession(['locale' => 'en'])->get(route('pages.show', 'about'))->assertOk()->assertSee('About Homemade')->assertSee('dir="ltr"', false);
    }

    public function test_customer_navigation_uses_real_cart_count_and_customer_links(): void
    {
        $customer = User::factory()->customer()->create();
        $seller = User::factory()->seller()->create();
        SellerProfile::create(['user_id' => $seller->id, 'slug' => 'nav-store', 'business_type' => 'craft', 'is_active' => true, 'approval_status' => 'approved']);
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create(['seller_id' => $seller->id, 'category_id' => $category->id, 'quantity' => 8]);
        $customer->cartItems()->create(['product_id' => $product->id, 'quantity' => 3]);

        $this->actingAs($customer)->get('/')->assertOk()
            ->assertSee(route('customer.orders.index'), false)
            ->assertSee(route('customer.wishlist.index'), false)
            ->assertSee(route('customer.addresses.index'), false)
            ->assertSee('>3</span>', false);
    }

    public function test_seller_and_admin_account_menus_stay_navigation_focused(): void
    {
        $seller = User::factory()->seller()->create();
        $profile = SellerProfile::create(['user_id' => $seller->id, 'slug' => 'approved-store', 'business_type' => 'craft', 'is_active' => true, 'approval_status' => 'approved']);
        $this->actingAs($seller)->get('/')->assertOk()->assertSee(route('seller.dashboard'), false)->assertSee(route('stores.show', $profile), false)->assertDontSee(route('seller.products.index'), false);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/')->assertOk()->assertSee(route('admin.dashboard'), false)->assertDontSee(route('admin.products.index'), false);
    }
}
