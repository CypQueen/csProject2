<?php
namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;
class ReportFilterRequest extends FormRequest
{
    public function authorize(): bool{return in_array($this->user()?->role->value,['seller','admin'],true);}
    public function rules():array{return ['period'=>'nullable|in:today,week,month,year,custom','from'=>'nullable|date','to'=>'nullable|date|after_or_equal:from','status'=>'nullable|in:new,processing,delivered,cancelled,pending,accepted,rejected','seller_id'=>'nullable|integer|exists:users,id','customer_id'=>'nullable|integer|exists:users,id','category_id'=>'nullable|integer|exists:categories,id','product_id'=>'nullable|integer|exists:products,id','occasion_id'=>'nullable|integer|exists:occasions,id','fulfillment_type'=>'nullable|in:ready_stock,made_to_order,preorder','city'=>'nullable|string|max:100','region'=>'nullable|string|max:100','q'=>'nullable|string|max:100'];}
}
