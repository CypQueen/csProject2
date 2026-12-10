<?php

namespace App\Http\Controllers;

use App\Actions\RecordActivity;
use App\Actions\TransitionOrderStatus;
use App\Enums\AccountStatus;
use App\Enums\OrderStatus;
use App\Http\Requests\CategoryRequest;
use App\Http\Requests\ProductRequest;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\HomepageBanner;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use App\Models\Occasion;
use App\Models\BusinessType;
use App\Models\SellerProfile;
use App\Services\ProductImageManager;
use App\Services\ProductSlugGenerator;
use App\Services\DashboardDataService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function __construct(private ProductImageManager $productImages, private ProductSlugGenerator $productSlugs) {}

    public function dashboard(Request $request, DashboardDataService $dashboards)
    {
        $period = in_array($request->query('period'), ['7', '30', '12m'], true) ? $request->query('period') : '30';
        return view('admin.dashboard', $dashboards->admin($period));
    }

    public function users(Request $r)
    {
        $q = User::query();
        if ($r->q) {
            $q->where(fn ($x) => $x->where('name', 'like', '%'.$r->q.'%')->orWhere('email', 'like', '%'.$r->q.'%'));
        }if ($r->role) {
            $q->where('role', $r->role);
        }if ($r->status) {
            $q->where('status', $r->status);
        }
        if ($r->filled('approval')) {
            $q->where('role', 'seller')->whereHas('sellerProfile', fn ($profile) => $profile->where('approval_status', $r->approval));
        }

        return view('admin.users.index', ['users' => $q->latest()->paginate(20)->withQueryString()]);
    }

    public function user(User $user)
    {
        return view('admin.users.show', ['user' => $user->load('sellerProfile.translations')->loadCount('customerOrders'), 'recentCustomerOrders' => $user->customerOrders()->latest()->limit(10)->get()]);
    }

    public function toggleUser(Request $r, User $user, RecordActivity $activity)
    {
        abort_if($user->id === $r->user()->id, 422, __('messages.cannot_disable_self'));
        $user->update(['status' => $user->status === AccountStatus::Active ? AccountStatus::Inactive : AccountStatus::Active]);
        $activity->execute($r->user(), 'user.status_changed', $user, ['status' => $user->status->value]);

        return back()->with('success', __('messages.saved'));
    }

    public function sellerApproval(Request $request, User $user, RecordActivity $activity)
    {
        abort_unless($user->role->value === 'seller' && $user->sellerProfile, 404);
        $data = $request->validate(['status' => 'required|in:pending,approved,rejected,suspended', 'note' => 'nullable|string|max:1000']);
        $user->sellerProfile->update(['approval_status' => $data['status'], 'approval_note' => $data['note'] ?? null]);
        $activity->execute($request->user(), 'seller.approval_changed', $user->sellerProfile, ['status' => $data['status']]);

        return back()->with('success', __('messages.saved'));
    }

    public function verifySeller(Request $request, User $user, RecordActivity $activity)
    {
        abort_unless($user->role->value==='seller' && $user->sellerProfile,404);
        $verified=$request->boolean('verified');
        $user->sellerProfile->update(['is_verified'=>$verified,'verified_at'=>$verified?now():null]);
        $activity->execute($request->user(),'seller.verification_changed',$user->sellerProfile,['verified'=>$verified]);
        return back()->with('success',__('messages.saved'));
    }

    public function businessTypes()
    {
        return view('admin.business-types', [
            'businessTypes' => BusinessType::with('translations')->withCount('stores')->orderBy('sort_order')->paginate(20),
            'pendingRequests' => SellerProfile::with(['user', 'translations'])->where('business_type_request_status', 'pending')->latest()->get(),
        ]);
    }

    public function storeBusinessType(Request $request)
    {
        $this->saveBusinessType($request, new BusinessType);
        return back()->with('success', __('messages.saved'));
    }

    public function updateBusinessType(Request $request, BusinessType $businessType)
    {
        $this->saveBusinessType($request, $businessType);
        return back()->with('success', __('messages.saved'));
    }

    public function deleteBusinessType(BusinessType $businessType)
    {
        if ($businessType->stores()->exists()) return back()->withErrors(['business_type' => __('business_types.in_use')]);
        $businessType->delete();
        return back()->with('success', __('messages.deleted'));
    }

    public function reviewBusinessType(Request $request, SellerProfile $sellerProfile)
    {
        abort_unless($sellerProfile->business_type_request_status === 'pending' && $sellerProfile->requested_business_type, 404);
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected']]);
        if ($data['decision'] === 'rejected') {
            $sellerProfile->update(['business_type_request_status' => 'rejected']);
            return back()->with('success', __('business_types.rejected'));
        }
        DB::transaction(function () use ($sellerProfile) {
            $slug = Str::slug($sellerProfile->requested_business_type) ?: 'business-type';
            $slug = $slug.'-'.Str::lower(Str::random(5));
            $type = BusinessType::create(['slug' => $slug, 'is_active' => true, 'sort_order' => (BusinessType::max('sort_order') ?? 0) + 1]);
            foreach (['ar', 'en'] as $locale) $type->translations()->create(['locale' => $locale, 'name' => $sellerProfile->requested_business_type]);
            $sellerProfile->update(['business_type_id' => $type->id, 'business_type' => $sellerProfile->requested_business_type, 'business_type_request_status' => 'approved']);
        });
        return back()->with('success', __('business_types.approved'));
    }

    private function saveBusinessType(Request $request, BusinessType $businessType): void
    {
        $data = $request->validate(['name_ar' => ['required', 'string', 'max:150'], 'name_en' => ['nullable', 'string', 'max:150'], 'slug' => ['nullable', 'alpha_dash', 'max:160', Rule::unique('business_types', 'slug')->ignore($businessType)], 'sort_order' => ['nullable', 'integer', 'min:0']]);
        $slug = $data['slug'] ?: Str::slug($data['name_en'] ?: $data['name_ar']);
        if (! $slug) $slug = 'business-type-'.Str::lower(Str::random(5));
        $businessType->fill(['slug' => $slug, 'sort_order' => $data['sort_order'] ?? 0, 'is_active' => $request->boolean('is_active')])->save();
        $businessType->translations()->updateOrCreate(['locale' => 'ar'], ['name' => $data['name_ar']]);
        if (! empty($data['name_en'])) $businessType->translations()->updateOrCreate(['locale' => 'en'], ['name' => $data['name_en']]);
    }

    public function toggleProduct(Request $request, Product $product, RecordActivity $activity)
    {
        $product->update(['is_available' => ! $product->is_available]);
        $activity->execute($request->user(), 'product.availability_changed', $product, ['is_available' => $product->is_available]);

        return back()->with('success', __('messages.saved'));
    }

    public function activity()
    {
        return view('admin.activity', ['logs' => ActivityLog::with('user')->latest()->paginate(30)]);
    }

    public function homepage()
    {
        return view('admin.homepage', ['banners' => HomepageBanner::with('translations')->orderBy('sort_order')->get()]);
    }

    public function storeBanner(Request $request)
    {
        $banner = new HomepageBanner;
        $this->saveBanner($request, $banner);

        return back()->with('success', __('messages.saved'));
    }

    public function updateBanner(Request $request, HomepageBanner $banner)
    {
        $this->saveBanner($request, $banner);

        return back()->with('success', __('messages.saved'));
    }

    public function deleteBanner(HomepageBanner $banner)
    {
        if ($banner->image_path) {
            Storage::disk('public')->delete($banner->image_path);
        }
        $banner->delete();

        return back()->with('success', __('messages.deleted'));
    }

    public function categories()
    {
        return view('admin.categories.index', ['categories' => Category::with('translations')->withCount('products')->orderBy('sort_order')->paginate(20)]);
    }

    public function createCategory()
    {
        return view('admin.categories.form', ['category' => new Category]);
    }

    public function storeCategory(CategoryRequest $r)
    {
        $this->saveCategory($r, new Category);

        return redirect()->route('admin.categories.index')->with('success', __('messages.saved'));
    }

    public function editCategory(Category $category)
    {
        return view('admin.categories.form', ['category' => $category->load('translations')]);
    }

    public function updateCategory(CategoryRequest $r, Category $category)
    {
        $this->saveCategory($r, $category);

        return redirect()->route('admin.categories.index')->with('success', __('messages.saved'));
    }

    public function deleteCategory(Category $category)
    {
        if ($category->products()->withTrashed()->exists()) {
            return back()->withErrors(['category' => __('messages.category_in_use')]);
        }$category->delete();

        return back()->with('success', __('messages.deleted'));
    }

    public function products(Request $r)
    {
        $q = Product::withTrashed()->with(['translations', 'seller', 'category.translations', 'primaryImage']);
        if ($r->q) {
            $q->whereHas('translations', fn ($x) => $x->where('name', 'like', '%'.$r->q.'%'));
        }
        if ($r->filled('seller_id')) {
            $q->where('seller_id', $r->seller_id);
        }
        if ($r->filled('category_id')) {
            $q->where('category_id', $r->category_id);
        }
        if ($r->status === 'active') {
            $q->whereNull('deleted_at')->where('is_available', true);
        }
        if ($r->status === 'inactive') {
            $q->where(fn ($x) => $x->whereNotNull('deleted_at')->orWhere('is_available', false));
        }
        if ($r->status === 'out_of_stock') {
            $q->whereNull('deleted_at')->trackingQuantity()->where('quantity', 0);
        }
        if ($r->boolean('featured')) {
            $q->where('is_featured', true);
        }

        return view('admin.products', ['products' => $q->latest()->paginate(20)->withQueryString(), 'sellers' => User::where('role', 'seller')->orderBy('name')->get(), 'categories' => Category::with('translations')->orderBy('sort_order')->get()]);
    }

    public function product(Product $product)
    {
        return view('dashboard.product-show', [
            'area' => 'admin',
            'product' => $product->load(['translations', 'images', 'primaryImage', 'category.translations', 'occasions.translations', 'seller.sellerProfile.translations'])->loadCount('orderItems')->loadSum('orderItems as sold_quantity', 'quantity'),
        ]);
    }

    public function createProduct()
    {
        return view('seller.products.form', ['area' => 'admin', 'product' => new Product, 'categories' => Category::with('translations')->where('is_active', true)->orderBy('sort_order')->get(), 'occasions'=>Occasion::with('translations')->where('is_active',true)->orderBy('sort_order')->get(), 'sellers' => User::with('sellerProfile.translations')->where('role', 'seller')->where('status', 'active')->orderBy('name')->get()]);
    }

    public function storeProduct(ProductRequest $request)
    {
        $product = $this->saveProduct($request, new Product);

        return redirect()->route('admin.products.show', $product)->with('success', __('messages.saved'));
    }

    public function editProduct(Product $product)
    {
        return view('seller.products.form', ['area' => 'admin', 'product' => $product->load(['translations', 'images','occasions']), 'categories' => Category::with('translations')->where('is_active', true)->orderBy('sort_order')->get(), 'occasions'=>Occasion::with('translations')->where('is_active',true)->orderBy('sort_order')->get(), 'sellers' => User::with('sellerProfile.translations')->where('role', 'seller')->where('status', 'active')->orderBy('name')->get()]);
    }

    public function updateProduct(ProductRequest $request, Product $product)
    {
        $this->saveProduct($request, $product);

        return redirect()->route('admin.products.show', $product)->with('success', __('messages.saved'));
    }

    public function deleteProduct(Product $product)
    {
        $product->delete();

        return redirect()->route('admin.products.index')->with('success', __('messages.deleted'));
    }

    public function primaryProductImage(Product $product, ProductImage $image)
    {
        abort_unless($image->product_id === $product->id, 404);
        DB::transaction(function () use ($product, $image) {
            $product->images()->update(['is_primary' => false]);
            $image->update(['is_primary' => true]);
        });

        return back()->with('success', __('messages.saved'));
    }

    public function deleteProductImage(Product $product, ProductImage $image)
    {
        abort_unless($image->product_id === $product->id, 404);
        $this->productImages->delete($image);

        return back()->with('success', __('messages.deleted'));
    }

    public function orders(Request $r)
    {
        $q = Order::with(['customer', 'seller']);
        foreach (['status', 'seller_id', 'customer_id'] as $f) {
            if ($r->$f) {
                $q->where($f, $r->$f);
            }
        }if ($r->q) {
            $q->where('order_number', 'like', '%'.$r->q.'%');
        }if ($r->from) {
            $q->whereDate('order_date', '>=', $r->from);
        }if ($r->to) {
            $q->whereDate('order_date', '<=', $r->to);
        }

        return view('admin.orders.index', ['orders' => $q->latest()->paginate(20)->withQueryString(), 'sellers' => User::where('role', 'seller')->get(), 'customers' => User::where('role', 'customer')->get()]);
    }

    public function order(Order $order)
    {
        return view('admin.orders.show', ['order' => $order->load(['items', 'customer', 'seller', 'histories.actor'])]);
    }

    public function updateOrderStatus(Request $request, Order $order, TransitionOrderStatus $transition)
    {
        $data = $request->validate(['status' => ['required', 'in:processing,delivered,cancelled']]);
        $transition->execute($order, OrderStatus::from($data['status']), $request->user());

        return back()->with('success', __('messages.status_updated'));
    }

    public function reports()
    {
        $statuses = Order::selectRaw('status, COUNT(*) total')->groupBy('status')->get()
            ->mapWithKeys(fn (Order $group): array => [$group->status->value => (int) $group->total]);

        return view('admin.reports', ['sales' => Order::where('status', 'delivered')->selectRaw('DATE(order_date) day, SUM(total_amount) revenue, COUNT(*) orders')->groupBy('day')->orderBy('day')->limit(30)->get(), 'statuses' => $statuses, 'popular' => Product::with('translations')->withSum('orderItems as sold', 'quantity')->orderByDesc('sold')->limit(10)->get(), 'sellerSales' => User::where('role', 'seller')->withSum(['sellerOrders as revenue' => fn ($q) => $q->where('status', 'delivered')], 'total_amount')->orderByDesc('revenue')->limit(10)->get()]);
    }

    private function saveProduct(ProductRequest $request, Product $product): Product
    {
        return DB::transaction(function () use ($request, $product) {
            $data = $request->validated();
            $seller = User::whereKey($data['seller_id'])->where('role', 'seller')->firstOrFail();
            $product->fill(['seller_id'=>$seller->id,'category_id'=>$data['category_id'],'price'=>$data['price'],'quantity'=>$data['quantity'],'limits_production'=>$request->boolean('limits_production'),'fulfillment_type'=>$data['fulfillment_type']??'ready_stock','supports_customization'=>$request->boolean('supports_customization'),'customization_options'=>$request->boolean('supports_customization')?array_values($data['customization_fields']??[]):null,'min_preparation_days'=>$data['min_preparation_days']??0,'max_preparation_days'=>$data['max_preparation_days']??null,'preorder_available_at'=>$data['preorder_available_at']??null,'is_available'=>$request->boolean('is_available'),'is_featured'=>$request->boolean('is_featured')]);
            if (! $product->exists) {
                $product->slug = $this->productSlugs->generate($data['name_ar'], $data['name_en'] ?? null);
            }
            $product->save();
            foreach (['ar', 'en'] as $locale) {
                if ($locale === 'ar' || ! empty($data['name_'.$locale])) {
                    $product->translations()->updateOrCreate(['locale' => $locale], ['name' => $data['name_'.$locale], 'description' => $data['description_'.$locale] ?? null]);
                }
            }
            $this->productImages->addFromRequest($product, $request);
            $product->occasions()->sync($data['occasion_ids'] ?? []);

            return $product;
        });
    }

    private function saveCategory(CategoryRequest $r, Category $c): void
    {
        DB::transaction(function () use ($r, $c) {
            $d = $r->validated();
            $c->fill(['slug' => $d['slug'], 'sort_order' => $d['sort_order'], 'is_active' => $r->boolean('is_active')]);
            if ($r->boolean('remove_image')) {
                if ($c->image_path) Storage::disk('public')->delete($c->image_path);
                $c->image_path = null;
                $c->image_url = null;
            } elseif ($r->hasFile('image')) {
                if ($c->image_path) Storage::disk('public')->delete($c->image_path);
                $c->image_path = $r->file('image')->store('categories', 'public');
                $c->image_url = null;
            } elseif ($r->filled('image_url')) {
                if ($c->image_path) Storage::disk('public')->delete($c->image_path);
                $c->image_path = null;
                $c->image_url = $d['image_url'];
            }$c->save();
            foreach (['ar', 'en'] as $l) {
                if ($l === 'ar' || ! empty($d['name_'.$l])) {
                    $c->translations()->updateOrCreate(['locale' => $l], ['name' => $d['name_'.$l], 'description' => $d['description_'.$l] ?? null]);
                }
            }
        });
    }

    private function saveBanner(Request $request, HomepageBanner $banner): void
    {
        $data = $request->validate(['title_ar' => 'required|string|max:180', 'subtitle_ar' => 'nullable|string|max:500', 'title_en' => 'nullable|string|max:180', 'subtitle_en' => 'nullable|string|max:500', 'link' => 'nullable|string|max:255', 'sort_order' => 'required|integer|min:0', 'is_active' => 'nullable|boolean', 'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120']);
        $banner->fill(['link' => $data['link'] ?? null, 'sort_order' => $data['sort_order'], 'is_active' => $request->boolean('is_active')]);
        if ($request->hasFile('image')) {
            if ($banner->image_path) {
                Storage::disk('public')->delete($banner->image_path);
            }
            $banner->image_path = $request->file('image')->store('homepage', 'public');
        }
        $banner->save();
        foreach (['ar', 'en'] as $locale) {
            if ($locale === 'ar' || ! empty($data['title_'.$locale])) {
                $banner->translations()->updateOrCreate(['locale' => $locale], ['title' => $data['title_'.$locale], 'subtitle' => $data['subtitle_'.$locale] ?? null]);
            }
        }
    }
}
