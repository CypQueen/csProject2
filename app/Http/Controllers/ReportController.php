<?php
namespace App\Http\Controllers;
use App\Http\Requests\ReportFilterRequest;
use App\Models\Category;
use App\Models\Occasion;
use App\Models\Product;
use App\Models\User;
use App\Services\MarketplaceReportService;
use App\Services\XlsxReportExporter;
class ReportController extends Controller
{
    public function show(ReportFilterRequest $request,MarketplaceReportService $reports,string $report='overview')
    {
        $area=$request->routeIs('seller.*')?'seller':'admin';
        abort_unless($request->user()->role->value===$area,403);$data=$reports->build($area,$report,$request);
        return view('reports.show',$data+['options'=>$this->options($area,$request)]);
    }
    public function print(ReportFilterRequest $request,MarketplaceReportService $reports,string $report)
    {
        $area=$request->routeIs('seller.*')?'seller':'admin';
        abort_unless($request->user()->role->value===$area,403);$data=$reports->build($area,$report,$request,true);$data['rows']=$data['query']->limit(5000)->get();
        return view('reports.print',$data);
    }
    public function export(ReportFilterRequest $request,MarketplaceReportService $reports,XlsxReportExporter $excel,string $report)
    {
        $area=$request->routeIs('seller.*')?'seller':'admin';
        abort_unless($request->user()->role->value===$area,403);$data=$reports->build($area,$report,$request,true);$name='Homemade_'.str_replace('-','_',ucwords($report,'-')).'_Report_'.now()->format('Y-m').'.xlsx';return $excel->stream($data,$name);
    }
    private function options(string $area,ReportFilterRequest $request):array{return ['sellers'=>$area==='admin'?User::where('role','seller')->orderBy('name')->get(['id','name']):collect(),'customers'=>User::where('role','customer')->orderBy('name')->limit(500)->get(['id','name']),'categories'=>Category::with('translations')->orderBy('sort_order')->get(),'products'=>Product::when($area==='seller',fn($q)=>$q->where('seller_id',$request->user()->id))->with('translations')->orderBy('id')->limit(500)->get(),'occasions'=>Occasion::with('translations')->orderBy('sort_order')->get()];}
}
