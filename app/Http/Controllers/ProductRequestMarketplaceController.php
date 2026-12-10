<?php
namespace App\Http\Controllers;
use App\Actions\AcceptProductRequestOffer;
use App\Models\Category;
use App\Models\CustomProductRequest;
use App\Models\ProductRequestOffer;
use App\Notifications\MarketplaceEventNotification;
use Illuminate\Http\Request;

class ProductRequestMarketplaceController extends Controller
{
    public function customerIndex(Request $request) { return view('requests.customer-index',['requests'=>$request->user()->productRequests()->withCount('offers')->latest()->paginate(12)]); }
    public function create() { return view('requests.create',['categories'=>Category::with('translations')->where('is_active',true)->orderBy('sort_order')->get()]); }
    public function store(Request $request)
    {
        $data=$request->validate(['title'=>'required|string|max:180','category_id'=>'nullable|exists:categories,id','description'=>'required|string|max:5000','quantity'=>'required|integer|min:1|max:1000','budget_min'=>'nullable|numeric|min:0','budget_max'=>'nullable|numeric|gte:budget_min','city'=>'nullable|string|max:100','region'=>'nullable|string|max:100','requested_date'=>'nullable|date|after_or_equal:today','reference_image'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:5120']);
        $data['reference_image_path']=$request->hasFile('reference_image')?$request->file('reference_image')->store('product-requests','local'):null; unset($data['reference_image']);
        $record=$request->user()->productRequests()->create($data);
        return redirect()->route('customer.requests.show',$record)->with('success',__('advanced.request_created'));
    }
    public function customerShow(Request $request, CustomProductRequest $productRequest)
    {
        abort_unless($productRequest->customer_id===$request->user()->id,403);
        return view('requests.customer-show',['request'=>$productRequest->load(['category.translations','offers.seller.sellerProfile.translations'])]);
    }
    public function sellerIndex(Request $request)
    {
        $q=CustomProductRequest::with(['category.translations','customer'])->where('status','open');
        if($request->category_id)$q->where('category_id',$request->category_id);
        if($request->city)$q->where('city',$request->city);
        return view('requests.seller-index',['requests'=>$q->latest()->paginate(15)->withQueryString()]);
    }
    public function sellerShow(Request $request, CustomProductRequest $productRequest)
    {
        abort_unless($productRequest->status==='open'||$productRequest->offers()->where('seller_id',$request->user()->id)->exists(),404);
        return view('requests.seller-show',['request'=>$productRequest->load('category.translations'),'offer'=>$productRequest->offers()->where('seller_id',$request->user()->id)->first()]);
    }
    public function offer(Request $request, CustomProductRequest $productRequest)
    {
        abort_unless($productRequest->status==='open',422);
        $data=$request->validate(['price'=>'required|numeric|min:0.01','preparation_days'=>'nullable|integer|min:0|max:730','expected_completion_date'=>'nullable|date|after_or_equal:today','message'=>'nullable|string|max:2000']);
        $offer=$productRequest->offers()->updateOrCreate(['seller_id'=>$request->user()->id],$data+['status'=>'pending']);
        $productRequest->customer->notify(new MarketplaceEventNotification('notifications.new_request_offer',route('customer.requests.show',$productRequest),['request_title'=>$productRequest->title]));
        return back()->with('success',__('advanced.offer_saved'));
    }
    public function accept(Request $request, CustomProductRequest $productRequest, ProductRequestOffer $offer, AcceptProductRequestOffer $action)
    {
        $order=$action->execute($productRequest,$offer,$request->user());
        return redirect()->route('customer.orders.show',$order)->with('success',__('advanced.offer_accepted'));
    }
}
