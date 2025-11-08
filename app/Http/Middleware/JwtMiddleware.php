<?php

namespace App\Http\Middleware;

use Closure;
use Exception;
use Illuminate\Http\Request;
use Tymon\JWTAuth\Facades\JWTAuth;
use Tymon\JWTAuth\Exceptions\TokenInvalidException;
use Tymon\JWTAuth\Exceptions\TokenExpiredException;
use Illuminate\Support\Facades\Cache;

class JwtMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken();

        if (!$token) {
            return response()->json(['message' => 'Токен отсутствует'], 401);
        }

        $cacheKey = 'jwt_' . hash('sha256', $token);

        $user = Cache::remember($cacheKey, 300, function () use ($token) {
            try {
                return JWTAuth::setToken($token)->authenticate();
            } catch (TokenInvalidException $e) {
                return response()->json(['message' => 'Токен некорректен'], 401);
            } catch (TokenExpiredException $e) {
                return response()->json(['message' => 'Токен устарел'], 401);
            } catch (Exception $e) {
                return response()->json(['message' => 'Ошибка токена'], 401);
            }
        });

        // Если пользователь не найден (возвращен response), возвращаем его
        if ($user instanceof \Illuminate\Http\JsonResponse) {
            return $user;
        }

        $request->merge(['user' => $user]);

        return $next($request);
    }
}
