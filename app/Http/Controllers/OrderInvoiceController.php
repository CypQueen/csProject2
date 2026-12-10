<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderInvoiceController extends Controller
{
    public function __invoke(Request $request, Order $order): View
    {
        $this->authorize('view', $order);

        return view('orders.invoice', [
            'order' => $order->load(['customer', 'seller.sellerProfile.translations', 'items']),
        ]);
    }
}
