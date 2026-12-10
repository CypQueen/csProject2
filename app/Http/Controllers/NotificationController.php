<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index()
    {
        return view('notifications.index', ['notifications' => auth()->user()->notifications()->paginate(20)]);
    }

    public function read(Request $r, string $notification)
    {
        $n = $r->user()->notifications()->findOrFail($notification);
        $n->markAsRead();

        return redirect($n->data['url'] ?? route('notifications.index'));
    }

    public function readAll(Request $r)
    {
        $r->user()->unreadNotifications->markAsRead();

        return back();
    }
}
