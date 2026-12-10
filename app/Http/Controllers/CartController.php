<?php

namespace App\Http\Controllers;

use App\Http\Requests\AddToCartRequest;
use App\Models\CartItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CartController extends Controller
{
    public function index()
    {
        return view('cart.index', ['items' => auth()->user()->cartItems()->with(['product.translations', 'product.primaryImage', 'product.seller.sellerProfile.translations'])->get()]);
    }

    public function store(AddToCartRequest $r, Product $product)
    {
        $quantity = (int) $r->quantity;
        $product->load(['seller.sellerProfile', 'category']);
        if (! $product->isOrderableFor($quantity)) {
            throw ValidationException::withMessages(['quantity' => __('messages.insufficient_stock')]);
        }
        $customization = $product->supports_customization ? array_filter($r->validated('customization', []), fn ($v) => filled($v)) : [];
        if ($customization && ! $product->supports_customization) abort(422);
        $requestedDate = $r->date('requested_completion_date');
        $supportsDate = ! $product->requiresStock() || in_array('requested_date', $product->customization_options ?? [], true);
        if ($requestedDate && ! $supportsDate) throw ValidationException::withMessages(['requested_completion_date'=>__('validation.prohibited',['attribute'=>__('advanced.requested_completion_date')])]);
        if ($requestedDate && $requestedDate->lt($product->earliestCompletionDate())) {
            throw ValidationException::withMessages(['requested_completion_date' => __('advanced.requested_date_too_early', ['date' => $product->earliestCompletionDate()->toDateString()])]);
        }
        $referencePath = $product->supports_customization && $r->hasFile('reference_image')
            ? $r->file('reference_image')->store('customizations', 'local') : null;
        $hash = hash('sha256', json_encode([$customization, $requestedDate?->toDateString(), $referencePath], JSON_UNESCAPED_UNICODE));
        $item = CartItem::firstOrNew(['user_id' => $r->user()->id, 'product_id' => $product->id, 'configuration_hash' => $hash]);
        $newQuantity = ($item->exists ? $item->quantity : 0) + $quantity;
        if (! $product->isOrderableFor($newQuantity)) {
            throw ValidationException::withMessages(['quantity' => __('messages.insufficient_stock')]);
        }
        $item->quantity = $newQuantity;
        $item->customization = $customization ?: null;
        $item->customization_reference_path = $referencePath;
        $item->requested_completion_date = $requestedDate;
        $item->save();

        $message = __('messages.added_to_cart');

        if ($r->expectsJson()) {
            return response()->json([
                'message' => $message,
                'cart_count' => (int) $r->user()->cartItems()->sum('quantity'),
            ]);
        }

        return back()->with('success', $message);
    }

    public function update(Request $r, CartItem $cartItem)
    {
        abort_unless($cartItem->user_id === $r->user()->id, 403);
        $data = $r->validate(['quantity' => 'required|integer|min:1']);
        if (! $cartItem->product->isOrderableFor((int) $data['quantity'])) {
            return back()->withErrors(['quantity' => __('messages.insufficient_stock')]);
        }$cartItem->update($data);

        return back()->with('success', __('messages.cart_updated'));
    }

    public function destroy(Request $r, CartItem $cartItem)
    {
        abort_unless($cartItem->user_id === $r->user()->id, 403);
        $cartItem->delete();

        return back();
    }

    public function clear(Request $r)
    {
        $r->user()->cartItems()->delete();

        return back();
    }
}
