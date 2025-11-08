<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Tymon\JWTAuth\Facades\JWTAuth;

class InternalController extends Controller
{
    public function validate(Request $request)
    {
        $token = filter_var($request->input('token'), FILTER_SANITIZE_STRING);

        if (!$token) {
            return response()->json(['message' => 'Token is required'], 400);
        }

        try {
            $user = JWTAuth::setToken($token)->authenticate();
            return response()->json(['user' => $user]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Invalid token'], 401);
        }
    }
}
