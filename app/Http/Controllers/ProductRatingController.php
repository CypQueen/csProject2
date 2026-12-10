<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Http\Requests\ProductRatingRequest;
use App\Models\OrderItem;
use App\Models\Product;

class ProductRatingController extends Controller
{
    public function store(ProductRatingRequest $request, Product $product)
    {
        $hasDeliveredPurchase = OrderItem::query()
            ->where('product_id', $product->id)
            ->whereHas('order', fn ($order) => $order
                ->where('customer_id', $request->user()->id)
                ->where('status', OrderStatus::Delivered->value))
            ->exists();

        abort_unless($hasDeliveredPurchase, 403, __('rating.purchase_required'));

        $request->user()->productRatings()->updateOrCreate(
            ['product_id' => $product->id],
            ['rating' => $request->integer('rating')],
        );

        return back()->with('success', __('rating.saved'));
    }
}
