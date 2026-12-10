<?php

namespace Tests\Feature;

use App\Actions\TransitionOrderStatus;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use App\Notifications\OrderCreatedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CommitteeFeedbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_automatically_creates_new_order_and_notifies_seller(): void
    {
        Notification::fake();
        [$seller, $product] = $this->catalog(stock: 4);
        $customer = User::factory()->customer()->create(['phone' => '0500000000']);
        $customer->cartItems()->create(['product_id' => $product->id, 'quantity' => 2]);

        $this->actingAs($customer)->post(route('checkout.store'), ['delivery_address' => 'Riyadh, Yasmin district, street 1', 'payment_method' => 'cash_on_delivery'])->assertRedirect(route('customer.orders.index'));

        $order = Order::firstOrFail();
        $this->assertSame(OrderStatus::New, $order->status);
        $this->assertSame($seller->id, $order->seller_id);
        $this->assertDatabaseHas('order_status_histories', ['order_id' => $order->id, 'status' => 'new']);
        Notification::assertSentTo($seller, OrderCreatedNotification::class);
    }

    public function test_last_units_can_only_be_purchased_once_and_no_partial_second_order_remains(): void
    {
        [, $product] = $this->catalog(stock: 1);
        $first = User::factory()->customer()->create();
        $second = User::factory()->customer()->create();
        $first->cartItems()->create(['product_id' => $product->id, 'quantity' => 1]);
        $second->cartItems()->create(['product_id' => $product->id, 'quantity' => 1]);
        $payload = ['delivery_address' => 'Riyadh, a complete delivery address', 'payment_method' => 'cash_on_delivery'];

        $this->actingAs($first)->post(route('checkout.store'), $payload)->assertRedirect(route('customer.orders.index'));
        $this->actingAs($second)->post(route('checkout.store'), $payload)->assertSessionHasErrors('cart');

        $this->assertSame(0, $product->fresh()->quantity);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('cart_items', ['user_id' => $second->id, 'product_id' => $product->id]);
    }

    public function test_zero_stock_is_visible_but_not_orderable_and_replenishment_restores_orderability(): void
    {
        [, $product] = $this->catalog(stock: 0);
        $customer = User::factory()->customer()->create();

        $this->get(route('products.show', $product))->assertOk()->assertSee(__('messages.out_of_stock'));
        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 1])->assertSessionHasErrors('quantity');
        $this->assertFalse($product->fresh()->isOrderableFor());

        $product->update(['quantity' => 10]);
        $this->assertTrue($product->fresh()->isOrderableFor());
        $this->post(route('cart.store', $product), ['quantity' => 2])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('cart_items', ['user_id' => $customer->id, 'product_id' => $product->id, 'quantity' => 2]);
    }

    public function test_order_status_flow_is_centralized_and_invalid_transitions_fail(): void
    {
        [$seller] = $this->catalog();
        $order = Order::factory()->create(['seller_id' => $seller, 'status' => 'new']);
        $action = app(TransitionOrderStatus::class);

        $action->execute($order, OrderStatus::Processing, $seller);
        $action->execute($order->fresh(), OrderStatus::Delivered, $seller);
        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
        $this->assertDatabaseHas('order_status_histories', ['order_id' => $order->id, 'status' => 'processing']);
        $this->assertDatabaseHas('order_status_histories', ['order_id' => $order->id, 'status' => 'delivered']);

        $this->expectException(ValidationException::class);
        $action->execute($order->fresh(), OrderStatus::Processing, $seller);
    }

    public function test_product_and_order_management_lists_are_paginated(): void
    {
        [$seller] = $this->catalog();
        $customer = User::factory()->customer()->create();
        Order::factory()->count(16)->create(['seller_id' => $seller, 'customer_id' => $customer]);

        $this->actingAs($seller)->get(route('seller.orders.index'))->assertOk()->assertViewHas('orders', fn ($orders) => $orders->perPage() === 15 && $orders->hasMorePages());
        $this->actingAs($customer)->get(route('customer.orders.index'))->assertOk()->assertViewHas('orders', fn ($orders) => $orders->perPage() === 12 && $orders->hasMorePages());
    }

    public function test_production_waits_for_the_seller_to_verify_the_deposit(): void
    {
        [$seller, $product] = $this->catalog();
        $seller->sellerProfile->update(['deposit_instructions' => 'Dedicated deposit instructions']);
        $this->get(route('stores.show', $seller->sellerProfile))->assertOk()->assertDontSee('Dedicated deposit instructions');
        $product->update(['fulfillment_type' => 'made_to_order', 'limits_production' => true, 'price' => 120]);
        $customer = User::factory()->customer()->create();
        $customer->cartItems()->create(['product_id' => $product->id, 'quantity' => 2]);

        $this->actingAs($customer)->get(route('checkout.create'))->assertOk()->assertSee('72.00')->assertSee('168.00');
        $this->post(route('checkout.store'), [
            'delivery_address' => 'Riyadh, complete delivery address',
            'payment_method' => 'cash_on_delivery',
        ])->assertRedirect(route('customer.orders.index'));

        $order = Order::firstOrFail();
        $this->assertSame('deposit_on_delivery', $order->payment_method);
        $this->assertSame('72.00', $order->deposit_amount);
        $this->assertSame(3, $product->fresh()->quantity);
        $this->get(route('customer.orders.show', $order))->assertOk()->assertSee('168.00')->assertSee('Dedicated deposit instructions');
        $this->patch(route('seller.orders.deposit', $order), ['deposit_reference' => 'REF-123'])->assertForbidden();

        $this->actingAs($seller)->get(route('seller.orders.show', $order))->assertOk()->assertSee('deposit_reference');
        $this->patch(route('seller.orders.status', $order), ['status' => 'processing'])->assertSessionHasErrors('status');
        $this->patch(route('seller.orders.deposit', $order), ['deposit_reference' => 'REF-123'])->assertSessionHasNoErrors();
        $this->patch(route('seller.orders.deposit', $order), ['deposit_reference' => 'REF-456'])->assertSessionHasErrors('deposit_reference');
        $this->assertSame('REF-123', $order->fresh()->deposit_reference);
        $this->patch(route('seller.orders.status', $order), ['status' => 'processing'])->assertSessionHasNoErrors();
        $this->assertSame(OrderStatus::Processing, $order->fresh()->status);
    }

    public function test_orders_reserve_units_until_they_are_cancelled_or_the_deposit_expires(): void
    {
        [$seller, $product] = $this->catalog(stock: 20);
        $first = User::factory()->customer()->create();
        $second = User::factory()->customer()->create();
        $first->cartItems()->create(['product_id' => $product->id, 'quantity' => 20]);
        $second->cartItems()->create(['product_id' => $product->id, 'quantity' => 1]);
        $payload = ['delivery_address' => 'Riyadh, complete delivery address', 'payment_method' => 'cash_on_delivery'];

        $this->actingAs($first)->post(route('checkout.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::firstOrFail();
        $this->assertTrue($order->awaitsDeposit());
        $this->actingAs($second)->post(route('checkout.store'), $payload)->assertSessionHasErrors('cart');
        $this->assertSame(0, $product->fresh()->quantity);

        $this->travel(25)->hours();
        $this->actingAs($seller)->patch(route('seller.orders.deposit', $order), ['deposit_reference' => 'LATE'])->assertSessionHasErrors('deposit_reference');
        $this->artisan('orders:expire-deposits')->assertSuccessful();
        $this->artisan('orders:expire-deposits')->assertSuccessful();
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(20, $product->fresh()->quantity);

        $this->actingAs($second)->post(route('checkout.store'), $payload)->assertSessionHasNoErrors();
        $secondOrder = Order::where('customer_id', $second->id)->firstOrFail();
        $this->assertFalse($secondOrder->requiresDeposit());
        $this->patch(route('customer.orders.cancel', $secondOrder))->assertSessionHasNoErrors();
        $this->assertSame(20, $product->fresh()->quantity);
    }

    private function catalog(int $stock = 5): array
    {
        $seller = User::factory()->seller()->create();
        $profile = SellerProfile::create(['user_id' => $seller->id, 'slug' => 'committee-store-'.$seller->id, 'business_type' => 'home business', 'is_active' => true, 'approval_status' => 'approved']);
        $profile->translations()->create(['locale' => 'ar', 'name' => 'متجر اللجنة']);
        $category = Category::factory()->create(['is_active' => true]);
        $category->translations()->create(['locale' => 'ar', 'name' => 'تصنيف']);
        $product = Product::factory()->create(['seller_id' => $seller, 'category_id' => $category, 'quantity' => $stock, 'is_available' => true]);
        $product->translations()->create(['locale' => 'ar', 'name' => 'منتج']);

        return [$seller, $product];
    }
}
