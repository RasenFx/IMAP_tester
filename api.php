<?php
/**
 * Endpoint JSON: recibe los datos del formulario y prueba la conexión IMAP.
 */

declare(strict_types=1);

// No mostrar errores como HTML: corromperían el JSON. Los capturamos abajo.
ini_set('display_errors', '0');
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');

// Si ocurre un error fatal de PHP, devolvemos JSON válido igualmente
// para que el navegador siempre reciba una respuesta interpretable.
register_shutdown_function(static function (): void {
    $err = error_get_last();
    if ($err !== null && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) {
            http_response_code(500);
        }
        echo json_encode([
            'ok'    => false,
            'error' => 'Error interno del servidor: ' . $err['message'],
        ], JSON_UNESCAPED_UNICODE);
    }
});

require __DIR__ . '/imap_test.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
    exit;
}

// Acepta JSON (fetch) o formulario tradicional.
$input = [];
$raw = file_get_contents('php://input');
if ($raw !== false && trim($raw) !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $input = $decoded;
    }
}
if (empty($input)) {
    $input = $_POST;
}

$host     = trim((string) ($input['host'] ?? ''));
$user     = trim((string) ($input['user'] ?? ''));
$password = (string) ($input['password'] ?? '');
$secure   = filter_var($input['secure'] ?? true, FILTER_VALIDATE_BOOLEAN);
$ignore   = filter_var($input['ignoreCert'] ?? false, FILTER_VALIDATE_BOOLEAN);

$port = (int) ($input['port'] ?? 0);
if ($port <= 0) {
    $port = $secure ? 993 : 143;
}

if ($host === '' || $user === '' || $password === '') {
    http_response_code(400);
    echo json_encode([
        'ok'    => false,
        'error' => 'Faltan datos: host, usuario y contraseña son obligatorios.',
    ]);
    exit;
}

$result = imap_test_credentials($host, $port, $secure, $user, $password, $ignore);

echo json_encode($result, JSON_UNESCAPED_UNICODE);
