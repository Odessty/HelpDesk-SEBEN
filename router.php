<?php

declare(strict_types=1);

$root = __DIR__;
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (!is_string($path)) {
    http_response_code(400);
    exit('Solicitud invalida.');
}

if ($path === '/') {
    header('Location: /index.html');
    exit;
}

if (str_starts_with($path, '/api/')) {
    $apiRoot = realpath($root . '/api');
    $script = realpath($root . $path);
    if ($apiRoot === false || $script === false
        || !str_starts_with($script, $apiRoot . DIRECTORY_SEPARATOR)
        || !str_ends_with($script, '.php')) {
        http_response_code(404);
        exit('Recurso no encontrado.');
    }

    require $script;
    return true;
}

return false;
