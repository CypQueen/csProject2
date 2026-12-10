<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NearbyDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_discover_stores_and_products_by_real_city_and_region(): void
    {
        $riyadh = $this->catalog('riyadh-store', 'متجر الرياض', 'الرياض', 'الرياض', 'منتج الرياض');
        $jeddah = $this->catalog('jeddah-store', 'متجر جدة', 'جدة', 'مكة المكرمة', 'منتج جدة');

        $this->get(route('nearby.index', ['city'=>'الرياض']))->assertOk()
            ->assertSee('متجر الرياض')->assertSee('منتج الرياض')
            ->assertDontSee('متجر جدة')->assertDontSee('منتج جدة');
        $this->get(route('nearby.index', ['region'=>'مكة المكرمة']))->assertOk()
            ->assertSee('متجر جدة')->assertSee('منتج جدة')->assertDontSee('متجر الرياض');
        $this->get(route('products.index', ['city'=>'الرياض']))->assertOk()
            ->assertSee('منتج الرياض')->assertDontSee('منتج جدة');
        $this->get(route('stores.index', ['region'=>'مكة المكرمة']))->assertOk()
            ->assertSee('متجر جدة')->assertDontSee('متجر الرياض');
    }

    public function test_inactive_stores_are_not_discoverable_and_location_input_is_validated(): void
    {
        [$seller, $store] = $this->catalog('inactive-store', 'متجر غير نشط', 'الرياض', 'الرياض', 'منتج مخفي');
        $store->update(['is_active'=>false]);

        $this->get(route('nearby.index', ['city'=>'الرياض']))->assertDontSee('متجر غير نشط')->assertDontSee('منتج مخفي');
        $this->get(route('nearby.index', ['city'=>str_repeat('x', 101)]))->assertSessionHasErrors('city');
    }

    private function catalog(string $slug, string $storeName, string $city, string $region, string $productName): array
    {
        $seller = User::factory()->seller()->create();
        $store = SellerProfile::create(['user_id'=>$seller->id,'slug'=>$slug,'business_type'=>'crafts','city'=>$city,'region'=>$region,'is_active'=>true,'approval_status'=>'approved']);
        $store->translations()->create(['locale'=>'ar','name'=>$storeName]);
        $category = Category::factory()->create(['is_active'=>true]);
        $category->translations()->create(['locale'=>'ar','name'=>'الحرف']);
        $product = Product::factory()->create(['seller_id'=>$seller->id,'category_id'=>$category->id,'slug'=>$slug.'-product','quantity'=>5,'is_available'=>true]);
        $product->translations()->create(['locale'=>'ar','name'=>$productName]);

        return [$seller, $store, $product];
    }
}
