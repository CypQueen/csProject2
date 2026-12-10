<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OccasionTranslation extends Model
{
    protected $fillable = ['locale', 'name', 'description'];
    public function occasion() { return $this->belongsTo(Occasion::class); }
}
