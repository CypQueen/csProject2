<?php
namespace App\Services;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\CustomProductRequest;
use App\Models\Occasion;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductRequestOffer;
use App\Models\SellerProfile;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MarketplaceReportService
{
    public const SELLER=['overview','sales','orders','products','inventory','best-selling','fulfillment','requests','customers'];
    public const ADMIN=['overview','sales','orders','sellers','stores','customers','products','categories','inventory','requests','occasions','locations','activity'];

    public function period(Request $request):array
    {
        $period=$request->input('period','month');$now=now();
        [$from,$to]=match($period){'today'=>[$now->copy()->startOfDay(),$now->copy()->endOfDay()],'week'=>[$now->copy()->startOfWeek(),$now->copy()->endOfWeek()],'year'=>[$now->copy()->startOfYear(),$now->copy()->endOfYear()],'custom'=>[Carbon::parse($request->input('from',$now->copy()->startOfMonth()))->startOfDay(),Carbon::parse($request->input('to',$now))->endOfDay()],default=>[$now->copy()->startOfMonth(),$now->copy()->endOfMonth()]};
        return compact('period','from','to');
    }

    public function build(string $area,string $type,Request $request,bool $forExport=false):array
    {
        $allowed=$area==='seller'?self::SELLER:self::ADMIN;abort_unless(in_array($type,$allowed,true),404);
        $range=$this->period($request);$sellerId=$area==='seller'?$request->user()->id:null;
        $definition=match($type){
            'sales','orders','overview'=>$this->orders($type,$range,$request,$sellerId),
            'products','inventory','best-selling'=>$this->products($type,$range,$request,$sellerId),
            'fulfillment'=>$this->fulfillment($range,$request,$sellerId),
            'requests'=>$this->requests($range,$request,$sellerId),
            'customers'=>$this->customers($range,$request,$sellerId),
            'sellers','stores'=>$this->sellers($type,$range,$request),
            'categories'=>$this->categories($range,$request),
            'occasions'=>$this->occasions($range,$request),
            'locations'=>$this->locations($range,$request),
            'activity'=>$this->activity($range,$request),
        };
        $definition+=['area'=>$area,'type'=>$type,'period'=>$range,'title'=>__('reports.'.$area.'.'.$type),'filters'=>$request->query()];
        if(!$forExport)$definition['rows']=$definition['query']->paginate(20)->withQueryString();
        return $definition;
    }

    private function orders(string $type,array $range,Request $r,?int $sellerId):array
    {
        $q=Order::query()->with(['customer','seller.sellerProfile.translations'])->withCount('items')->withSum('items as sold_quantity','quantity')->withMin('items as requested_date','requested_completion_date');
        if($sellerId)$q->where('seller_id',$sellerId);$this->orderFilters($q,$range,$r,!$sellerId);
        // Keep aggregates on a clean query. Cloning the presentation query would retain
        // orders.* and relationship subselects, which MySQL ONLY_FULL_GROUP_BY rejects.
        $aggregate=Order::query();
        if($sellerId)$aggregate->where('seller_id',$sellerId);$this->orderFilters($aggregate,$range,$r,!$sellerId);
        $summary=(clone $aggregate)->selectRaw("COUNT(*) total_orders, COALESCE(SUM((SELECT COALESCE(SUM(quantity),0) FROM order_items WHERE order_items.order_id=orders.id)),0) sold_quantity, COALESCE(SUM(CASE WHEN status='delivered' THEN total_amount ELSE 0 END),0) total_sales, COALESCE(AVG(CASE WHEN status='delivered' THEN total_amount END),0) average_order")->first();
        $status=(clone $aggregate)->selectRaw('status,COUNT(*) total')->groupBy('status')->pluck('total','status')->mapWithKeys(fn($v,$k)=>[$k instanceof \BackedEnum?$k->value:$k=>(int)$v]);
        $columns=['order_number'=>'reports.order_number','date'=>'reports.date','customer'=>'reports.customer','items'=>'reports.item_count','status'=>'reports.status','requested'=>'reports.requested_date','total'=>'reports.total'];
        return ['query'=>$q->latest('order_date'),'columns'=>$columns,'summary'=>['total_orders'=>(int)$summary->total_orders,'sold_quantity'=>(int)$summary->sold_quantity,'total_sales'=>(float)$summary->total_sales,'average_order'=>(float)$summary->average_order]+$status->all(),'map'=>fn($o)=>[$o->order_number,$o->order_date->format('Y-m-d'),$o->customer?->name,$o->items_count,$o->status->value,$o->requested_date?Carbon::parse($o->requested_date)->format('Y-m-d'):'—',(float)$o->total_amount]];
    }

    private function products(string $type,array $range,Request $r,?int $sellerId):array
    {
        $items=fn($q)=>$q->whereHas('order',fn($o)=>$o->whereBetween('order_date',[$range['from'],$range['to']])->where('status','delivered'));
        $q=Product::query()->with(['translations','category.translations'])->withSum(['orderItems as sold_quantity'=>$items],'quantity')->withCount(['orderItems as orders_count'=>fn($i)=>$items($i)->select(DB::raw('COUNT(DISTINCT order_id)'))])->withSum(['orderItems as sales_value'=>$items],'subtotal');
        if($sellerId)$q->where('seller_id',$sellerId);if($r->category_id)$q->where('category_id',$r->category_id);if($r->product_id)$q->whereKey($r->product_id);if($r->occasion_id)$q->whereHas('occasions',fn($o)=>$o->whereKey($r->occasion_id));if($r->fulfillment_type)$q->where('fulfillment_type',$r->fulfillment_type);if($r->city)$q->whereHas('seller.sellerProfile',fn($p)=>$p->where('city',$r->city));if($r->region)$q->whereHas('seller.sellerProfile',fn($p)=>$p->where('region',$r->region));if($r->q)$q->whereHas('translations',fn($t)=>$t->where('name','like','%'.$r->q.'%'));
        if($type==='inventory')$q->orderBy('quantity');elseif($type==='best-selling')$q->orderByDesc('sold_quantity');else $q->orderByDesc('sales_value');
        $summary=['products'=>(clone $q)->reorder()->count(),'available'=>(clone $q)->reorder()->where('is_available',true)->withAvailableQuantity()->count(),'low_stock'=>(clone $q)->reorder()->trackingQuantity()->whereBetween('quantity',[1,5])->count(),'out_of_stock'=>(clone $q)->reorder()->trackingQuantity()->where('quantity',0)->count()];
        $columns=['product'=>'reports.product','category'=>'reports.category','fulfillment'=>'reports.fulfillment_type','price'=>'reports.price','quantity'=>'reports.current_quantity','sold'=>'reports.sold_quantity','orders'=>'reports.orders_count','sales'=>'reports.sales_value'];
        return ['query'=>$q,'columns'=>$columns,'summary'=>$summary,'map'=>fn($p)=>[$p->translated('name'),$p->category?->translated('name'),$p->fulfillment_type->value,(float)$p->price,$p->quantity,(int)($p->sold_quantity??0),(int)($p->orders_count??0),(float)($p->sales_value??0)]];
    }

    private function fulfillment(array $range,Request $r,int $sellerId):array
    {
        $q=Order::query()->where('seller_id',$sellerId)->whereBetween('order_date',[$range['from'],$range['to']])->withMin(['histories as processing_at'=>fn($h)=>$h->where('status','processing')],'created_at')->withMin(['histories as completed_at'=>fn($h)=>$h->where('status','delivered')],'created_at')->withMin('items as requested_date','requested_completion_date');
        if($r->status)$q->where('status',$r->status);
        $all=(clone $q)->get(['id','order_number','order_date']);$completed=$all->filter(fn($o)=>$o->completed_at);$avg=$completed->avg(fn($o)=>$o->processing_at?Carbon::parse($o->processing_at)->diffInHours(Carbon::parse($o->completed_at)):$o->order_date->diffInHours(Carbon::parse($o->completed_at)));$onTime=$completed->filter(fn($o)=>!$o->requested_date||Carbon::parse($o->completed_at)->lte(Carbon::parse($o->requested_date)->endOfDay()))->count();
        return ['query'=>$q->latest('order_date'),'columns'=>['order'=>'reports.order_number','date'=>'reports.order_date','processing'=>'reports.processing_date','completion'=>'reports.completion_date','requested'=>'reports.requested_date','duration'=>'reports.preparation_duration','timing'=>'reports.timing'],'summary'=>['average_preparation'=>$avg?round($avg,1):0,'on_time_percentage'=>$completed->count()?round($onTime/$completed->count()*100,1):0],'map'=>function($o){$end=$o->completed_at?Carbon::parse($o->completed_at):null;$start=$o->processing_at?Carbon::parse($o->processing_at):$o->order_date;$onTime=$end&&(!$o->requested_date||$end->lte(Carbon::parse($o->requested_date)->endOfDay()));return[$o->order_number,$o->order_date->format('Y-m-d'),$o->processing_at?Carbon::parse($o->processing_at)->format('Y-m-d H:i'):'—',$end?->format('Y-m-d H:i')??'—',$o->requested_date?Carbon::parse($o->requested_date)->format('Y-m-d'):'—',$end?$start->diffInHours($end).' '.__('reports.hours'):'—',$end?($onTime?'on_time':'late'):'—'];}];
    }

    private function requests(array $range,Request $r,?int $sellerId):array
    {
        $q=ProductRequestOffer::query()->with(['request.category.translations','seller.sellerProfile.translations'])->whereBetween('created_at',[$range['from'],$range['to']]);if($sellerId)$q->where('seller_id',$sellerId);elseif($r->seller_id)$q->where('seller_id',$r->seller_id);if($r->status)$q->where('status',$r->status);if($r->category_id)$q->whereHas('request',fn($x)=>$x->where('category_id',$r->category_id));
        $total=(clone $q)->count();$accepted=(clone $q)->where('status','accepted')->count();
        return ['query'=>$q->latest(),'columns'=>['request'=>'reports.request','category'=>'reports.category','seller'=>'reports.seller_label','price'=>'reports.offered_price','preparation'=>'reports.preparation_time','status'=>'reports.offer_status','accepted'=>'reports.accepted'],'summary'=>['total_offers'=>$total,'accepted_offers'=>$accepted,'acceptance_rate'=>$total?round($accepted/$total*100,1):0],'map'=>fn($o)=>[$o->request?->title,$o->request?->category?->translated('name'),$o->seller?->sellerProfile?->translated('name'),(float)$o->price,$o->preparation_days,$o->status,$o->accepted_at?'yes':'no']];
    }

    private function customers(array $range,Request $r,?int $sellerId):array
    {
        $orders=fn($q)=>$q->whereBetween('order_date',[$range['from'],$range['to']])->when($sellerId,fn($x)=>$x->where('seller_id',$sellerId));
        $q=User::where('role','customer')->whereHas('customerOrders',$orders)->withCount(['customerOrders as orders_count'=>$orders])->withSum(['customerOrders as purchases'=>$orders],'total_amount')->withMax(['customerOrders as last_order_at'=>$orders],'order_date');if($r->q)$q->where(fn($x)=>$x->where('name','like','%'.$r->q.'%')->orWhere('email','like','%'.$r->q.'%'));$q->orderByDesc('purchases');
        $repeatCustomers=User::where('role','customer')->whereHas('customerOrders',$orders,'>=',2)->count();
        return ['query'=>$q,'columns'=>['customer'=>'reports.customer','email'=>'reports.email','orders'=>'reports.orders_count','purchases'=>'reports.total_purchases','last'=>'reports.last_order','repeat'=>'reports.repeat_customer'],'summary'=>['customers'=>(clone $q)->count(),'repeat_customers'=>$repeatCustomers],'map'=>fn($u)=>[$u->name,$u->email,$u->orders_count,(float)$u->purchases,$u->last_order_at?Carbon::parse($u->last_order_at)->format('Y-m-d'):'—',$u->orders_count>1?'yes':'no']];
    }

    private function sellers(string $type,array $range,Request $r):array
    {
        $orders=fn($q)=>$q->whereBetween('order_date',[$range['from'],$range['to']]);$avgExpression=DB::connection()->getDriverName()==='sqlite'?'AVG((julianday(order_status_histories.created_at)-julianday(orders.order_date))*24)':'AVG(TIMESTAMPDIFF(HOUR,orders.order_date,order_status_histories.created_at))';$q=User::where('role','seller')->with('sellerProfile.translations')->withCount('products')->withCount(['sellerOrders as orders_count'=>$orders,'sellerOrders as delivered_orders'=>fn($o)=>$orders($o)->where('status','delivered'),'sellerOrders as cancelled_orders'=>fn($o)=>$orders($o)->where('status','cancelled')])->withSum(['sellerOrders as sales_value'=>fn($o)=>$orders($o)->where('status','delivered')],'total_amount')->selectSub(fn($s)=>$s->from('orders')->join('order_status_histories','order_status_histories.order_id','=','orders.id')->whereColumn('orders.seller_id','users.id')->where('order_status_histories.status','delivered')->whereBetween('orders.order_date',[$range['from'],$range['to']])->selectRaw($avgExpression),'average_preparation');if($r->seller_id)$q->whereKey($r->seller_id);if($r->city)$q->whereHas('sellerProfile',fn($p)=>$p->where('city',$r->city));$q->orderByDesc('sales_value');
        return ['query'=>$q,'columns'=>['seller'=>'reports.seller_label','store'=>'reports.store','member'=>'reports.member_since','verified'=>'reports.verified','products'=>'reports.products_count','orders'=>'reports.orders_count','delivered'=>'reports.delivered_orders','cancelled'=>'reports.cancelled_orders','rate'=>'reports.completion_rate','average'=>'reports.average_preparation','sales'=>'reports.sales_value'],'summary'=>['sellers'=>(clone $q)->count(),'verified'=>(clone $q)->whereHas('sellerProfile',fn($p)=>$p->where('is_verified',true))->count()],'map'=>fn($u)=>[$u->name,$u->sellerProfile?->translated('name'),$u->created_at->format('Y-m-d'),$u->sellerProfile?->is_verified?'yes':'no',$u->products_count,$u->orders_count,$u->delivered_orders,$u->cancelled_orders,($u->orders_count-$u->cancelled_orders)>0?round($u->delivered_orders/($u->orders_count-$u->cancelled_orders)*100,1):0,$u->average_preparation?round($u->average_preparation,1).' '.__('reports.hours'):'—',(float)($u->sales_value??0)]];
    }

    private function categories(array $range,Request $r):array{return $this->taxonomy(Category::query(),$range,$r,'category_id');}
    private function occasions(array $range,Request $r):array{return $this->taxonomy(Occasion::query(),$range,$r,'occasion_id');}
    private function taxonomy(Builder $q,array $range,Request $r,string $filter):array
    {
        $q->with('translations')->withCount('products')->selectSub(fn($s)=>$s->from('order_items')->join('products','products.id','=','order_items.product_id')->join('orders','orders.id','=','order_items.order_id')->when($filter==='category_id',fn($x)=>$x->whereColumn('products.category_id',str_starts_with($filter,'category')?'categories.id':'occasions.id'),fn($x)=>$x->join('occasion_product','occasion_product.product_id','=','products.id')->whereColumn('occasion_product.occasion_id','occasions.id'))->whereBetween('orders.order_date',[$range['from'],$range['to']])->where('orders.status','delivered')->selectRaw('COUNT(DISTINCT orders.id)'),'orders_count')->selectSub(fn($s)=>$s->from('order_items')->join('products','products.id','=','order_items.product_id')->join('orders','orders.id','=','order_items.order_id')->when($filter==='category_id',fn($x)=>$x->whereColumn('products.category_id','categories.id'),fn($x)=>$x->join('occasion_product','occasion_product.product_id','=','products.id')->whereColumn('occasion_product.occasion_id','occasions.id'))->whereBetween('orders.order_date',[$range['from'],$range['to']])->where('orders.status','delivered')->selectRaw('COALESCE(SUM(order_items.quantity),0)'),'sold_quantity')->selectSub(fn($s)=>$s->from('order_items')->join('products','products.id','=','order_items.product_id')->join('orders','orders.id','=','order_items.order_id')->when($filter==='category_id',fn($x)=>$x->whereColumn('products.category_id','categories.id'),fn($x)=>$x->join('occasion_product','occasion_product.product_id','=','products.id')->whereColumn('occasion_product.occasion_id','occasions.id'))->whereBetween('orders.order_date',[$range['from'],$range['to']])->where('orders.status','delivered')->selectRaw('COALESCE(SUM(order_items.subtotal),0)'),'sales_value')->orderByDesc('sales_value');if($r->$filter)$q->whereKey($r->$filter);
        return ['query'=>$q,'columns'=>['name'=>'reports.name','products'=>'reports.products_count','orders'=>'reports.orders_count','sold'=>'reports.sold_quantity','sales'=>'reports.sales_value'],'summary'=>['records'=>(clone $q)->count()],'map'=>fn($x)=>[$x->translated('name'),$x->products_count,(int)$x->orders_count,(int)$x->sold_quantity,(float)$x->sales_value]];
    }

    private function locations(array $range,Request $r):array
    {
        $q=SellerProfile::query()->selectRaw("COALESCE(NULLIF(city,''),'—') city, COALESCE(NULLIF(region,''),'—') region, COUNT(*) stores_count")->selectSub(fn($s)=>$s->from('addresses')->whereColumn(DB::raw("COALESCE(NULLIF(addresses.city,''),'—')"),DB::raw("COALESCE(NULLIF(seller_profiles.city,''),'—')"))->selectRaw('COUNT(DISTINCT user_id)'),'customers_count')->selectSub(fn($s)=>$s->from('orders')->join('users','users.id','=','orders.seller_id')->join('seller_profiles as sp','sp.user_id','=','users.id')->whereColumn(DB::raw("COALESCE(NULLIF(sp.city,''),'—')"),DB::raw("COALESCE(NULLIF(seller_profiles.city,''),'—')"))->whereBetween('orders.order_date',[$range['from'],$range['to']])->selectRaw('COUNT(*)'),'orders_count')->selectSub(fn($s)=>$s->from('orders')->join('users','users.id','=','orders.seller_id')->join('seller_profiles as sp','sp.user_id','=','users.id')->whereColumn(DB::raw("COALESCE(NULLIF(sp.city,''),'—')"),DB::raw("COALESCE(NULLIF(seller_profiles.city,''),'—')"))->whereBetween('orders.order_date',[$range['from'],$range['to']])->where('orders.status','delivered')->selectRaw('COALESCE(SUM(total_amount),0)'),'sales_value')->groupBy('city','region')->orderBy('city');if($r->city)$q->where('city',$r->city);if($r->region)$q->where('region',$r->region);
        return ['query'=>$q,'columns'=>['city'=>'reports.city','region'=>'reports.region','stores'=>'reports.stores_count','customers'=>'reports.customers','orders'=>'reports.orders_count','sales'=>'reports.sales_value'],'summary'=>['locations'=>(clone $q)->count()],'map'=>fn($x)=>[$x->city,$x->region,$x->stores_count,$x->customers_count,$x->orders_count,(float)$x->sales_value]];
    }

    private function activity(array $range,Request $r):array
    {
        $q=ActivityLog::with('user')->whereBetween('created_at',[$range['from'],$range['to']]);if($r->q)$q->where('action','like','%'.$r->q.'%');$summary=['new_users'=>User::whereBetween('created_at',[$range['from'],$range['to']])->count(),'new_sellers'=>User::where('role','seller')->whereBetween('created_at',[$range['from'],$range['to']])->count(),'new_stores'=>SellerProfile::whereBetween('created_at',[$range['from'],$range['to']])->count(),'new_products'=>Product::whereBetween('created_at',[$range['from'],$range['to']])->count(),'orders'=>Order::whereBetween('order_date',[$range['from'],$range['to']])->count(),'product_requests'=>CustomProductRequest::whereBetween('created_at',[$range['from'],$range['to']])->count(),'offers'=>ProductRequestOffer::whereBetween('created_at',[$range['from'],$range['to']])->count(),'store_follows'=>DB::table('store_follows')->whereBetween('created_at',[$range['from'],$range['to']])->count()];
        return ['query'=>$q->latest(),'columns'=>['date'=>'reports.date','user'=>'reports.user','action'=>'reports.action','entity'=>'reports.entity'],'summary'=>$summary,'map'=>fn($x)=>[$x->created_at->format('Y-m-d H:i'),$x->user?->name,$x->action,class_basename($x->subject_type??'—')]];
    }

    private function orderFilters(Builder $q,array $range,Request $r,bool $admin):void
    {
        $q->whereBetween('order_date',[$range['from'],$range['to']]);if($r->status&&in_array($r->status,['new','processing','delivered','cancelled']))$q->where('status',$r->status);if($admin&&$r->seller_id)$q->where('seller_id',$r->seller_id);if($r->customer_id)$q->where('customer_id',$r->customer_id);if($r->product_id)$q->whereHas('items',fn($i)=>$i->where('product_id',$r->product_id));if($r->category_id)$q->whereHas('items.product',fn($p)=>$p->where('category_id',$r->category_id));if($r->occasion_id)$q->whereHas('items.product.occasions',fn($o)=>$o->whereKey($r->occasion_id));if($r->city)$q->whereHas('seller.sellerProfile',fn($p)=>$p->where('city',$r->city));if($r->region)$q->whereHas('seller.sellerProfile',fn($p)=>$p->where('region',$r->region));if($r->q)$q->where(fn($x)=>$x->where('order_number','like','%'.$r->q.'%')->orWhereHas('customer',fn($u)=>$u->where('name','like','%'.$r->q.'%')));
    }
}
