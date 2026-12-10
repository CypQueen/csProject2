<?php
namespace Tests\Feature;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class ReportsModuleTest extends TestCase
{
    use RefreshDatabase;
    public function test_seller_sales_report_is_scoped_and_aggregated():void
    {
        [$seller,$product]=$this->catalog('mine');[$other,$otherProduct]=$this->catalog('other');$customer=User::factory()->customer()->create();
        $this->order($seller,$customer,$product,120,'delivered');$this->order($other,$customer,$otherProduct,999,'delivered');
        $this->actingAs($seller)->get(route('seller.reports',['report'=>'sales','period'=>'year']))->assertOk()->assertSee('120.00')->assertDontSee('999.00')->assertSee(__('reports.metrics.total_orders'));
    }
    public function test_report_filters_status_date_and_category():void
    {
        [$seller,$product]=$this->catalog('filters');$customer=User::factory()->customer()->create();$this->order($seller,$customer,$product,50,'delivered');$this->order($seller,$customer,$product,80,'cancelled');
        $this->actingAs($seller)->get(route('seller.reports',['report'=>'orders','period'=>'custom','from'=>now()->subDay()->toDateString(),'to'=>now()->addDay()->toDateString(),'status'=>'delivered','category_id'=>$product->category_id]))->assertOk()->assertSee('50.00')->assertDontSee('80.00');
    }
    public function test_admin_access_export_and_print_are_functional():void
    {
        $admin=User::factory()->admin()->create();$customer=User::factory()->customer()->create();
        $this->actingAs($admin)->get(route('admin.reports',['report'=>'sellers']))->assertOk();
        $export=$this->actingAs($admin)->get(route('admin.reports.export',['report'=>'sales','period'=>'year']));$export->assertOk()->assertHeader('content-type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');$this->assertStringStartsWith('PK',$export->streamedContent());
        $this->actingAs($admin)->get(route('admin.reports.print',['report'=>'orders']))->assertOk()->assertSee(__('reports.printed_at'));
        $this->actingAs($customer)->get(route('admin.reports',['report'=>'sales']))->assertForbidden();
    }
    public function test_empty_report_and_english_labels_render():void
    {
        $seller=$this->seller('empty');$seller->update(['locale'=>'en']);
        $this->actingAs($seller)->withSession(['locale'=>'en'])->get(route('seller.reports',['report'=>'customers']))->assertOk()->assertSee('Customers Report')->assertSee('No data matches');
    }
    public function test_every_seller_and_admin_report_page_renders():void
    {
        $seller=$this->seller('all-reports');$admin=User::factory()->admin()->create();
        foreach(\App\Services\MarketplaceReportService::SELLER as $type)$this->actingAs($seller)->get(route('seller.reports',['report'=>$type]))->assertOk();
        foreach(\App\Services\MarketplaceReportService::ADMIN as $type)$this->actingAs($admin)->get(route('admin.reports',['report'=>$type]))->assertOk();
    }
    public function test_order_summary_uses_a_clean_aggregate_query():void
    {
        $admin=User::factory()->admin()->create();$queries=[];
        DB::listen(function($query)use(&$queries){if(str_contains($query->sql,'total_orders'))$queries[]=$query->sql;});
        $this->actingAs($admin)->get(route('admin.reports'))->assertOk();
        $this->assertNotEmpty($queries);
        $this->assertStringNotContainsString('orders.*',$queries[0]);
        $this->assertStringNotContainsString('items_count',$queries[0]);
    }
    private function seller(string $slug):User{$user=User::factory()->seller()->create();$profile=SellerProfile::create(['user_id'=>$user->id,'slug'=>$slug,'business_type'=>'craft','is_active'=>true,'approval_status'=>'approved']);$profile->translations()->create(['locale'=>'ar','name'=>'متجر']);return$user;}
    private function catalog(string $slug):array{$seller=$this->seller($slug);$category=Category::factory()->create(['is_active'=>true]);$category->translations()->create(['locale'=>'ar','name'=>'تصنيف']);$product=Product::factory()->create(['seller_id'=>$seller,'category_id'=>$category,'price'=>25]);$product->translations()->create(['locale'=>'ar','name'=>'منتج '.$slug]);return[$seller,$product];}
    private function order(User $seller,User $customer,Product $product,float $total,string $status):Order{$order=Order::factory()->create(['seller_id'=>$seller,'customer_id'=>$customer,'total_amount'=>$total,'status'=>$status,'order_date'=>now()]);$order->items()->create(['product_id'=>$product->id,'product_name'=>'منتج','quantity'=>2,'unit_price'=>$total/2,'subtotal'=>$total]);return$order;}
}
