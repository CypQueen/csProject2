<?php

namespace App\Providers;

use App\Models\Order;
use App\Models\Product;
use App\Models\SellerProfile;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('components.site-header', function ($view): void {
            $user = auth()->user();
            $counts = ['notifications' => 0, 'cart' => 0];

            if ($user) {
                $counts['notifications'] = $user->unreadNotifications()->count();
                if ($user->role->value === 'customer') {
                    $counts['cart'] = (int) $user->cartItems()->sum('quantity');
                }
            }

            $view->with('navbarCounts', $counts);
        });

        View::composer('components.dashboard-nav', function ($view): void {
            $user = auth()->user();
            $badges = [];

            if (! $user) {
                $view->with('sidebarBadges', $badges);
                return;
            }

            $badges['unread_notifications'] = $user->unreadNotifications()->count();

            if ($user->role->value === 'seller') {
                $badges['seller_new_orders'] = Order::where('seller_id', $user->id)->where('status', 'new')->count();
                $inventory = Product::where('seller_id', $user->id)
                    ->selectRaw('SUM(CASE WHEN quantity BETWEEN 1 AND 5 THEN 1 ELSE 0 END) low_stock')
                    ->first();
                $badges['seller_low_stock'] = (int) ($inventory->low_stock ?? 0);
            } elseif ($user->role->value === 'customer') {
                $badges['customer_new_orders'] = Order::where('customer_id', $user->id)->where('status', 'new')->count();
            } elseif ($user->role->value === 'admin') {
                $badges['pending_sellers'] = SellerProfile::where('approval_status', 'pending')->count();
            }

            $view->with('sidebarBadges', $badges);
        });
    }
}
