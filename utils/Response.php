<?php

declare(strict_types=1);

final class Response
{
    /**
     * @param mixed $data
     */
    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');

        $json = json_encode($data, JSON_UNESCAPED_UNICODE);

        if ($json === false) {
            http_response_code(500);
            echo '{"success":false,"message":"No se pudo serializar la respuesta."}';
            exit;
        }

        echo $json;
        exit;
    }

    public static function success(mixed $data = null, string $message = 'OK', int $status = 200): never
    {
        self::json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    /**
     * @param array<string, mixed> $errors
     */
    public static function error(string $message, int $status = 400, array $errors = []): never
    {
        $payload = [
            'success' => false,
            'message' => $message,
        ];

        if ($errors !== []) {
            $payload['errors'] = $errors;
        }

        self::json($payload, $status);
    }
}