<?php

namespace App\Http\Controllers;

use App\Actions\TransitionOrderStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Http\Request;
use App\Actions\ReorderOrder;
use App\Services\DashboardDataService;

class CustomerController extends Controller
{
    public function dashboard(DashboardDataService $dashboards)
    {
        return view('customer.dashboard', $dashboards->customer(auth()->user()));
    }

    public function orders(Request $request)
    {
        $orders = $request->user()->customerOrders()->with(['seller.sellerProfile.translations', 'items']);
        if ($request->filled('status')) {
            $orders->where('status', $request->status);
        }

        return view('customer.orders.index', ['orders' => $orders->latest()->paginate(12)->withQueryString()]);
    }

    public function cancel(Request $request, Order $order, TransitionOrderStatus $action)
    {
        $this->authorize('update', $order);
        abort_unless($order->customer_id === $request->user()->id, 403);
        $action->execute($order, OrderStatus::Cancelled, $request->user());

        return back()->with('success', __('features.order_cancelled'));
    }

    public function order(Order $order)
    {
        $this->authorize('view', $order);
        abort_unless($order->customer_id === auth()->id(), 403);

        return view('customer.orders.show', ['order' => $order->load(['items', 'seller.sellerProfile.translations', 'histories.actor'])]);
    }

    public function reorder(Request $request, Order $order, ReorderOrder $action)
    {
        $result=$action->execute($order,$request->user());
        $warning=[];
        if($result['skipped'])$warning[]=__('advanced.reorder_skipped',['items'=>implode(', ',$result['skipped'])]);
        if($result['changed'])$warning[]=__('advanced.reorder_prices_changed',['items'=>implode(', ',$result['changed'])]);
        return redirect()->route('cart.index')->with('success',__('advanced.reorder_added',['count'=>$result['added']]))->with('warning',implode(' ',$warning));
    }

    public function profile()
    {
        return view('account.profile');
    }

    public function updateProfile(Request $r)
    {
        $data = $r->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:255|unique:users,email,'.$r->user()->id, 'phone' => 'nullable|string|max:30', 'locale' => 'required|in:ar,en', 'theme' => 'required|in:light,dark,system']);
        $r->user()->update($data);

        return back()->with('success', __('messages.saved'));
    }

    public function password(Request $r)
    {
        $data = $r->validate(['current_password' => ['required', 'current_password'], 'password' => ['required', 'confirmed', 'min:8']]);
        $r->user()->update(['password' => $data['password']]);

        return back()->with('success', __('messages.saved'));
    }
}
