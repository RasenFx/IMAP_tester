<?php
/**
 * Cliente IMAP mínimo por socket (sin extensión imap de PHP).
 * Habla el protocolo IMAP directamente sobre TLS usando openssl.
 *
 * Devuelve un array con el resultado de intentar autenticar.
 */

declare(strict_types=1);

function imap_quote(string $s): string
{
    // Cadena entre comillas según RFC 3501: se escapan \ y "
    return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $s) . '"';
}

/**
 * Envía un comando con su tag y lee hasta la respuesta tagged (OK/NO/BAD).
 */
function imap_command($fp, string $tag, string $command, int $timeout): array
{
    fwrite($fp, "$tag $command\r\n");

    $response = '';
    $start = time();
    while (!feof($fp)) {
        $line = fgets($fp, 8192);
        if ($line === false) {
            break;
        }
        $response .= $line;

        if (preg_match('/^' . preg_quote($tag, '/') . ' (OK|NO|BAD)/i', $line, $m)) {
            return ['status' => strtoupper($m[1]), 'response' => $response];
        }
        if ((time() - $start) > $timeout) {
            break;
        }
    }

    return ['status' => null, 'response' => $response];
}

/**
 * @return array{ok:bool, error?:string, message?:string, mailbox?:array, elapsedMs:int}
 */
function imap_test_credentials(
    string $host,
    int $port,
    bool $secure,
    string $user,
    string $password,
    bool $ignoreCert = false,
    int $timeout = 12
): array {
    $start = microtime(true);
    $elapsed = static fn(): int => (int) round((microtime(true) - $start) * 1000);

    $transport = $secure ? "ssl://{$host}:{$port}" : "tcp://{$host}:{$port}";

    $context = stream_context_create([
        'ssl' => [
            'verify_peer'       => !$ignoreCert,
            'verify_peer_name'  => !$ignoreCert,
            'allow_self_signed' => $ignoreCert,
            'SNI_enabled'       => true,
            'peer_name'         => $host,
        ],
    ]);

    $errno = 0;
    $errstr = '';
    $fp = @stream_socket_client(
        $transport,
        $errno,
        $errstr,
        $timeout,
        STREAM_CLIENT_CONNECT,
        $context
    );

    if ($fp === false) {
        return [
            'ok'        => false,
            'error'     => describe_connect_error($errstr, $errno),
            'raw'       => trim($errstr) !== '' ? $errstr : "errno $errno",
            'elapsedMs' => $elapsed(),
        ];
    }

    stream_set_timeout($fp, $timeout);

    // Saludo del servidor.
    $greeting = fgets($fp, 8192);
    if ($greeting === false || stripos($greeting, '* OK') === false) {
        // Algunos servidores envían * PREAUTH (ya autenticado) — eso también vale.
        if ($greeting === false || stripos($greeting, '* PREAUTH') === false) {
            fclose($fp);
            return [
                'ok'        => false,
                'error'     => 'El servidor no respondió con un saludo IMAP válido (¿es un servidor IMAP / puerto correcto?).',
                'raw'       => trim((string) $greeting),
                'elapsedMs' => $elapsed(),
            ];
        }
    }

    // LOGIN
    $login = imap_command(
        $fp,
        'a1',
        'LOGIN ' . imap_quote($user) . ' ' . imap_quote($password),
        $timeout
    );

    if ($login['status'] !== 'OK') {
        fwrite($fp, "a9 LOGOUT\r\n");
        fclose($fp);
        return [
            'ok'        => false,
            'error'     => 'Autenticación fallida: usuario o contraseña incorrectos.',
            'raw'       => trim($login['response']),
            'elapsedMs' => $elapsed(),
        ];
    }

    // Autenticación correcta: pedimos información de INBOX (best-effort).
    // Usamos un timeout corto: si STATUS se demora, no retrasamos el "OK".
    $mailbox = null;
    $status = imap_command($fp, 'a2', 'STATUS INBOX (MESSAGES UNSEEN)', min(4, $timeout));
    if ($status['status'] === 'OK'
        && preg_match('/MESSAGES\s+(\d+)/i', $status['response'], $mm)) {
        $mailbox = ['exists' => (int) $mm[1], 'unseen' => null];
        if (preg_match('/UNSEEN\s+(\d+)/i', $status['response'], $um)) {
            $mailbox['unseen'] = (int) $um[1];
        }
    }

    fwrite($fp, "a9 LOGOUT\r\n");
    fclose($fp);

    return [
        'ok'        => true,
        'message'   => 'Conexión y autenticación correctas.',
        'host'      => $host,
        'port'      => $port,
        'secure'    => $secure,
        'mailbox'   => $mailbox,
        'elapsedMs' => $elapsed(),
    ];
}

function describe_connect_error(string $errstr, int $errno): string
{
    $s = strtolower($errstr);

    if (str_contains($s, 'getaddress') || str_contains($s, 'no such host') || str_contains($s, 'name or service')) {
        return 'No se encontró el host: revisa el nombre del servidor.';
    }
    if (str_contains($s, 'refused')) {
        return 'Conexión rechazada: revisa el puerto o si el servidor está activo.';
    }
    if (str_contains($s, 'certificate') || str_contains($s, 'ssl') || str_contains($s, 'tls')) {
        return 'Error de TLS/certificado: prueba marcando «ignorar errores de certificado» o revisa el puerto.';
    }
    if ($errstr === ''
        || str_contains($s, 'timed out')
        || str_contains($s, 'timeout')
        || str_contains($s, 'did not properly respond')
        || str_contains($s, 'failed to respond')) {
        return 'Tiempo de espera agotado: el servidor no respondió (host/puerto/firewall).';
    }
    return 'No se pudo conectar: ' . ($errstr !== '' ? $errstr : "error $errno");
}
