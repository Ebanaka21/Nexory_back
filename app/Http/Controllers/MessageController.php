<?php

namespace App\Http\Controllers;

use App\Models\Message;
use Illuminate\Http\Request;
use GuzzleHttp\Client; // для отправки на внешний Socket.IO сервер

class MessageController extends Controller
{
    public function store(Request $request)
    {
        // Валидация входящих данных
        $data = $request->validate([
            'channel_id' => 'required|exists:channels,id',
            'user_id'    => 'required|exists:users,id',
            'message'    => 'required|string',
            'attachment' => 'nullable|string',
            'geo'        => 'nullable|json',
        ]);

        // Создание сообщения в базе
        $msg = Message::create($data);

        // Отправка на внешний Socket.IO сервер
        try {
            $client = new Client();
            $client->post('http://localhost:3000/message', [
                'json' => $msg->toArray()
            ]);
        } catch (\Exception $e) {
            // Логируем ошибку, но не ломаем API
            \Log::error('Socket.IO send failed: '.$e->getMessage());
        }

        return response()->json($msg, 201);
    }
}
