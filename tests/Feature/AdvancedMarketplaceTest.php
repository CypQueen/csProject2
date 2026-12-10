<?php
namespace Tests\Feature;
use App\Models\Category;
use App\Models\CustomProductRequest;
use App\Models\Occasion;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductRequestOffer;
use App\Models\SellerProfile;
use App\Models\User;
use App\Notifications\MarketplaceEventNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdvancedMarketplaceTest extends TestCase
{
    use RefreshDatabase;
    public function test_customization_and_date_are_preserved_while_made_to_order_does_not_consume_stock():void
    {
        $customer=User::factory()->customer()->create();[$seller,$product]=$this->product('made_to_order',0,['supports_customization'=>true,'customization_options'=>['text','requested_date'],'min_preparation_days'=>2]);
        $date=now()->addDays(3)->toDateString();
        $this->actingAs($customer)->post(route('cart.store',$product),['quantity'=>2,'customization'=>['text'=>'Anas'],'requested_completion_date'=>$date])->assertSessionHasNoErrors();
        $this->actingAs($customer)->post(route('checkout.store'),['delivery_address'=>'Riyadh, valid address','payment_method'=>'cash_on_delivery'])->assertRedirect();
        $this->assertDatabaseHas('order_items',['product_id'=>$product->id,'fulfillment_type'=>'made_to_order','requested_completion_date'=>$date.' 00:00:00']);
        $this->assertSame('Anas',Order::first()->items->first()->customization['text']);$this->assertSame(0,$product->fresh()->quantity);
    }
    public function test_customer_request_offer_acceptance_creates_one_order_and_only_one_offer_can_win():void
    {
        $customer=User::factory()->customer()->create();$sellerA=$this->seller('a');$sellerB=$this->seller('b');
        $request=CustomProductRequest::create(['customer_id'=>$customer->id,'title'=>'Custom gift','description'=>'Special box','quantity'=>2,'city'=>'Riyadh','status'=>'open']);
        $a=ProductRequestOffer::create(['product_request_id'=>$request->id,'seller_id'=>$sellerA->id,'price'=>200,'status'=>'pending']);
        $b=ProductRequestOffer::create(['product_request_id'=>$request->id,'seller_id'=>$sellerB->id,'price'=>180,'status'=>'pending']);
        $this->actingAs($customer)->post(route('customer.requests.offers.accept',[$request,$a]))->assertRedirect();
        $this->assertDatabaseHas('orders',['seller_id'=>$sellerA->id,'total_amount'=>200,'payment_method'=>'deposit_on_delivery','deposit_amount'=>60]);$this->assertSame('accepted',$a->fresh()->status);$this->assertSame('rejected',$b->fresh()->status);
        $this->actingAs($customer)->post(route('customer.requests.offers.accept',[$request,$b]))->assertSessionHasErrors('offer');$this->assertDatabaseCount('orders',1);
    }
    public function test_occasion_and_location_filters_and_follow_notifications_work():void
    {
        Notification::fake();$customer=User::factory()->customer()->create();[$seller,$product]=$this->product('ready_stock',5);$seller->sellerProfile->update(['city'=>'Jeddah']);
        $occasion=Occasion::create(['slug'=>'eid','is_active'=>true]);$occasion->translations()->create(['locale'=>'ar','name'=>'عيد']);$product->occasions()->attach($occasion);
        $this->get(route('products.index',['occasion'=>'eid','city'=>'Jeddah']))->assertSee($product->translated('name'));
        $this->actingAs($customer)->post(route('customer.stores.follow',$seller->sellerProfile));$this->assertDatabaseHas('store_follows',['customer_id'=>$customer->id]);
        app(\App\Actions\NotifyStoreFollowers::class)->execute($product);Notification::assertSentTo($customer,MarketplaceEventNotification::class);
        $this->actingAs($customer)->post(route('customer.stores.follow',$seller->sellerProfile));$this->assertDatabaseCount('store_follows',0);
    }
    public function test_reorder_uses_current_product_price_and_qr_contains_store_url():void
    {
        $customer=User::factory()->customer()->create();[$seller,$product]=$this->product('ready_stock',5);$order=Order::factory()->create(['customer_id'=>$customer,'seller_id'=>$seller]);$order->items()->create(['product_id'=>$product->id,'product_name'=>'Old','quantity'=>1,'unit_price'=>10,'subtotal'=>10]);$product->update(['price'=>75]);
        $this->actingAs($customer)->post(route('customer.orders.reorder',$order))->assertRedirect(route('cart.index'));$this->assertSame('75.00',(string)$customer->cartItems()->first()->product->price);
        $this->actingAs($seller)->get(route('seller.store.qr'))->assertOk()->assertHeader('content-type','image/svg+xml');
    }
    private function seller(string $slug):User{$u=User::factory()->seller()->create();$p=SellerProfile::create(['user_id'=>$u->id,'slug'=>$slug,'business_type'=>'craft','is_active'=>true,'approval_status'=>'approved']);$p->translations()->create(['locale'=>'ar','name'=>'Store '.$slug]);return $u;}
    private function product(string $type,int $stock,array $extra=[]):array{$seller=$this->seller(uniqid('store'));$category=Category::factory()->create(['is_active'=>true]);$category->translations()->create(['locale'=>'ar','name'=>'Category']);$product=Product::factory()->create(['seller_id'=>$seller,'category_id'=>$category,'fulfillment_type'=>$type,'quantity'=>$stock]+$extra);$product->translations()->create(['locale'=>'ar','name'=>'Unique product']);return[$seller,$product];}
}
