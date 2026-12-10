<?php
namespace App\Actions;
use App\Enums\OrderStatus;
use App\Models\CustomProductRequest;
use App\Models\Order;
use App\Models\ProductRequestOffer;
use App\Models\User;
use App\Notifications\OrderCreatedNotification;
use App\Notifications\MarketplaceEventNotification;
use App\Services\OrderNumberGenerator;
use App\Services\OrderDeposit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class AcceptProductRequestOffer
{
    public function __construct(private OrderNumberGenerator $numbers) {}
    public function execute(CustomProductRequest $request, ProductRequestOffer $offer, User $customer): Order
    {
        return DB::transaction(function () use ($request, $offer, $customer) {
            $request = CustomProductRequest::lockForUpdate()->findOrFail($request->id);
            $offer = ProductRequestOffer::lockForUpdate()->findOrFail($offer->id);
            if ($request->customer_id !== $customer->id || $offer->product_request_id !== $request->id || $request->status !== 'open' || ProductRequestOffer::where('product_request_id',$request->id)->where('status','accepted')->exists()) throw ValidationException::withMessages(['offer'=>__('advanced.offer_no_longer_available')]);
            $seller = $offer->seller()->with('sellerProfile')->firstOrFail();
            if (! $seller->isActive() || ! $seller->sellerProfile?->is_active || $seller->sellerProfile->approval_status !== 'approved') throw ValidationException::withMessages(['offer'=>__('advanced.seller_unavailable')]);
            $order = Order::create(['order_number'=>$this->numbers->next(),'customer_id'=>$customer->id,'seller_id'=>$seller->id,'order_date'=>now(),'total_amount'=>$offer->price,'status'=>OrderStatus::New,'delivery_address'=>collect([$request->city,$request->region])->filter()->join(', '),'delivery_phone'=>$customer->phone,'customer_note'=>$request->description,'payment_method'=>'deposit_on_delivery','deposit_amount'=>OrderDeposit::format(OrderDeposit::amount(OrderDeposit::halalas($offer->price)))]);
            $order->items()->create(['product_name'=>$request->title,'fulfillment_type'=>'made_to_order','quantity'=>$request->quantity,'unit_price'=>number_format((float)$offer->price/max(1,$request->quantity),2,'.',''),'subtotal'=>$offer->price,'customization'=>['request_id'=>$request->id,'seller_message'=>$offer->message],'customization_reference_path'=>$request->reference_image_path,'requested_completion_date'=>$offer->expected_completion_date ?? $request->requested_date,'preparation_days'=>$offer->preparation_days]);
            $order->histories()->create(['changed_by'=>$customer->id,'status'=>OrderStatus::New]);
            $offer->update(['status'=>'accepted','accepted_at'=>now(),'order_id'=>$order->id]);
            ProductRequestOffer::where('product_request_id',$request->id)->whereKeyNot($offer->id)->where('status','pending')->update(['status'=>'rejected']);
            $request->update(['status'=>'awarded']);
            $seller->notify(new OrderCreatedNotification($order,'seller'));
            $customer->notify(new MarketplaceEventNotification('notifications.request_awarded',route('customer.orders.show',$order),['order_number'=>$order->order_number]));
            return $order;
        }, 3);
    }
}
