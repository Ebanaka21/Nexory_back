<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use Illuminate\Http\Request;

class ChannelController extends Controller
{
    public function index($serverId)
    {
        return Channel::where('server_id', $serverId)->get();
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'server_id' => 'required|exists:servers,id',
            'name' => 'required|string|max:255',
            'type' => 'required|in:text,voice',
        ]);

        $channel = Channel::create($data);
        return response()->json($channel, 201);
    }
}
