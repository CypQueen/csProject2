<?php

namespace App\Services;

use App\Models\SellerProfile;
use Illuminate\Support\Facades\DB;

class SellerTrustMetrics
{
    public function for(SellerProfile $store): array
    {
        $stats = $store->user->sellerOrders()->selectRaw("SUM(CASE WHEN status='delivered' THEN 1 ELSE 0 END) completed, SUM(CASE WHEN status!='cancelled' THEN 1 ELSE 0 END) eligible")->first();
        $completed = (int) ($stats->completed ?? 0);
        $eligible = (int) ($stats->eligible ?? 0);
        $delivered = DB::table('order_status_histories')->selectRaw('order_id, MIN(created_at) delivered_at')->where('status','delivered')->groupBy('order_id');
        $expression = DB::connection()->getDriverName()==='sqlite' ? 'AVG((julianday(delivered.delivered_at)-julianday(orders.order_date))*24)' : 'AVG(TIMESTAMPDIFF(HOUR, orders.order_date, delivered.delivered_at))';
        $average = DB::table('orders')->joinSub($delivered,'delivered',fn($join)=>$join->on('delivered.order_id','=','orders.id'))->where('orders.seller_id',$store->user_id)->where('orders.status','delivered')->selectRaw($expression.' average')->first()?->average;
        return ['verified'=>$store->is_verified,'member_since'=>$store->user->created_at,'completed_orders'=>$completed,'completion_rate'=>$eligible ? round($completed/$eligible*100, 1) : null,'average_fulfillment_hours'=>$average === null ? null : round($average, 1)];
    }
}
