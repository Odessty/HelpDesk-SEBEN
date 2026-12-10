<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/utils/Response.php';
require_once dirname(__DIR__, 2) . '/utils/AuthMiddleware.php';
require_once dirname(__DIR__) . '/config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error('Metodo no permitido.', 405);
}

$rawBody = file_get_contents('php://input');
$input = is_string($rawBody) ? json_decode($rawBody, true) : null;

if (!is_array($input)) {
    Response::error('Cuerpo JSON invalido.', 400);
}

$email = isset($input['email']) && is_string($input['email']) ? strtolower(trim($input['email'])) : '';
$password = isset($input['password']) && is_string($input['password']) ? $input['password'] : '';

$errors = [];
if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    $errors['email'] = 'Debe ingresar un correo electronico valido.';
}
if ($password === '') {
    $errors['password'] = 'La contrasena es requerida.';
}

if ($errors !== []) {
    Response::error('Datos de acceso invalidos.', 400, $errors);
}

try {
    $collection = Database::getInstance()->getCollection('usuarios');
    $user = $collection->findOne(['email' => $email]);
} catch (Throwable) {
    Response::error('Error al conectar con la base de datos.', 500);
}

if ($user === null) {
    Response::error('Credenciales invalidas.', 401);
}

$isActive = (bool) ($user['activo'] ?? false);
$passwordHash = (string) ($user['password_hash'] ?? '');

if (!$isActive || $passwordHash === '' || !password_verify($password, $passwordHash)) {
    Response::error('Credenciales invalidas.', 401);
}

AuthMiddleware::startSession();
session_regenerate_id(true);

$sessionUser = [
    'id' => (string) $user['_id'],
    'nombre' => (string) ($user['nombre'] ?? ''),
    'email' => (string) ($user['email'] ?? ''),
    'rol' => (string) ($user['rol'] ?? 'usuario_final'),
];

$_SESSION['user'] = $sessionUser;
$token = AuthMiddleware::createToken($sessionUser);

Response::success([
    'user' => $sessionUser,
    'token' => $token,
], 'Inicio de sesion exitoso.', 200);
