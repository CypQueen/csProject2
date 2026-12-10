<?php

namespace App\Actions;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\OrderCreatedNotification;
use App\Services\OrderDeposit;
use App\Services\OrderNumberGenerator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutCart
{
    public function __construct(private OrderNumberGenerator $numbers) {}

    public function execute(User $customer, array $data): Collection
    {
        return DB::transaction(function () use ($customer, $data) {
            User::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            if (! empty($data['address_id'])) {
                $address = $customer->addresses()->findOrFail($data['address_id']);
                $data['delivery_address'] = $address->formatted();
                $data['delivery_phone'] = $address->phone;
            }
            $cart = $customer->cartItems()->lockForUpdate()->get();
            if ($cart->isEmpty()) {
                throw ValidationException::withMessages(['cart' => __('messages.cart_empty')]);
            }
            $products = Product::query()->with(['translations', 'seller', 'seller.sellerProfile', 'category'])->whereIn('id', $cart->pluck('product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $groups = [];
            foreach ($cart as $item) {
                $p = $products->get($item->product_id);
                if (! $p || ! $p->isOrderableFor($item->quantity)) {
                    throw ValidationException::withMessages(['cart' => __('messages.insufficient_stock')]);
                }
                $item->setRelation('product', $p);
                $groups[$p->seller_id][] = $item;
            }
            $orders = collect();
            foreach ($groups as $sellerId => $lines) {
                $totalInHalalas = collect($lines)->sum(OrderDeposit::lineTotal(...));
                $deposit = OrderDeposit::requiredFor($lines) ? OrderDeposit::amount($totalInHalalas) : 0;
                $order = Order::create([
                    'order_number' => $this->numbers->next(),
                    'customer_id' => $customer->id,
                    'seller_id' => $sellerId,
                    'order_date' => now(),
                    'total_amount' => OrderDeposit::format($totalInHalalas),
                    'status' => OrderStatus::New,
                    'delivery_address' => $data['delivery_address'],
                    'delivery_phone' => $data['delivery_phone'] ?? $customer->phone,
                    'customer_note' => $data['customer_note'] ?? null,
                    'payment_method' => $deposit ? 'deposit_on_delivery' : $data['payment_method'],
                    'deposit_amount' => OrderDeposit::format($deposit),
                ]);
                foreach ($lines as $item) {
                    $p = $item->product;
                    $subtotal = OrderDeposit::format(OrderDeposit::lineTotal($item));
                    if ($item->requested_completion_date && $item->requested_completion_date->lt($p->earliestCompletionDate())) {
                        throw ValidationException::withMessages(['cart' => __('advanced.requested_date_too_early', ['date' => $p->earliestCompletionDate()->toDateString()])]);
                    }
                    $order->items()->create([
                        'product_id' => $p->id,
                        'product_name' => $p->translated('name', 'ar') ?? $p->slug,
                        'fulfillment_type' => $p->fulfillment_type->value,
                        'quantity' => $item->quantity,
                        'unit_price' => $p->price,
                        'subtotal' => $subtotal,
                        'customization' => $item->customization,
                        'customization_reference_path' => $item->customization_reference_path,
                        'requested_completion_date' => $item->requested_completion_date,
                        'preparation_days' => $p->min_preparation_days,
                        'stock_reserved' => $p->tracksQuantity(),
                    ]);
                    if ($p->tracksQuantity()) {
                        $updated = Product::whereKey($p->id)->where('quantity', '>=', $item->quantity)->decrement('quantity', $item->quantity);
                        if ($updated !== 1) {
                            throw ValidationException::withMessages(['cart' => __('messages.insufficient_stock')]);
                        }
                    }
                }
                $order->histories()->create(['changed_by' => $customer->id, 'status' => OrderStatus::New]);
                $order->seller->notify(new OrderCreatedNotification($order, 'seller'));
                $customer->notify(new OrderCreatedNotification($order, 'customer'));
                $orders->push($order);
            }
            $customer->cartItems()->whereIn('id', $cart->pluck('id'))->delete();

            return $orders;
        }, 3);
    }
}
