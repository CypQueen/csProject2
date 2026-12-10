<?php

namespace App\Services;

use Illuminate\Support\Str;

class OrderNumberGenerator
{
    public function next(): string
    {
        return 'HM-'.now()->format('Y').'-'.Str::ulid();
    }
}
