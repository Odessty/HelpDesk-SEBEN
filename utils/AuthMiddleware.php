<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/Response.php';

use Dotenv\Dotenv;

final class AuthMiddleware
{
    private static bool $envLoaded = false;

    private static function loadEnv(): void
    {
        if (self::$envLoaded) {
            return;
        }

        $rootPath = dirname(__DIR__);
        if (is_file($rootPath . '/.env')) {
            Dotenv::createImmutable($rootPath)->safeLoad();
        }

        self::$envLoaded = true;
    }

    private static function getJwtSecret(): string
    {
        self::loadEnv();
        $secret = $_ENV['JWT_SECRET'] ?? getenv('JWT_SECRET') ?: 'cambiar_esta_clave_secreta_en_produccion';

        return is_string($secret) && $secret !== '' ? $secret : 'cambiar_esta_clave_secreta_en_produccion';
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $data): string|false
    {
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode(strtr($data, '-_', '+/'), true);
    }

    public static function startSession(): void
    {
        self::loadEnv();

        if (session_status() === PHP_SESSION_NONE) {
            $sessionName = $_ENV['SESSION_NAME'] ?? getenv('SESSION_NAME') ?: 'HELPDESK_SID';
            if (is_string($sessionName) && $sessionName !== '') {
                session_name($sessionName);
            }

            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }

    /**
     * @param array<string, mixed> $user
     */
    public static function createToken(array $user, int $ttlSeconds = 28800): string
    {
        $now = time();
        $header = self::base64UrlEncode((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = self::base64UrlEncode((string) json_encode([
            'sub' => (string) ($user['id'] ?? $user['_id'] ?? ''),
            'nombre' => (string) ($user['nombre'] ?? ''),
            'email' => (string) ($user['email'] ?? ''),
            'rol' => (string) ($user['rol'] ?? ''),
            'iat' => $now,
            'exp' => $now + $ttlSeconds,
        ]));

        $signature = self::base64UrlEncode(
            hash_hmac('sha256', $header . '.' . $payload, self::getJwtSecret(), true)
        );

        return $header . '.' . $payload . '.' . $signature;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function verifyToken(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$header, $payload, $signature] = $parts;
        $expectedSignature = self::base64UrlEncode(
            hash_hmac('sha256', $header . '.' . $payload, self::getJwtSecret(), true)
        );

        if (!hash_equals($expectedSignature, $signature)) {
            return null;
        }

        $decodedPayload = self::base64UrlDecode($payload);
        if ($decodedPayload === false) {
            return null;
        }

        $data = json_decode($decodedPayload, true);
        if (!is_array($data) || !isset($data['exp']) || !is_numeric($data['exp']) || time() > (int) $data['exp']) {
            return null;
        }

        if (!isset($data['sub'], $data['rol'])) {
            return null;
        }

        return [
            'id' => (string) $data['sub'],
            'nombre' => (string) ($data['nombre'] ?? ''),
            'email' => (string) ($data['email'] ?? ''),
            'rol' => (string) $data['rol'],
        ];
    }

    /**
     * Verifica la autenticacion mediante sesion PHP o token Bearer.
     *
     * @return array<string, mixed>
     */
    public static function requireAuth(): array
    {
        self::startSession();

        $user = $_SESSION['user'] ?? null;
        if (is_array($user) && isset($user['id'], $user['rol'])) {
            return $user;
        }

        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if ($authHeader === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $key => $value) {
                if (strcasecmp((string) $key, 'Authorization') === 0) {
                    $authHeader = (string) $value;
                    break;
                }
            }
        }

        if (is_string($authHeader) && preg_match('/^Bearer\s+(.+)$/i', trim($authHeader), $matches) === 1) {
            $tokenUser = self::verifyToken(trim($matches[1]));
            if ($tokenUser !== null) {
                $_SESSION['user'] = $tokenUser;
                return $tokenUser;
            }
        }

        Response::error('Autenticacion requerida.', 401);
    }

    /**
     * Valida que el usuario autenticado tenga uno de los roles permitidos.
     *
     * @param array<int, string> $allowedRoles
     * @param array<string, mixed>|null $user
     */
    public static function requireRole(array $allowedRoles, ?array $user = null): void
    {
        $currentUser = $user ?? self::requireAuth();
        $role = $currentUser['rol'] ?? null;

        if (!is_string($role) || !in_array($role, $allowedRoles, true)) {
            Response::error('No tienes permisos para realizar esta accion.', 403);
        }
    }
}
