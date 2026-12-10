<?php
namespace App\Actions;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\User;
class ReorderOrder
{
    public function execute(Order $order,User $customer): array
    {
        abort_unless($order->customer_id===$customer->id,403);
        $order->load('items.product.seller.sellerProfile','items.product.category'); $added=0;$skipped=[];$changed=[];
        foreach($order->items as $line){$p=$line->product;if(!$p||!$p->isOrderableFor($line->quantity)){$skipped[]=$line->product_name;continue;} if((string)$p->price!==(string)$line->unit_price)$changed[]=$line->product_name;
            $hash=hash('sha256',json_encode([$line->customization,$line->requested_completion_date?->toDateString(),$line->customization_reference_path],JSON_UNESCAPED_UNICODE));
            $item=CartItem::firstOrNew(['user_id'=>$customer->id,'product_id'=>$p->id,'configuration_hash'=>$hash]);$wanted=($item->quantity??0)+$line->quantity;if(!$p->isOrderableFor($wanted)){$skipped[]=$line->product_name;continue;}$item->fill(['quantity'=>$wanted,'customization'=>$line->customization,'customization_reference_path'=>$line->customization_reference_path,'requested_completion_date'=>$line->requested_completion_date])->save();$added++;
        } return compact('added','skipped','changed');
    }
}
