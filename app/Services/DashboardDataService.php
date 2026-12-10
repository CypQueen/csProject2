<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\CustomProductRequest;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductRequestOffer;
use App\Models\SellerProfile;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardDataService
{
    public function customer(User $user): array
    {
        $summary = $user->customerOrders()->selectRaw("COUNT(*) total, SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) processing")->first();
        $recentOrders = $user->customerOrders()->with(['seller.sellerProfile.translations', 'items', 'histories'])->latest('order_date')->limit(5)->get();
        $currentOrder = $recentOrders->first(fn (Order $order) => in_array($order->status->value, ['new', 'processing'], true));
        $requests = $user->productRequests()->withCount('offers')->whereIn('status', ['open', 'awarded'])->latest()->limit(4)->get();
        $stores = $user->followedStores()->with(['translations', 'user'])->latest('store_follows.created_at')->limit(4)->get();

        return [
            'stats' => ['orders' => (int) $summary->total, 'processing' => (int) $summary->processing, 'wishlist' => $user->wishlistItems()->count(), 'stores' => $user->followedStores()->count()],
            'recentOrders' => $recentOrders,
            'currentOrder' => $currentOrder,
            'requests' => $requests,
            'followedStores' => $stores,
            'popularProducts' => Product::orderable()->with(['translations', 'primaryImage', 'category.translations', 'seller.sellerProfile.translations'])
                ->withSum(['orderItems as sold_quantity' => fn ($query) => $query->whereHas('order', fn ($order) => $order->where('status', 'delivered'))], 'quantity')
                ->orderByDesc('is_featured')->orderByDesc('sold_quantity')->limit(4)->get(),
        ];
    }

    public function seller(User $seller, string $period): array
    {
        $start = $period === 'year' ? now()->startOfYear() : now()->subDays($period === '7' ? 6 : 29)->startOfDay();
        $orders = $seller->sellerOrders();
        $orderStats = (clone $orders)->selectRaw("COUNT(*) orders, SUM(CASE WHEN status='new' THEN 1 ELSE 0 END) new_orders, SUM(CASE WHEN status='processing' THEN 1 ELSE 0 END) processing_orders, SUM(CASE WHEN status='delivered' THEN 1 ELSE 0 END) delivered_orders, SUM(CASE WHEN status='cancelled' THEN 1 ELSE 0 END) cancelled_orders, COALESCE(SUM(CASE WHEN status='delivered' THEN total_amount ELSE 0 END),0) revenue")->first();
        $productStats = $seller->products()->selectRaw("COUNT(*) products, SUM(CASE WHEN is_available=1 AND ((fulfillment_type!='ready_stock' AND limits_production=0) OR quantity>0) THEN 1 ELSE 0 END) available_products, SUM(CASE WHEN (fulfillment_type='ready_stock' OR limits_production=1) AND quantity=0 THEN 1 ELSE 0 END) out_of_stock_products, SUM(CASE WHEN (fulfillment_type='ready_stock' OR limits_production=1) AND quantity BETWEEN 1 AND 5 THEN 1 ELSE 0 END) low_stock_products")->first();
        $statusCounts = (clone $orders)->selectRaw('status, COUNT(*) total')->groupBy('status')->get()->mapWithKeys(fn ($row) => [$row->status->value => (int) $row->total]);
        $trend = (clone $orders)->where('order_date', '>=', $start)->selectRaw($this->periodSql($period, 'order_date')." bucket, SUM(CASE WHEN status='delivered' THEN total_amount ELSE 0 END) sales, COUNT(*) orders")->groupBy('bucket')->orderBy('bucket')->get();
        $offers = $seller->productRequestOffers()->selectRaw("COUNT(*) total, SUM(CASE WHEN status='accepted' THEN 1 ELSE 0 END) accepted, SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) pending")->first();
        $fulfillment = $this->fulfillment($seller->id);

        return [
            'period' => $period,
            'stats' => ['revenue' => (float) $orderStats->revenue, 'orders' => (int) $orderStats->orders, 'new' => (int) $orderStats->new_orders, 'processing' => (int) $orderStats->processing_orders, 'products' => (int) $productStats->products, 'followers' => $seller->sellerProfile?->followers()->count() ?? 0],
            'inventory' => ['available' => (int) $productStats->available_products, 'low' => (int) $productStats->low_stock_products, 'out' => (int) $productStats->out_of_stock_products],
            'statusCounts' => $this->statuses($statusCounts),
            'salesChart' => $this->chart($trend, $period, 'sales'),
            'topProducts' => $seller->products()->with(['translations', 'primaryImage'])->withSum(['orderItems as sold_quantity' => fn ($q) => $q->whereHas('order', fn ($o) => $o->where('status', 'delivered'))], 'quantity')->withSum(['orderItems as sales_value' => fn ($q) => $q->whereHas('order', fn ($o) => $o->where('status', 'delivered'))], 'subtotal')->orderByDesc('sold_quantity')->limit(5)->get(),
            'fulfillment' => $fulfillment,
            'requestMetrics' => ['open' => CustomProductRequest::where('status', 'open')->count(), 'submitted' => (int) $offers->total, 'accepted' => (int) $offers->accepted, 'pending' => (int) $offers->pending, 'rate' => $offers->total ? round($offers->accepted * 100 / $offers->total, 1) : 0],
            'recentOrders' => (clone $orders)->with('customer')->latest('order_date')->limit(5)->get(),
        ];
    }

    public function admin(string $period): array
    {
        $start = $period === '12m' ? now()->subMonths(11)->startOfMonth() : now()->subDays($period === '7' ? 6 : 29)->startOfDay();
        $users = User::selectRaw("COUNT(*) users, SUM(CASE WHEN role='customer' THEN 1 ELSE 0 END) customers, SUM(CASE WHEN role='seller' THEN 1 ELSE 0 END) sellers")->first();
        $orders = Order::selectRaw("COUNT(*) orders, COALESCE(SUM(CASE WHEN status='delivered' THEN total_amount ELSE 0 END),0) revenue, SUM(CASE WHEN DATE(order_date)=CURRENT_DATE THEN 1 ELSE 0 END) today")->first();
        $status = Order::selectRaw('status, COUNT(*) total')->groupBy('status')->get()->mapWithKeys(fn ($row) => [$row->status->value => (int) $row->total]);
        $trend = Order::where('order_date', '>=', $start)->selectRaw($this->periodSql($period, 'order_date')." bucket, SUM(CASE WHEN status='delivered' THEN total_amount ELSE 0 END) sales, COUNT(*) orders")->groupBy('bucket')->orderBy('bucket')->get();
        $requestCounts = CustomProductRequest::selectRaw("COUNT(*) total, SUM(CASE WHEN status='open' THEN 1 ELSE 0 END) open_requests, SUM(CASE WHEN status='awarded' THEN 1 ELSE 0 END) awarded")->first();
        $offers = ProductRequestOffer::count();
        $pendingApprovals = SellerProfile::where('approval_status', 'pending')->count();

        return [
            'period' => $period,
            'stats' => ['revenue' => (float) $orders->revenue, 'orders' => (int) $orders->orders, 'users' => (int) $users->users, 'customers' => (int) $users->customers, 'sellers' => (int) $users->sellers, 'products' => Product::count(), 'pending' => $pendingApprovals, 'today' => (int) $orders->today, 'stores' => SellerProfile::where('is_active', true)->where('approval_status', 'approved')->count(), 'requests' => (int) $requestCounts->total],
            'statusCounts' => $this->statuses($status),
            'trend' => $this->chart($trend, $period, 'sales', true),
            'growth' => $this->growth($start, $period),
            'topSellers' => User::where('role', 'seller')->with('sellerProfile.translations')->withCount(['sellerOrders as completed_orders' => fn ($q) => $q->where('status', 'delivered')])->withSum(['sellerOrders as sales_value' => fn ($q) => $q->where('status', 'delivered')], 'total_amount')->orderByDesc('sales_value')->limit(5)->get(),
            'topCategories' => DB::table('categories')->leftJoin('products', 'products.category_id', '=', 'categories.id')->leftJoin('order_items', 'order_items.product_id', '=', 'products.id')->leftJoin('orders', function ($join) { $join->on('orders.id', '=', 'order_items.order_id')->where('orders.status', 'delivered'); })->leftJoin('category_translations', function ($join) { $join->on('category_translations.category_id', '=', 'categories.id')->where('category_translations.locale', app()->getLocale()); })->selectRaw('COALESCE(category_translations.name, categories.slug) name, COALESCE(SUM(order_items.quantity),0) sold')->groupBy('categories.id', 'category_translations.name', 'categories.slug')->orderByDesc('sold')->limit(5)->get(),
            'locations' => SellerProfile::query()->leftJoin('orders', 'orders.seller_id', '=', 'seller_profiles.user_id')->selectRaw("COALESCE(NULLIF(seller_profiles.city,''), NULLIF(seller_profiles.region,''), ?) location, COUNT(DISTINCT seller_profiles.id) stores, COUNT(orders.id) orders", [__('dashboard.unknown_location')])->groupBy('location')->orderByDesc('orders')->limit(5)->get(),
            'requestMetrics' => ['requests' => (int) $requestCounts->total, 'offers' => $offers, 'awarded' => (int) $requestCounts->awarded, 'open' => (int) $requestCounts->open_requests, 'rate' => $requestCounts->total ? round($requestCounts->awarded * 100 / $requestCounts->total, 1) : 0],
            'approvals' => SellerProfile::with(['user', 'translations'])->where('approval_status', 'pending')->latest()->limit(4)->get(),
            'attention' => ['approvals' => $pendingApprovals, 'out_stock' => Product::trackingQuantity()->where('quantity', 0)->count(), 'suspended' => SellerProfile::where(fn ($q) => $q->where('approval_status', 'suspended')->orWhere('is_active', false))->count(), 'no_offers' => CustomProductRequest::where('status', 'open')->doesntHave('offers')->count()],
            'recentOrders' => Order::with(['customer', 'seller'])->latest('order_date')->limit(4)->get(),
            'recentUsers' => User::latest()->limit(4)->get(),
            'recentActivity' => ActivityLog::with('user')->latest()->limit(5)->get(),
        ];
    }

    private function fulfillment(int $sellerId): array
    {
        $rows = Order::where('seller_id', $sellerId)->where('status', 'delivered')->with(['histories', 'items'])->latest('order_date')->limit(200)->get();
        $hours = []; $onTime = 0; $late = 0;
        foreach ($rows as $order) {
            $delivered = $order->histories->first(fn ($h) => $h->status->value === 'delivered')?->created_at;
            $processing = $order->histories->first(fn ($h) => $h->status->value === 'processing')?->created_at ?? $order->order_date;
            if ($delivered) $hours[] = $processing->diffInHours($delivered);
            $requested = $order->items->pluck('requested_completion_date')->filter()->min();
            if ($requested && $delivered) $delivered->startOfDay()->lte($requested) ? $onTime++ : $late++;
        }
        return ['average_days' => $hours ? round(array_sum($hours) / count($hours) / 24, 1) : 0, 'on_time' => ($onTime + $late) ? round($onTime * 100 / ($onTime + $late), 1) : 0, 'late' => $late];
    }

    private function chart(Collection $rows, string $period, string $value, bool $orders = false): array
    {
        return ['labels' => $rows->pluck('bucket')->map(fn ($date) => Carbon::parse($date)->translatedFormat($period === '12m' || $period === 'year' ? 'M Y' : 'd M'))->values(), 'sales' => $rows->pluck($value)->map(fn ($v) => (float) $v)->values(), 'orders' => $orders ? $rows->pluck('orders')->map(fn ($v) => (int) $v)->values() : collect()];
    }

    private function growth(Carbon $start, string $period): array
    {
        $bucket = $this->periodSql($period, 'created_at');
        $rows = User::where('created_at', '>=', $start)->selectRaw("$bucket bucket, SUM(CASE WHEN role='customer' THEN 1 ELSE 0 END) customers, SUM(CASE WHEN role='seller' THEN 1 ELSE 0 END) sellers")->groupBy('bucket')->orderBy('bucket')->get();
        $stores = SellerProfile::where('created_at', '>=', $start)->selectRaw("$bucket bucket, COUNT(*) total")->groupBy('bucket')->pluck('total', 'bucket');
        return ['labels' => $rows->pluck('bucket')->map(fn ($v) => Carbon::parse($v)->translatedFormat($period === '12m' ? 'M Y' : 'd M')), 'customers' => $rows->pluck('customers')->map(fn ($v) => (int) $v), 'sellers' => $rows->pluck('sellers')->map(fn ($v) => (int) $v), 'stores' => $rows->pluck('bucket')->map(fn ($key) => (int) ($stores[$key] ?? 0))];
    }

    private function statuses(Collection $counts): array
    {
        return collect(['new', 'processing', 'delivered', 'cancelled'])->mapWithKeys(fn ($status) => [$status => (int) ($counts[$status] ?? 0)])->all();
    }

    private function periodSql(string $period, string $column): string
    {
        if (DB::getDriverName() === 'sqlite') return ($period === '12m' || $period === 'year') ? "strftime('%Y-%m-01', $column)" : "date($column)";
        return ($period === '12m' || $period === 'year') ? "DATE_FORMAT($column, '%Y-%m-01')" : "DATE($column)";
    }
}
