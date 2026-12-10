<?php

namespace App\Http\Controllers;

use App\Actions\TransitionOrderStatus;
use App\Actions\ConfirmOrderDeposit;
use App\Actions\NotifyStoreFollowers;
use App\Enums\OrderStatus;
use App\Http\Requests\ProductRequest;
use App\Http\Requests\StoreProfileRequest;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Occasion;
use App\Models\BusinessType;
use App\Services\ProductImageManager;
use App\Services\ProductSlugGenerator;
use App\Services\DashboardDataService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SellerController extends Controller
{
    public function __construct(private ProductImageManager $productImages, private ProductSlugGenerator $productSlugs) {}

    public function dashboard(Request $request, DashboardDataService $dashboards)
    {
        $period = in_array($request->query('period'), ['7', '30', 'year'], true) ? $request->query('period') : '30';
        return view('seller.dashboard', $dashboards->seller($request->user(), $period));
    }

    public function products(Request $request)
    {
        $products = $request->user()->products()->with(['translations', 'category.translations', 'primaryImage']);
        if ($request->filled('q')) {
            $products->whereHas('translations', fn ($translation) => $translation->where('name', 'like', '%'.$request->q.'%'));
        }
        if ($request->status === 'available') {
            $products->where('is_available', true)->withAvailableQuantity();
        } elseif ($request->status === 'out_of_stock') {
            $products->trackingQuantity()->where('quantity', 0);
        } elseif ($request->status === 'inactive') {
            $products->where('is_available', false);
        } elseif ($request->status === 'low_stock') {
            $products->trackingQuantity()->whereBetween('quantity', [1, 5]);
        }

        return view('seller.products.index', ['products' => $products->latest()->paginate(12)->withQueryString()]);
    }

    public function updateStock(Request $request, Product $product)
    {
        $this->authorize('update', $product);
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:1000000']]);
        $product->update(['quantity' => $data['quantity']]);

        return back()->with('success', __('features.stock_updated'));
    }

    public function createProduct()
    {
        return view('seller.products.form', ['product' => new Product, 'categories' => Category::with('translations')->where('is_active', true)->orderBy('sort_order')->get(), 'occasions' => Occasion::with('translations')->where('is_active', true)->orderBy('sort_order')->get()]);
    }

    public function product(Product $product)
    {
        $this->authorize('view', $product);

        return view('dashboard.product-show', [
            'area' => 'seller',
            'product' => $product->load(['translations', 'images', 'primaryImage', 'category.translations', 'occasions.translations', 'seller.sellerProfile.translations'])->loadCount('orderItems')->loadSum('orderItems as sold_quantity', 'quantity'),
        ]);
    }

    public function storeProduct(ProductRequest $r, NotifyStoreFollowers $notifyFollowers)
    {
        $p = DB::transaction(function () use ($r) {
            $d = $r->validated();
            $p = $r->user()->products()->create($this->productData($r, $d) + ['slug' => $this->productSlugs->generate($d['name_ar'], $d['name_en'] ?? null)]);
            $this->translations($p, $d);
            $p->occasions()->sync($d['occasion_ids'] ?? []);
            $this->productImages->addFromRequest($p, $r);

            return $p;
        });

        $notifyFollowers->execute($p);
        return redirect()->route('seller.products.index')->with('success', __('messages.saved'));
    }

    public function editProduct(Product $product)
    {
        $this->authorize('update', $product);

        return view('seller.products.form', ['product' => $product->load(['translations','occasions']), 'categories' => Category::with('translations')->where('is_active', true)->orderBy('sort_order')->get(), 'occasions' => Occasion::with('translations')->where('is_active', true)->orderBy('sort_order')->get()]);
    }

    public function updateProduct(ProductRequest $r, Product $product)
    {
        $this->authorize('update', $product);
        DB::transaction(function () use ($r, $product) {
            $d = $r->validated();
            $product->update($this->productData($r, $d));
            $this->translations($product, $d);
            $product->occasions()->sync($d['occasion_ids'] ?? []);
            $this->productImages->addFromRequest($product, $r);
        });

        return redirect()->route('seller.products.index')->with('success', __('messages.saved'));
    }

    public function deleteProduct(Product $product)
    {
        $this->authorize('delete', $product);
        $product->delete();

        return back()->with('success', __('messages.deleted'));
    }

    public function primaryImage(Product $product, ProductImage $image)
    {
        $this->authorize('update', $product);
        abort_unless($image->product_id === $product->id, 404);
        DB::transaction(function () use ($product, $image) {
            $product->images()->update(['is_primary' => false]);
            $image->update(['is_primary' => true]);
        });

        return back()->with('success', __('messages.saved'));
    }

    public function deleteImage(Product $product, ProductImage $image)
    {
        $this->authorize('update', $product);
        abort_unless($image->product_id === $product->id, 404);
        $this->productImages->delete($image);

        return back()->with('success', __('messages.deleted'));
    }

    public function orders(Request $r)
    {
        $q = $r->user()->sellerOrders()->with('customer');
        if ($r->status) {
            $q->where('status', $r->status);
        }if ($r->q) {
            $q->where('order_number', 'like', '%'.$r->q.'%');
        }if ($r->from) {
            $q->whereDate('order_date', '>=', $r->from);
        }if ($r->to) {
            $q->whereDate('order_date', '<=', $r->to);
        }

        return view('seller.orders.index', ['orders' => $q->latest()->paginate(15)->withQueryString()]);
    }

    public function order(Order $order)
    {
        $this->authorize('view', $order);
        abort_unless($order->seller_id === auth()->id(), 403);

        return view('seller.orders.show', ['order' => $order->load(['items', 'customer', 'histories.actor'])]);
    }

    public function confirmDeposit(Request $request, Order $order, ConfirmOrderDeposit $action)
    {
        $this->authorize('update', $order);
        $data = $request->validate(['deposit_reference' => ['required', 'string', 'max:100']]);
        $action->execute($order, $request->user(), $data['deposit_reference']);

        return back()->with('success', __('payments.confirmed'));
    }

    public function status(Request $r, Order $order, TransitionOrderStatus $action)
    {
        $this->authorize('update', $order);
        $data = $r->validate(['status' => ['required', 'in:processing,delivered,cancelled']]);
        $action->execute($order, OrderStatus::from($data['status']), $r->user());

        return back()->with('success', __('messages.status_updated'));
    }

    public function storeProfile()
    {
        return view('seller.store-profile', ['profile' => auth()->user()->sellerProfile->load(['translations', 'businessType.translations']), 'businessTypes' => BusinessType::with('translations')->where('is_active', true)->orderBy('sort_order')->get()]);
    }

    public function reports(Request $request)
    {
        $from = $request->date('from')?->startOfDay() ?? now()->subDays(29)->startOfDay();
        $to = $request->date('to')?->endOfDay() ?? now()->endOfDay();
        abort_if($from->gt($to) || $from->diffInDays($to) > 366, 422);
        $orders = $request->user()->sellerOrders()->whereBetween('order_date', [$from, $to]);
        $statuses = (clone $orders)->selectRaw('status, COUNT(*) total')->groupBy('status')->get()
            ->mapWithKeys(fn (Order $group): array => [$group->status->value => (int) $group->total]);

        return view('seller.reports', [
            'from' => $from, 'to' => $to,
            'sales' => (clone $orders)->where('status', 'delivered')->selectRaw('DATE(order_date) day, SUM(total_amount) revenue, COUNT(*) orders')->groupBy('day')->orderBy('day')->get(),
            'statuses' => $statuses,
            'popular' => $request->user()->products()->with('translations')->withSum(['orderItems as sold' => fn ($q) => $q->whereHas('order', fn ($o) => $o->whereBetween('order_date', [$from, $to]))], 'quantity')->orderByDesc('sold')->limit(10)->get(),
            'lowStock' => $request->user()->products()->with('translations')->where('quantity', '<=', 5)->orderBy('quantity')->get(),
            'revenue' => (clone $orders)->where('status', 'delivered')->sum('total_amount'),
        ]);
    }

    public function updateStore(StoreProfileRequest $r)
    {
        $p = $r->user()->sellerProfile;
        $d = $r->validated();

        DB::transaction(function () use ($r, $p, $d): void {
            $type = ! empty($d['business_type_id']) ? BusinessType::where('is_active', true)->findOrFail($d['business_type_id']) : null;
            $requested = $type ? null : ($d['requested_business_type'] ?? null);
            $p->update(['slug' => $d['slug'], 'business_type' => $type?->translated('name', 'ar') ?? $requested, 'business_type_id' => $type?->id, 'requested_business_type' => $requested, 'business_type_request_status' => $requested ? 'pending' : null, 'city'=>$d['city']??null, 'region'=>$d['region']??null]);

            if (array_key_exists('deposit_instructions', $d)) {
                $p->update(['deposit_instructions' => $d['deposit_instructions']]);
            }

            foreach (['logo', 'cover'] as $field) {
                if ($r->boolean('remove_'.$field)) {
                    if ($p->{$field.'_path'}) Storage::disk('public')->delete($p->{$field.'_path'});
                    $p->update([$field.'_path' => null, $field.'_url' => null]);
                } elseif ($r->hasFile($field)) {
                    if ($p->{$field.'_path'}) Storage::disk('public')->delete($p->{$field.'_path'});
                    $p->update([$field.'_path' => $r->file($field)->store('stores', 'public'), $field.'_url' => null]);
                } elseif (! empty($d[$field.'_url'])) {
                    if ($p->{$field.'_path'}) Storage::disk('public')->delete($p->{$field.'_path'});
                    $p->update([$field.'_path' => null, $field.'_url' => $d[$field.'_url']]);
                }
            }

            foreach (['ar', 'en'] as $l) {
                if ($l === 'ar' || ! empty($d['name_'.$l])) {
                    $p->translations()->updateOrCreate(['locale' => $l], ['name' => $d['name_'.$l], 'description' => $d['description_'.$l] ?? null]);
                }
            }
        });

        return back()->with('success', __('messages.saved'));
    }

    private function translations(Product $p, array $d): void
    {
        foreach (['ar', 'en'] as $l) {
            if ($l === 'ar' || ! empty($d['name_'.$l])) {
                $p->translations()->updateOrCreate(['locale' => $l], ['name' => $d['name_'.$l], 'description' => $d['description_'.$l] ?? null]);
            }
        }
    }

    private function productData(ProductRequest $request, array $data): array
    {
        return ['category_id'=>$data['category_id'],'price'=>$data['price'],'quantity'=>$data['quantity'],'limits_production'=>$request->boolean('limits_production'),'fulfillment_type'=>$data['fulfillment_type']??'ready_stock','supports_customization'=>$request->boolean('supports_customization'),'customization_options'=>$request->boolean('supports_customization') ? array_values($data['customization_fields'] ?? []) : null,'min_preparation_days'=>$data['min_preparation_days']??0,'max_preparation_days'=>$data['max_preparation_days']??null,'preorder_available_at'=>$data['preorder_available_at']??null,'is_available'=>$request->boolean('is_available')];
    }

}
