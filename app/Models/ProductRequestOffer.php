<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductRequestOffer extends Model
{
    protected $fillable = ['product_request_id','seller_id','order_id','price','preparation_days','expected_completion_date','message','status','accepted_at'];
    protected function casts(): array { return ['price'=>'decimal:2','expected_completion_date'=>'date','accepted_at'=>'datetime']; }
    public function request() { return $this->belongsTo(CustomProductRequest::class, 'product_request_id'); }
    public function seller() { return $this->belongsTo(User::class, 'seller_id'); }
    public function order() { return $this->belongsTo(Order::class); }
}
