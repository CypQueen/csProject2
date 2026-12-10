<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    public function index(Request $request)
    {
        return view('customer.wishlist', ['products' => $request->user()->wishlistProducts()->with(['translations', 'primaryImage', 'seller.sellerProfile.translations'])->paginate(12)]);
    }

    public function toggle(Request $request, Product $product)
    {
        $result = $request->user()->wishlistProducts()->toggle($product->id);
        $active = ! empty($result['attached']);
        $message = $active ? __('features.added_to_wishlist') : __('features.removed_from_wishlist');

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'active' => $active,
                'label' => $active ? __('features.remove_from_wishlist') : __('features.add_to_wishlist'),
            ]);
        }

        return back()->with('success', $message);
    }
}
