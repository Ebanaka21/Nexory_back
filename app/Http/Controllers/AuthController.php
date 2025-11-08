<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Tymon\JWTAuth\Facades\JWTAuth;
use Tymon\JWTAuth\Exceptions\TokenExpiredException;
use Tymon\JWTAuth\Exceptions\TokenInvalidException;
use Tymon\JWTAuth\Exceptions\JWTException;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Cache;

class AuthController extends Controller
{
    protected function rateLimit(Request $request, string $keyPrefix = 'auth')
{
    $key = $keyPrefix . '_' . $request->ip();

    $attempts = (int) env('RATE_LIMIT_ATTEMPTS', 5);
    $decay = (int) env('RATE_LIMIT_DECAY', 60);

    if (RateLimiter::tooManyAttempts($key, $attempts)) {
        Log::warning('Rate limit exceeded for IP: ' . $request->ip());
        return response()->json(['message' => 'Слишком много попыток'], 429);
    }

    RateLimiter::hit($key, $decay);
}

    public function register(Request $request)
    {
        try {
            $this->rateLimit($request, 'register');

            Log::debug('Register attempt: ' . json_encode($request->all()));

            $data = $request->validate([
                'username' => 'required|string|min:3|max:50|unique:users,username|regex:/^[a-zA-Z0-9_]+$/',
                'email' => 'required|email|max:255|unique:users,email',
                'password' => 'required|string|min:8|max:255',
            ]);

            $name = $data['username'] ?? filter_var(strtok($data['email'], '@'), FILTER_SANITIZE_STRING);

            $user = User::create([
                'name' => $name,
                'username' => $data['username'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
            ]);

            Log::debug('User created: ID ' . $user->id);

            $tokens = $this->generateTokens($user);

            return response()->json([
                'user' => $user,
                'token' => $tokens['token'],
                'refresh_token' => $tokens['refresh_token'],
                'expires_in' => (int) env('JWT_TTL', 3600),
            ], 201);
        } catch (ValidationException $e) {
            Log::error('Validation error on register: ' . $e->getMessage());
            return response()->json(['message' => 'Ошибка регистрации', 'errors' => $e->errors()], 422);
        } catch (\Exception $e) {
            Log::error('Exception on register: ' . $e->getMessage());
            return response()->json(['message' => 'Ошибка регистрации', 'error' => $e->getMessage()], 500);
        }
    }

    public function login(Request $request)
{
    try {
        $this->rateLimit($request, 'login');

        Log::debug('Login attempt: ' . json_encode($request->all()));

        $data = $request->validate([
            'email' => 'required|email|max:255',
            'password' => 'required|string|min:8|max:255',
        ]);

        $user = User::where('email', filter_var($data['email'], FILTER_SANITIZE_EMAIL))->first();

        if (!$user || !Hash::check(filter_var($data['password'], FILTER_SANITIZE_STRING), $user->password)) {
            Log::warning('Invalid credentials for email: ' . $data['email']);
            return response()->json(['message' => 'Неверный Email или Пароль'], 401);
        }

        // Генерация токена (JWT)
        $tokens = $this->generateTokens($user);

        // TTL на 7 дней (в минутах)
        $ttlMinutes = 60 * 24 * 7;

        // Создаем cookie с токеном
        $cookie = cookie(
            'token',               // имя cookie
            $tokens['token'],      // значение токена
            $ttlMinutes,           // время жизни в минутах
            '/',                   // path
            null,                  // domain
            false,                 // secure
            true                   // HttpOnly
        );

        return response()->json([
            'user' => $user,
            'token' => $tokens['token'],
            'refresh_token' => $tokens['refresh_token'],
            'expires_in' => $ttlMinutes * 60, // в секундах
        ], 200)->cookie($cookie);

    } catch (ValidationException $e) {
        Log::error('Validation error on login: ' . $e->getMessage());
        return response()->json([
            'message' => 'Неверные данные запроса',
            'errors' => $e->errors()
        ], 422);
    } catch (JWTException $e) {
        Log::error('JWT error on login: ' . $e->getMessage());
        return response()->json(['message' => 'Не удалось создать токен'], 500);
    } catch (\Exception $e) {
        Log::error('Exception on login: ' . $e->getMessage());
        return response()->json([
            'message' => 'Ошибка входа',
            'error' => $e->getMessage()
        ], 500);
    }
}


    public function me()
    {
        try {
            $user = JWTAuth::parseToken()->authenticate();
            return response()->json($user, 200);
        } catch (TokenExpiredException $e) {
            return response()->json(['message' => 'Токен устарел'], 401);
        } catch (TokenInvalidException $e) {
            return response()->json(['message' => 'Токен некорректен'], 401);
        } catch (JWTException $e) {
            return response()->json(['message' => 'Токен отсутствует или не может быть разобран'], 401);
        } catch (\Exception $e) {
            Log::error('Exception on me: ' . $e->getMessage());
            return response()->json(['message' => 'Ошибка', 'error' => $e->getMessage()], 500);
        }
    }

    public function logout()
    {
        try {
            JWTAuth::parseToken()->invalidate();
            return response()->json(['message' => 'Успешный выход'], 200);
        } catch (TokenExpiredException $e) {
            return response()->json(['message' => 'Токен уже истёк, выход выполнен'], 200);
        } catch (\Exception $e) {
            Log::error('Exception on logout: ' . $e->getMessage());
            return response()->json(['message' => 'Ошибка выхода', 'error' => $e->getMessage()], 500);
        }
    }

    public function refresh(Request $request)
    {
        try {
            $refreshToken = $request->bearerToken();
            $payload = JWTAuth::setToken($refreshToken)->getPayload();

            if ($payload->get('type') !== 'refresh') {
                return response()->json(['message' => 'Неверный refresh токен'], 401);
            }

            $user = User::find($payload->get('sub'));
            if (!$user) {
                return response()->json(['message' => 'Пользователь не найден'], 404);
            }

            $tokens = $this->generateTokens($user);

            return response()->json([
                'token' => $tokens['token'],
                'refresh_token' => $tokens['refresh_token'],
                'expires_in' => (int) env('JWT_TTL', 3600),
            ], 200);
        } catch (\Exception $e) {
            Log::error('Exception on refresh: ' . $e->getMessage());
            return response()->json(['message' => 'Ошибка refresh', 'error' => $e->getMessage()], 500);
        }
    }

    public function internalValidate(Request $request)
    {
        $token = filter_var($request->header('X-Client-Token'), FILTER_SANITIZE_STRING);

        if (!$token) {
            return response()->json(['message' => 'Токен отсутствует'], 400);
        }

        $cacheKey = 'internal_jwt_' . hash('sha256', $token);

        $result = Cache::remember($cacheKey, 300, function () use ($token) {
            try {
                $user = JWTAuth::setToken($token)->authenticate();
                $payload = JWTAuth::getPayload();

                return [
                    'valid' => true,
                    'user_id' => $user->id,
                    'username' => $user->username,
                    'email' => $user->email,
                    'exp' => $payload->get('exp'),
                ];
            } catch (TokenExpiredException $e) {
                return ['valid' => false, 'message' => 'Токен устарел'];
            } catch (TokenInvalidException $e) {
                return ['valid' => false, 'message' => 'Токен некорректен'];
            } catch (\Exception $e) {
                Log::error('Exception on internalValidate: ' . $e->getMessage());
                return ['valid' => false, 'message' => 'Ошибка валидации'];
            }
        });

        return response()->json($result);
    }

    protected function generateTokens(User $user)
    {
        $accessToken = JWTAuth::fromUser($user);

        $refreshToken = JWTAuth::claims([
            'sub' => $user->id,
            'type' => 'refresh',
            'exp' => now()->addSeconds((int) env('JWT_REFRESH_TTL', 604800))->timestamp,
        ])->fromUser($user);

        return [
            'token' => $accessToken,
            'refresh_token' => $refreshToken,
        ];
    }
}
