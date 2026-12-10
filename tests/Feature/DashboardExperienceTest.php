<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\DashboardDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardExperienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_dashboard_statistics_are_scoped_to_the_customer(): void
    {
        $customer = User::factory()->customer()->create();
        $other = User::factory()->customer()->create();
        $seller = $this->seller();
        Order::factory()->count(2)->create(['customer_id' => $customer, 'seller_id' => $seller, 'status' => OrderStatus::Processing]);
        Order::factory()->count(3)->create(['customer_id' => $other, 'seller_id' => $seller]);

        $data = app(DashboardDataService::class)->customer($customer);

        $this->assertSame(2, $data['stats']['orders']);
        $this->assertSame(2, $data['stats']['processing']);
        $this->actingAs($customer)->get(route('customer.dashboard'))->assertOk()->assertSee(__('dashboard.customer_title'));
    }

    public function test_seller_dashboard_never_includes_another_sellers_orders(): void
    {
        $seller = $this->seller();
        $other = $this->seller();
        $customer = User::factory()->customer()->create();
        Order::factory()->create(['customer_id' => $customer, 'seller_id' => $seller, 'status' => OrderStatus::Delivered, 'total_amount' => 125]);
        Order::factory()->create(['customer_id' => $customer, 'seller_id' => $other, 'status' => OrderStatus::Delivered, 'total_amount' => 900]);

        $data = app(DashboardDataService::class)->seller($seller, '30');

        $this->assertSame(1, $data['stats']['orders']);
        $this->assertSame(125.0, $data['stats']['revenue']);
        $this->actingAs($seller)->get(route('seller.dashboard', ['period' => '7']))->assertOk()->assertSee(__('dashboard.period_7'));
    }

    public function test_admin_dashboard_uses_platform_wide_real_aggregates(): void
    {
        $admin = User::factory()->admin()->create();
        $seller = $this->seller();
        $customer = User::factory()->customer()->create();
        Order::factory()->create(['customer_id' => $customer, 'seller_id' => $seller, 'status' => OrderStatus::Delivered, 'total_amount' => 250]);

        $data = app(DashboardDataService::class)->admin('30');

        $this->assertSame(1, $data['stats']['orders']);
        $this->assertSame(250.0, $data['stats']['revenue']);
        $this->assertSame(3, $data['stats']['users']);
        $this->actingAs($admin)->get(route('admin.dashboard', ['period' => '12m']))->assertOk()->assertSee(__('dashboard.period_12m'));
    }

    public function test_invalid_dashboard_periods_fall_back_safely(): void
    {
        $seller = $this->seller();
        $admin = User::factory()->admin()->create();

        $this->actingAs($seller)->get(route('seller.dashboard', ['period' => 'invalid']))->assertOk();
        $this->actingAs($admin)->get(route('admin.dashboard', ['period' => 'invalid']))->assertOk();
    }

    private function seller(): User
    {
        $seller = User::factory()->seller()->create();
        SellerProfile::create(['user_id' => $seller->id, 'slug' => fake()->unique()->slug(), 'business_type' => 'Crafts', 'approval_status' => 'approved', 'is_active' => true]);
        return $seller;
    }
}
