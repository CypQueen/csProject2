<?php

namespace Tests\Feature;

use App\Actions\TransitionOrderStatus;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LocalizationAndOrdersTest extends TestCase
{
    use RefreshDatabase;

    public function test_translation_uses_locale_and_falls_back_to_arabic(): void
    {
        $c = Category::factory()->create();
        $c->translations()->createMany([['locale' => 'ar', 'name' => 'عربي'], ['locale' => 'en', 'name' => 'English']]);
        $this->assertSame('English', $c->translated('name', 'en'));
        $c->translations()->where('locale', 'en')->delete();
        $c->unsetRelation('translations');
        $this->assertSame('عربي', $c->translated('name', 'en'));
    }

    public function test_translation_locale_is_unique_per_parent(): void
    {
        $this->expectException(QueryException::class);
        $c = Category::factory()->create();
        $c->translations()->create(['locale' => 'ar', 'name' => 'واحد']);
        $c->translations()->create(['locale' => 'ar', 'name' => 'اثنان']);
    }

    public function test_invalid_locale_is_rejected_and_english_switches_direction(): void
    {
        $this->post('/locale/fr')->assertNotFound();
        $this->post('/locale/en')->assertRedirect();
        $this->get('/')->assertSee('lang="en"', false)->assertSee('dir="ltr"', false);
    }

    public function test_valid_status_transition_creates_history_and_notifies_customer(): void
    {
        $seller = $this->seller();
        $customer = User::factory()->customer()->create();
        $order = Order::factory()->create(['seller_id' => $seller, 'customer_id' => $customer, 'status' => OrderStatus::New]);
        app(TransitionOrderStatus::class)->execute($order, OrderStatus::Processing, $seller);
        $this->assertSame(OrderStatus::Processing, $order->fresh()->status);
        $this->assertDatabaseHas('order_status_histories', ['order_id' => $order->id, 'status' => 'processing']);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_invalid_status_transition_is_rejected(): void
    {
        $seller = $this->seller();
        $order = Order::factory()->create(['seller_id' => $seller, 'status' => OrderStatus::Delivered]);
        $this->expectException(ValidationException::class);
        app(TransitionOrderStatus::class)->execute($order, OrderStatus::Processing, $seller);
    }

    private function seller(): User
    {
        $u = User::factory()->seller()->create();
        SellerProfile::create(['user_id' => $u->id, 'slug' => 'seller-'.$u->id, 'business_type' => 'craft', 'is_active' => true]);

        return $u;
    }
}
