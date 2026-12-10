<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderInvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_open_a_localized_printable_invoice_for_owned_order(): void
    {
        [$customer, $seller, $order] = $this->order();

        $this->actingAs($customer)->get(route('customer.orders.show', $order))
            ->assertOk()->assertSee(__('invoice.print'))
            ->assertSee(route('orders.invoice', $order), false);

        $this->get(route('orders.invoice', $order))->assertOk()
            ->assertSee('فاتورة الطلب')->assertSee($order->order_number)
            ->assertSee('منتج مصنوع يدويًا')->assertSee('window.print()', false);
    }

    public function test_invoice_access_is_limited_to_customer_seller_and_admin(): void
    {
        [$customer, $seller, $order] = $this->order();
        $outsider = User::factory()->customer()->create();
        $otherSeller = User::factory()->seller()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($outsider)->get(route('orders.invoice', $order))->assertForbidden();
        $this->actingAs($otherSeller)->get(route('orders.invoice', $order))->assertForbidden();
        $this->actingAs($seller)->get(route('orders.invoice', $order))->assertOk();
        $this->actingAs($admin)->get(route('orders.invoice', $order))->assertOk();
    }

    private function order(): array
    {
        $customer = User::factory()->customer()->create(['name'=>'سارة']);
        $seller = User::factory()->seller()->create(['name'=>'نورة']);
        $profile = SellerProfile::create(['user_id'=>$seller->id,'slug'=>'invoice-store','business_type'=>'crafts','is_active'=>true,'approval_status'=>'approved']);
        $profile->translations()->create(['locale'=>'ar','name'=>'متجر الحرف']);
        $order = Order::factory()->create(['customer_id'=>$customer->id,'seller_id'=>$seller->id,'total_amount'=>150,'payment_method'=>'cash_on_delivery','delivery_address'=>'الرياض','delivery_phone'=>'0500000000']);
        $order->items()->create(['product_name'=>'منتج مصنوع يدويًا','quantity'=>2,'unit_price'=>75,'subtotal'=>150,'fulfillment_type'=>'ready_stock']);

        return [$customer, $seller, $order];
    }
}
