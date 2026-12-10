<?php
namespace App\Http\Controllers;
use App\Models\Occasion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class AdminOccasionController extends Controller
{
    public function index(){return view('admin.occasions.index',['occasions'=>Occasion::with('translations')->withCount('products')->orderBy('sort_order')->paginate(20)]);}
    public function create(){return view('admin.occasions.form',['occasion'=>new Occasion]);}
    public function store(Request $r){$occasion=$this->save($r,new Occasion);return redirect()->route('admin.occasions.index')->with('success',__('messages.saved'));}
    public function edit(Occasion $occasion){return view('admin.occasions.form',['occasion'=>$occasion->load('translations')]);}
    public function update(Request $r,Occasion $occasion){$this->save($r,$occasion);return redirect()->route('admin.occasions.index')->with('success',__('messages.saved'));}
    public function destroy(Occasion $occasion){abort_if($occasion->products()->exists(),422,__('advanced.occasion_in_use'));$occasion->delete();return back()->with('success',__('messages.deleted'));}
    private function save(Request $r,Occasion $occasion):Occasion{$d=$r->validate(['name_ar'=>'required|string|max:180','description_ar'=>'nullable|string|max:2000','name_en'=>'nullable|string|max:180','description_en'=>'nullable|string|max:2000','sort_order'=>'required|integer|min:0','is_active'=>'nullable|boolean']);return DB::transaction(function()use($r,$d,$occasion){$occasion->fill(['slug'=>$occasion->slug?:Str::slug($d['name_en']?:$d['name_ar']).'-'.Str::lower(Str::random(5)),'sort_order'=>$d['sort_order'],'is_active'=>$r->boolean('is_active')])->save();foreach(['ar','en']as$l)if($l==='ar'||filled($d['name_'.$l]??null))$occasion->translations()->updateOrCreate(['locale'=>$l],['name'=>$d['name_'.$l],'description'=>$d['description_'.$l]??null]);return $occasion;});}
}
