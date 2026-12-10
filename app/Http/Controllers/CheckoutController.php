<?php

namespace App\Http\Controllers;

use App\Actions\CheckoutCart;
use App\Http\Requests\CheckoutRequest;

class CheckoutController extends Controller
{
    public function create()
    {
        return view('checkout.create', ['items' => auth()->user()->cartItems()->with(['product.translations', 'product.seller.sellerProfile.translations'])->get(), 'addresses' => auth()->user()->addresses()->orderByDesc('is_default')->latest()->get()]);
    }

    public function store(CheckoutRequest $r, CheckoutCart $checkout)
    {
        $orders = $checkout->execute($r->user(), $r->validated());

        return redirect()->route('customer.orders.index')->with('success', __('messages.checkout_success', ['count' => $orders->count()]));
    }
}
