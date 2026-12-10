<?php
namespace App\Http\Controllers;
use App\Models\CartItem;
use App\Models\CustomProductRequest;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
class SecureMarketplaceImageController extends Controller
{
    public function cart(Request $request,CartItem $cartItem){abort_unless($cartItem->user_id===$request->user()->id,403);return $this->file($cartItem->customization_reference_path);}
    public function order(Request $request,OrderItem $orderItem){$order=$orderItem->order;abort_unless($request->user()->role->value==='admin'||$order->customer_id===$request->user()->id||$order->seller_id===$request->user()->id,403);return $this->file($orderItem->customization_reference_path);}
    public function productRequest(Request $request,CustomProductRequest $productRequest){$allowed=$productRequest->customer_id===$request->user()->id||($request->user()->role->value==='seller'&&($productRequest->status==='open'||$productRequest->offers()->where('seller_id',$request->user()->id)->exists()))||$request->user()->role->value==='admin';abort_unless($allowed,403);return $this->file($productRequest->reference_image_path);}
    private function file(?string $path){abort_unless($path&&Storage::disk('local')->exists($path),404);return Storage::disk('local')->response($path,null,['Cache-Control'=>'private, max-age=300']);}
}
