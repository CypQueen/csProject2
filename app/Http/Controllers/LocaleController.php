<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class LocaleController extends Controller
{
    public function __invoke(Request $r, string $locale)
    {
        abort_unless(in_array($locale, ['ar', 'en'], true), 404);
        $r->session()->put('locale', $locale);
        if ($r->user()) {
            $r->user()->update(['locale' => $locale]);
        }

return back();
    }
}
