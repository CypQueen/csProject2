<?php
namespace App\Http\Controllers;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Http\Request;
class StoreQrController extends Controller
{
    public function __invoke(Request $request)
    {
        $store=$request->user()->sellerProfile; abort_unless($store,404);
        $result=(new SvgWriter)->write(new QrCode(route('stores.show',$store),size:320,margin:18));
        $headers=['Content-Type'=>'image/svg+xml'];if($request->boolean('download'))$headers['Content-Disposition']='attachment; filename="homemade-'.$store->slug.'-qr.svg"';
        return response($result->getString(),200,$headers);
    }
}
