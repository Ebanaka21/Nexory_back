<?php

/**
 * Gateway Service для микросервисной архитектуры Discord-like приложения
 *
 * Этот файл отвечает за маршрутизацию запросов между различными сервисами:
 * - Auth Service (текущий): аутентификация и авторизация пользователей
 * - Message Service: обработка сообщений
 * - Channel Service: управление каналами
 * - Server Service: управление серверами
 */

require_once __DIR__ . '/vendor/autoload.php';

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

// Загрузка конфигурации Laravel
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

class Gateway
{
    private array $services = [
        'auth' => 'http://auth-service:8000',
        'message' => 'http://message-service:8001',
        'channel' => 'http://channel-service:8002',
        'server' => 'http://server-service:8003',
    ];

    private array $serviceRoutes = [
        '/api/auth' => 'auth',
        '/api/messages' => 'message',
        '/api/channels' => 'channel',
        '/api/servers' => 'server',
    ];

    public function handle(Request $request): mixed
    {
        $path = $request->getPathInfo();
        $method = $request->getMethod();

        // Определяем целевой сервис
        $targetService = $this->getTargetService($path);

        if (!$targetService) {
            return response()->json(['error' => 'Service not found'], 404);
        }

        // Проверяем аутентификацию для защищенных маршрутов
        if ($this->isProtectedRoute($path)) {
            $authResult = $this->authenticateRequest($request);
            if (!$authResult['valid']) {
                return response()->json(['error' => $authResult['message']], 401);
            }
            // Добавляем информацию о пользователе в заголовки
            $request->headers->set('X-User-ID', $authResult['user_id']);
            $request->headers->set('X-Username', $authResult['username']);
        }

        // Проксируем запрос к целевому сервису
        return $this->proxyRequest($targetService, $request);
    }

    private function getTargetService(string $path): ?string
    {
        foreach ($this->serviceRoutes as $routePrefix => $service) {
            if (str_starts_with($path, $routePrefix)) {
                return $service;
            }
        }
        return null;
    }

    private function isProtectedRoute(string $path): bool
    {
        $protectedPrefixes = [
            '/api/messages',
            '/api/channels',
            '/api/servers',
            '/api/auth/me',
            '/api/auth/logout',
        ];

        foreach ($protectedPrefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }
        return false;
    }

    private function authenticateRequest(Request $request): array
    {
        $token = $request->bearerToken();

        if (!$token) {
            return ['valid' => false, 'message' => 'Token required'];
        }

        // Кеширование проверки токена
        $cacheKey = 'auth_check_' . hash('sha256', $token);
        $cached = Cache::get($cacheKey);

        if ($cached) {
            return $cached;
        }

        try {
            // Запрос к Auth Service для валидации токена
            $response = Http::timeout(5)
                ->withHeaders([
                    'X-Client-Token' => env('GATEWAY_CLIENT_TOKEN'),
                    'Accept' => 'application/json',
                ])
                ->post($this->services['auth'] . '/api/internal/validate', [
                    'token' => $token
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $result = [
                    'valid' => true,
                    'user_id' => $data['user_id'] ?? null,
                    'username' => $data['username'] ?? null,
                    'email' => $data['email'] ?? null,
                ];
                // Кешируем на 5 минут
                Cache::put($cacheKey, $result, 300);
                return $result;
            }
        } catch (\Exception $e) {
            Log::error('Auth service unavailable: ' . $e->getMessage());
        }

        $result = ['valid' => false, 'message' => 'Invalid token'];
        Cache::put($cacheKey, $result, 60); // Кешируем неудачу на 1 минуту
        return $result;
    }

    private function proxyRequest(string $service, Request $request): mixed
    {
        $serviceUrl = $this->services[$service];
        $path = $request->getPathInfo();
        $method = $request->getMethod();

        // Убираем префикс сервиса из пути
        $servicePrefix = array_search($service, $this->serviceRoutes);
        if ($servicePrefix && str_starts_with($path, $servicePrefix)) {
            $path = substr($path, strlen($servicePrefix));
            if (empty($path)) {
                $path = '/';
            }
        }

        $url = rtrim($serviceUrl, '/') . $path;

        try {
            $httpClient = Http::timeout(30)
                ->withHeaders([
                    'X-Forwarded-For' => $request->ip(),
                    'X-Forwarded-Host' => $request->getHost(),
                    'X-Forwarded-Proto' => $request->getScheme(),
                    'X-Real-IP' => $request->ip(),
                    'User-Agent' => $request->userAgent(),
                ]);

            // Копируем заголовки от оригинального запроса (кроме Host)
            foreach ($request->headers->all() as $key => $values) {
                if (strtolower($key) !== 'host') {
                    $httpClient = $httpClient->withHeaders([$key => $values]);
                }
            }

            // Выполняем запрос в зависимости от метода
            $response = match ($method) {
                'GET' => $httpClient->get($url, $request->query()),
                'POST' => $httpClient->post($url, $request->all()),
                'PUT' => $httpClient->put($url, $request->all()),
                'PATCH' => $httpClient->patch($url, $request->all()),
                'DELETE' => $httpClient->delete($url, $request->all()),
                default => throw new \Exception("Unsupported method: $method")
            };

            // Возвращаем ответ с тем же статусом и содержимым
            return response($response->body(), $response->status())
                ->withHeaders($response->headers());

        } catch (\Exception $e) {
            Log::error("Gateway proxy error for service $service: " . $e->getMessage());
            return response()->json([
                'error' => 'Service unavailable',
                'service' => $service
            ], 503);
        }
    }
}

// Инициализация Gateway
$gateway = new Gateway();

// Обработка входящих запросов
try {
    $request = Request::capture();
    $response = $gateway->handle($request);

    // Отправка ответа
    if ($response instanceof \Illuminate\Http\Response) {
        $response->send();
    } else {
        echo $response;
    }
} catch (\Exception $e) {
    Log::error('Gateway error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
}
