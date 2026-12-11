<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        return ['data' => [
            'unread' => $request->user()->unreadNotifications()->count(),
            'items' => $request->user()->notifications()->limit(20)->get()->map(fn ($n) => ['id' => $n->id, 'created_at' => $n->created_at, 'read' => $n->read_at !== null, ...$n->data]),
        ]];
    }

    public function read(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }
}
