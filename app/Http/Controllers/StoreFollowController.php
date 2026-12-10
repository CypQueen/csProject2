<?php
namespace App\Http\Controllers;
use App\Models\SellerProfile;
use Illuminate\Http\Request;
class StoreFollowController extends Controller
{
    public function index(Request $request) { return view('customer.followed-stores',['stores'=>$request->user()->followedStores()->with('translations')->withCount('followers')->paginate(12)]); }
    public function toggle(Request $request,SellerProfile $store)
    {
        $result=$request->user()->followedStores()->toggle($store->id);
        return back()->with('success',empty($result['attached'])?__('advanced.store_unfollowed'):__('advanced.store_followed'));
    }
}
