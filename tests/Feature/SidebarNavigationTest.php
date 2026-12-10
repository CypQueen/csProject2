<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_sidebar_is_role_specific_and_arabic_first(): void
    {
        $customer = User::factory()->customer()->create(['status' => AccountStatus::Active]);

        $this->actingAs($customer)->get(route('customer.dashboard'))
            ->assertOk()
            ->assertSee('تنقل لوحة التحكم')
            ->assertSeeInOrder(['لوحة التحكم', 'التسوق', 'السلة', 'طلباتي', 'المفضلة', 'الإشعارات', 'العناوين', 'حسابي'])
            ->assertDontSee('إدارة المستخدمين')
            ->assertDontSee('المخزون');
    }

    public function test_seller_sidebar_has_grouped_workflow_without_accept_order(): void
    {
        $seller = User::factory()->seller()->create(['status' => AccountStatus::Active, 'locale' => 'en']);
        SellerProfile::create(['user_id' => $seller->id, 'slug' => 'sidebar-store', 'business_type' => 'craft', 'is_active' => true]);

        $this->actingAs($seller)->withSession(['locale' => 'en'])->get(route('seller.dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['Dashboard', 'Orders', 'Products', 'Inventory', 'My store', 'Reports', 'Notifications', 'Account'])
            ->assertSee(route('seller.orders.index', ['status' => 'new']), false)
            ->assertDontSee('Accept Order');
    }

    public function test_admin_sidebar_uses_existing_named_routes_and_role_filters(): void
    {
        $admin = User::factory()->admin()->create(['status' => AccountStatus::Active, 'locale' => 'en']);

        $this->actingAs($admin)->withSession(['locale' => 'en'])->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['Dashboard', 'User management', 'Store management', 'Category management', 'Product management', 'Order management', 'Content management', 'Reports & analytics', 'Activity log', 'Notifications', 'System settings', 'Account'])
            ->assertSee('role=seller&amp;approval=pending', false)
            ->assertDontSee('My orders');
    }

    public function test_active_group_stays_open_and_current_link_is_accessible(): void
    {
        $seller = User::factory()->seller()->create(['status' => AccountStatus::Active, 'locale' => 'en']);
        SellerProfile::create(['user_id' => $seller->id, 'slug' => 'active-store', 'business_type' => 'craft', 'is_active' => true]);

        $this->actingAs($seller)->withSession(['locale' => 'en'])
            ->get(route('seller.orders.index', ['status' => 'processing']))
            ->assertOk()
            ->assertSee('side-nav-group is-active', false)
            ->assertSee(' open ', false)
            ->assertSee('aria-current="page"', false);
    }
}
