<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BreadcrumbTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_does_not_render_a_redundant_breadcrumb(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('aria-label="مسار التنقل"', false);
    }

    public function test_statistical_dashboard_does_not_render_a_breadcrumb(): void
    {
        $admin = User::factory()->admin()->create(['status' => AccountStatus::Active]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('aria-label="مسار التنقل"', false);
    }

    public function test_dashboard_list_hides_breadcrumb_and_create_starts_from_dashboard(): void
    {
        $admin = User::factory()->admin()->create(['status' => AccountStatus::Active, 'locale' => 'en']);

        $this->actingAs($admin)
            ->withSession(['locale' => 'en'])
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertDontSee('aria-label="Breadcrumb"', false);

        $this->actingAs($admin)
            ->withSession(['locale' => 'en'])
            ->get(route('admin.products.create'))
            ->assertOk()
            ->assertSee('aria-label="Breadcrumb"', false)
            ->assertSeeInOrder(['Dashboard', 'Products', 'Add product'])
            ->assertSee('href="'.route('admin.products.index').'"', false);
    }

    public function test_dynamic_product_routes_show_the_translated_name_instead_of_the_slug(): void
    {
        [$seller, $product] = $this->productWithTranslations();

        $this->actingAs($seller)
            ->withSession(['locale' => 'ar'])
            ->get(route('seller.products.edit', $product))
            ->assertOk()
            ->assertSee('aria-label="مسار التنقل"', false)
            ->assertSeeInOrder(['لوحة التحكم', 'منتجاتي', 'منتج تجريبي', 'تعديل'])
            ->assertDontSee('>'.$product->slug.'<', false)
            ->assertSee('dir="rtl"', false);
    }

    public function test_dynamic_admin_user_route_uses_the_bound_records_name(): void
    {
        $admin = User::factory()->admin()->create(['status' => AccountStatus::Active, 'locale' => 'en']);
        $customer = User::factory()->customer()->create(['name' => 'Horizon Customer']);

        $this->actingAs($admin)
            ->withSession(['locale' => 'en'])
            ->get(route('admin.users.show', $customer))
            ->assertOk()
            ->assertSeeInOrder(['Dashboard', 'Users', 'Horizon Customer'])
            ->assertDontSee('>'.$customer->id.'<', false)
            ->assertSee('dir="ltr"', false);
    }

    public function test_public_pages_do_not_render_dashboard_breadcrumbs(): void
    {
        [, $product] = $this->productWithTranslations();

        $this->withSession(['locale' => 'en'])
            ->get(route('products.show', $product))
            ->assertOk()
            ->assertDontSee('aria-label="Breadcrumb"', false);
    }

    /** @return array{User, Product} */
    private function productWithTranslations(): array
    {
        $seller = User::factory()->seller()->create(['status' => AccountStatus::Active]);
        $store = SellerProfile::create([
            'user_id' => $seller->id,
            'slug' => 'sample-store',
            'business_type' => 'craft',
            'is_active' => true,
        ]);
        $store->translations()->createMany([
            ['locale' => 'ar', 'name' => 'متجر تجريبي', 'description' => 'وصف'],
            ['locale' => 'en', 'name' => 'Sample Store', 'description' => 'Description'],
        ]);

        $category = Category::factory()->create();
        $category->translations()->createMany([
            ['locale' => 'ar', 'name' => 'تصنيف تجريبي'],
            ['locale' => 'en', 'name' => 'Sample Category'],
        ]);

        $product = Product::factory()->create([
            'seller_id' => $seller->id,
            'category_id' => $category->id,
            'slug' => 'internal-product-slug',
        ]);
        $product->translations()->createMany([
            ['locale' => 'ar', 'name' => 'منتج تجريبي', 'description' => 'وصف'],
            ['locale' => 'en', 'name' => 'Sample Product', 'description' => 'Description'],
        ]);

        return [$seller, $product];
    }
}
