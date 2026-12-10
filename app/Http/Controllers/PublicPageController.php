<?php

namespace App\Http\Controllers;

class PublicPageController extends Controller
{
    private const PAGES = ['about', 'how-it-works', 'contact', 'faq', 'how-to-order', 'track-order', 'cancellation', 'terms', 'privacy'];

    public function show(string $page)
    {
        abort_unless(in_array($page, self::PAGES, true), 404);

        return view('pages.show', ['page' => $page, 'content' => __('site.pages.'.$page)]);
    }
}
