<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Address extends Model
{
    protected $fillable = ['label', 'recipient_name', 'phone', 'city', 'district', 'street', 'building', 'details', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function formatted(): string
    {
        return collect([$this->city, $this->district, $this->street, $this->building, $this->details])->filter()->join('، ');
    }
}
