<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomProductRequest extends Model
{
    protected $table = 'product_requests';
    protected $fillable = ['customer_id','category_id','title','description','quantity','budget_min','budget_max','city','region','requested_date','reference_image_path','status'];
    protected function casts(): array { return ['budget_min'=>'decimal:2','budget_max'=>'decimal:2','requested_date'=>'date']; }
    public function customer() { return $this->belongsTo(User::class, 'customer_id'); }
    public function category() { return $this->belongsTo(Category::class); }
    public function offers() { return $this->hasMany(ProductRequestOffer::class, 'product_request_id'); }
    public function acceptedOffer() { return $this->hasOne(ProductRequestOffer::class, 'product_request_id')->where('status', 'accepted'); }
}
