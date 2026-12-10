<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Occasion;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicOccasionExperienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_occasions_are_discoverable_from_home_catalog_and_detail_page(): void
    {
        [$occasion, $product] = $this->catalog();

        $this->get(route('home'))->assertOk()->assertSee('تسوق حسب المناسبة')->assertSee(route('occasions.show', $occasion), false);
        $this->get(route('occasions.index'))->assertOk()->assertSee('التخرج')->assertSee('1 منتج');
        $this->get(route('occasions.show', $occasion))->assertOk()->assertSee('منتج المناسبة');
        $this->get(route('products.index', ['occasion'=>$occasion->slug]))->assertOk()->assertSee('منتج المناسبة')->assertSee('التخرج');
        $this->get(route('products.show', $product))->assertOk()->assertSee(route('occasions.show', $occasion), false);
    }

    public function test_inactive_occasions_are_not_publicly_accessible(): void
    {
        $occasion = Occasion::create(['slug'=>'hidden-event','is_active'=>false,'sort_order'=>1]);
        $occasion->translations()->create(['locale'=>'ar','name'=>'مناسبة مخفية']);

        $this->get(route('occasions.show', $occasion))->assertNotFound();
        $this->get(route('occasions.index'))->assertDontSee('مناسبة مخفية');
    }

    private function catalog(): array
    {
        $seller = User::factory()->seller()->create();
        $profile = SellerProfile::create(['user_id'=>$seller->id,'slug'=>'occasion-store','business_type'=>'gifts','is_active'=>true,'approval_status'=>'approved']);
        $profile->translations()->create(['locale'=>'ar','name'=>'متجر الهدايا']);
        $category = Category::factory()->create(['is_active'=>true]);
        $category->translations()->create(['locale'=>'ar','name'=>'الهدايا']);
        $product = Product::factory()->create(['seller_id'=>$seller->id,'category_id'=>$category->id,'slug'=>'occasion-product','quantity'=>5,'is_available'=>true]);
        $product->translations()->create(['locale'=>'ar','name'=>'منتج المناسبة']);
        $occasion = Occasion::create(['slug'=>'graduation','is_active'=>true,'sort_order'=>1]);
        $occasion->translations()->create(['locale'=>'ar','name'=>'التخرج','description'=>'منتجات لحفل التخرج']);
        $occasion->products()->attach($product);

        return [$occasion, $product];
    }
}
