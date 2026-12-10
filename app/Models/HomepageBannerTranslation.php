<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomepageBannerTranslation extends Model
{
    protected $fillable = ['locale', 'title', 'subtitle'];

    public function homepageBanner()
    {
        return $this->belongsTo(HomepageBanner::class);
    }
}
