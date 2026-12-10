<?php
namespace App\Actions;
use App\Models\Product;
use App\Notifications\MarketplaceEventNotification;
use Illuminate\Support\Facades\Notification;
class NotifyStoreFollowers
{
    public function execute(Product $product): void
    {
        if(!$product->is_available)return;
        $product->seller->sellerProfile->followers()->select('users.id','users.email')->chunkById(200,function($followers)use($product){Notification::send($followers,new MarketplaceEventNotification('notifications.followed_store_product',route('products.show',$product),['product_id'=>$product->id]));});
    }
}
