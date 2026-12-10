<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\HomepageBanner;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\Occasion;
use App\Models\OrderItem;
use App\Enums\OrderStatus;
use App\Services\SellerTrustMetrics;
use Illuminate\Http\Request;

class MarketplaceController extends Controller
{
    public function home()
    {
        return view('marketplace.home', [
            'categories' => Category::with('translations')->where('is_active', true)->orderBy('sort_order')->limit(8)->get(),
            'occasions' => $this->occasionCards(),
            'featured' => Product::orderable()->withRatingSummary()->with(['translations', 'primaryImage', 'seller.sellerProfile.translations'])->where('is_featured', true)->latest()->limit(8)->get(),
            'latest' => Product::orderable()->withRatingSummary()->with(['translations', 'primaryImage', 'seller.sellerProfile.translations'])->latest()->limit(8)->get(),
            'stores' => SellerProfile::with('translations')->where('is_active', true)->where('approval_status', 'approved')->latest()->limit(6)->get(),
            'banners' => HomepageBanner::with('translations')->where('is_active', true)->orderBy('sort_order')->get(),
        ]);
    }

    public function products(Request $request)
    {
        $request->validate(['city'=>['nullable','string','max:100'],'region'=>['nullable','string','max:100']]);
        $q = Product::publiclyVisible()->withRatingSummary()->with(['translations', 'primaryImage', 'seller.sellerProfile.translations', 'category.translations']);
        if ($s = trim((string) $request->q)) {
            $q->whereHas('translations', fn ($x) => $x->where('name', 'like', "%$s%"));
        }if ($request->category) {
            $q->whereHas('category', fn ($x) => $x->where('slug', $request->category));
        }if ($request->seller) {
            $q->whereHas('seller.sellerProfile', fn ($x) => $x->where('slug', $request->seller));
        }if ($request->filled('min_price')) {
            $q->where('price', '>=', max(0, (float) $request->min_price));
        }
        if ($request->filled('max_price')) {
            $q->where('price', '<=', max(0, (float) $request->max_price));
        }
        if ($request->boolean('available')) {
            $q->orderable();
        }
        if ($request->boolean('featured')) {
            $q->where('is_featured', true);
        }
        if ($request->occasion) $q->whereHas('occasions', fn ($x) => $x->where('slug', $request->occasion)->where('is_active', true));
        if ($request->city) $q->whereHas('seller.sellerProfile', fn ($x) => $x->where('city', $request->city));
        if ($request->region) $q->whereHas('seller.sellerProfile', fn ($x) => $x->where('region', $request->region));
        $q->orderByRaw('CASE WHEN quantity > 0 THEN 0 ELSE 1 END')->when($request->sort === 'price_asc', fn ($x) => $x->orderBy('price'))->when($request->sort === 'price_desc', fn ($x) => $x->orderByDesc('price'))->when($request->sort === 'best_selling', fn ($x) => $x->withSum('orderItems as sold_quantity', 'quantity')->orderByDesc('sold_quantity'))->when(! in_array($request->sort, ['price_asc', 'price_desc', 'best_selling'], true), fn ($x) => $x->latest());

        return view('marketplace.products', [
            'products' => $q->paginate(12)->withQueryString(),
            'categories' => Category::with('translations')->where('is_active', true)->orderBy('sort_order')->get(),
            'sellers' => SellerProfile::with('translations')->where('is_active', true)->where('approval_status', 'approved')->orderBy('slug')->get(),
            'occasions' => Occasion::with('translations')->where('is_active', true)->orderBy('sort_order')->get(),
            ...$this->locationOptions(),
        ]);
    }

    public function categories()
    {
        return view('marketplace.categories', [
            'categories' => Category::with('translations')->withCount(['products' => fn ($query) => $query->publiclyVisible()])->where('is_active', true)->orderBy('sort_order')->paginate(24),
        ]);
    }

    public function occasions()
    {
        return view('marketplace.occasions', [
            'occasions' => $this->occasionCards(),
        ]);
    }

    public function occasion(Occasion $occasion)
    {
        abort_unless($occasion->is_active, 404);

        return view('marketplace.occasion', [
            'occasion' => $occasion->load('translations'),
            'products' => $occasion->products()->publiclyVisible()->withRatingSummary()
                ->with(['translations', 'primaryImage', 'seller.sellerProfile.translations', 'category.translations'])
                ->orderByDesc('is_featured')->latest()->paginate(12),
        ]);
    }

    /**
     * Laravel's per-parent eager-load limit uses a window query that is not
     * supported consistently by every MySQL/MariaDB version. Keep each
     * preview query bounded instead of loading every related product.
     */
    private function occasionCards()
    {
        $occasions = Occasion::with('translations')
            ->withCount(['products' => fn ($query) => $query->publiclyVisible()])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $occasions->each(function (Occasion $occasion): void {
            $occasion->setRelation('products', $occasion->products()
                ->publiclyVisible()
                ->with('primaryImage')
                ->orderByDesc('products.created_at')
                ->limit(3)
                ->get());
        });

        return $occasions;
    }

