<?php
// Loopback-only mail sink. Ports 25 and 2525 deliberately refuse STARTTLS.
if (PHP_SAPI !== 'cli' || !is_dir('/tmp/inbox')) exit(1);
$port = (int) $argv[1];
$context = stream_context_create(['ssl' => [
    'local_cert' => '/tmp/test.crt', 'local_pk' => '/tmp/test.key', 'verify_peer' => false,
]]);
$server = stream_socket_server("tcp://127.0.0.1:$port", $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
if (!$server) throw new RuntimeException($error);

function encryptSocket($client): bool
{
    return @stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER) === true;
}

while (true) {
    $client = stream_socket_accept($server, -1);
    if (!$client) continue;
    stream_set_timeout($client, 10);
    $secure = in_array($port, [465, 2465]);
    if ($secure && !encryptSocket($client)) {
        fclose($client);
        continue;
    }
    fwrite($client, "220 localhost test server\r\n");
    $auth = false;
    while ($line = fgets($client)) {
        if (!$secure && $line[0] === "\x16") break; // Implicit TLS probe on a STARTTLS port.
        $command = strtoupper(explode(' ', trim($line))[0]);
        $reply = '250 OK';
        if ($command === 'EHLO') {
            $reply = "250-localhost\r\n250-AUTH LOGIN\r\n250 " . (in_array($port, [587, 2587]) && !$secure ? 'STARTTLS' : 'HELP');
        } elseif ($command === 'STARTTLS') {
            if (in_array($port, [587, 2587])) {
                fwrite($client, "220 Go ahead\r\n");
                if (!encryptSocket($client)) break;
                $secure = true;
                continue;
            }
            $reply = '454 TLS unavailable';
        } elseif ($command === 'AUTH') {
            if (!$secure) {
                touch('/tmp/inbox/unsafe');
                break;
            }
            fwrite($client, "334 VXNlcm5hbWU6\r\n");
            $login = base64_decode(trim(fgets($client)));
            fwrite($client, "334 UGFzc3dvcmQ6\r\n");
            $auth = $login === 'test@example.org' && base64_decode(trim(fgets($client))) === 'smtp-test-password';
            $reply = $auth ? '235 Welcome' : '535 Invalid login';
        } elseif ($command === 'DATA') {
            if (!$auth) break;
            fwrite($client, "354 Send message\r\n");
            $body = '';
            while (($part = fgets($client)) !== false && $part !== ".\r\n") {
                $body .= preg_replace('/^\.\./', '.', $part);
            }
            if ($part === false) {
                error_log('Incomplete local SMTP DATA on port ' . $port . ' after ' . strlen($body) . ' bytes');
                break;
            }
            file_put_contents('/tmp/inbox/' . hrtime(true) . '.eml', $body);
        } elseif ($command === 'QUIT') {
            fwrite($client, "221 Bye\r\n");
            break;
        }
        fwrite($client, "$reply\r\n");
    }
    fclose($client);
}
