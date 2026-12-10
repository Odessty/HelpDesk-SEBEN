<?php

declare(strict_types=1);

require_once __DIR__ . '/Response.php';

final class AuthMiddleware
{
    /**
     * Verifica la autenticacion mediante sesion PHP o token Bearer.
     *
     * La implementacion completa corresponde a feat/auth-seguridad.
     *
     * @return array<string, mixed>
     */
    public static function requireAuth(): array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $user = $_SESSION['user'] ?? null;

        if (!is_array($user)) {
            Response::error('Autenticacion requerida.', 401);
        }

        return $user;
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