    public function search(Request $request)
    {
        $term = trim((string) $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q']);
        $matching = fn ($query) => $query->where('name', 'like', '%'.$term.'%')->orWhere('description', 'like', '%'.$term.'%');

        return view('marketplace.search', [
            'term' => $term,
            'products' => Product::orderable()->withRatingSummary()->with(['translations', 'primaryImage', 'seller.sellerProfile.translations'])->whereHas('translations', $matching)->latest()->limit(8)->get(),
            'categories' => Category::with('translations')->where('is_active', true)->whereHas('translations', $matching)->orderBy('sort_order')->limit(8)->get(),
            'stores' => SellerProfile::with('translations')->where('is_active', true)->where('approval_status', 'approved')->whereHas('translations', $matching)->latest()->limit(8)->get(),
        ]);
    }

    public function product(Product $product)
    {
        abort_unless(Product::publiclyVisible()->whereKey($product)->exists(), 404);

        $product->load(['translations', 'images', 'seller.sellerProfile.translations', 'category.translations', 'occasions.translations'])
            ->loadAvg('ratings', 'rating')->loadCount('ratings');

        $user = request()->user();
        $canRate = $user?->role->value === 'customer' && OrderItem::query()
            ->where('product_id', $product->id)
            ->whereHas('order', fn ($order) => $order->where('customer_id', $user->id)->where('status', OrderStatus::Delivered->value))
            ->exists();
        $customerRating = $canRate ? $product->ratings()->where('user_id', $user->id)->value('rating') : null;

        return view('marketplace.product', ['product' => $product, 'canRate' => $canRate, 'customerRating' => $customerRating, 'sellerProducts' => Product::orderable()->withRatingSummary()->where('seller_id', $product->seller_id)->whereKeyNot($product->id)->with(['translations', 'primaryImage', 'seller.sellerProfile.translations'])->limit(4)->get(), 'similarProducts' => Product::orderable()->withRatingSummary()->where('category_id', $product->category_id)->whereKeyNot($product->id)->with(['translations', 'primaryImage', 'seller.sellerProfile.translations'])->limit(4)->get()]);
    }

    public function category(Category $category)
    {
        abort_unless($category->is_active, 404);

        return view('marketplace.category', ['category' => $category->load('translations'), 'products' => $category->products()->publiclyVisible()->withRatingSummary()->with(['translations', 'primaryImage', 'seller.sellerProfile.translations'])->orderByRaw('CASE WHEN quantity > 0 THEN 0 ELSE 1 END')->paginate(12)]);
    }

    public function stores(Request $request)
    {
        $request->validate(['city'=>['nullable','string','max:100'],'region'=>['nullable','string','max:100']]);
        $stores = SellerProfile::with('translations')->where('is_active', true)->where('approval_status', 'approved')->whereHas('user', fn ($user) => $user->where('status', 'active'));
        if ($request->city) $stores->where('city', $request->city);
        if ($request->region) $stores->where('region', $request->region);
        return view('marketplace.stores', ['stores' => $stores->paginate(12)->withQueryString(), ...$this->locationOptions()]);
    }

    public function nearby(Request $request)
    {
        $filters = $request->validate(['city'=>['nullable','string','max:100'],'region'=>['nullable','string','max:100']]);
        $city = $filters['city'] ?? null;
        $region = $filters['region'] ?? null;
        $stores = SellerProfile::with('translations')->withCount('followers')->where('is_active', true)->where('approval_status', 'approved')->whereHas('user', fn ($user) => $user->where('status', 'active'));
        $products = Product::orderable()->withRatingSummary()->with(['translations','primaryImage','seller.sellerProfile.translations','category.translations']);
        foreach (['city'=>$city,'region'=>$region] as $field=>$value) {
            if (! $value) continue;
            $stores->where($field, $value);
            $products->whereHas('seller.sellerProfile', fn ($profile) => $profile->where($field, $value));
        }

        return view('marketplace.nearby', [
            'selectedCity'=>$city, 'selectedRegion'=>$region,
            'stores'=>$stores->latest()->paginate(6, ['*'], 'stores_page')->withQueryString(),
            'products'=>$products->latest()->paginate(8, ['*'], 'products_page')->withQueryString(),
            ...$this->locationOptions(),
        ]);
    }

    public function store(SellerProfile $store, SellerTrustMetrics $trust)
    {
        abort_unless($store->is_active && $store->approval_status === 'approved' && $store->user->isActive(), 404);

        return view('marketplace.store', ['store' => $store->load('translations')->loadCount('followers'), 'products' => $store->products()->publiclyVisible()->withRatingSummary()->with(['translations', 'primaryImage'])->orderByRaw('CASE WHEN quantity > 0 THEN 0 ELSE 1 END')->paginate(12), 'trust' => $trust->for($store)]);
    }

    private function locationOptions(): array
    {
        $base = SellerProfile::query()->where('is_active', true)->where('approval_status', 'approved')->whereHas('user', fn ($user) => $user->where('status', 'active'));

        return [
            'cities'=>(clone $base)->whereNotNull('city')->where('city','!=','')->distinct()->orderBy('city')->pluck('city'),
            'regions'=>(clone $base)->whereNotNull('region')->where('region','!=','')->distinct()->orderBy('region')->pluck('region'),
        ];
    }
}
