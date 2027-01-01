<?php

declare(strict_types=1);

/**
 * Keep-alive server that answers the first request of every connection with the number
 * of requests received so far; any later request on the same connection is read
 * completely and then dropped by closing the connection without an answer.
 *
 * Usage: php dropping-server.php <port>
 */
$arguments = $_SERVER['argv'] ?? [];
$port = is_array($arguments) && is_string($arguments[1] ?? null) ? $arguments[1] : '0';
$server = stream_socket_server("tcp://127.0.0.1:{$port}");

if ($server === false) {
    exit(1);
}

$connections = [];
$buffers = [];
$answered = [];
$received = 0;

while (true) {
    $read = [$server, ...array_values($connections)];
    $write = $except = null;

    if (stream_select($read, $write, $except, null) === false) {
        exit(1);
    }

    foreach ($read as $stream) {
        if ($stream === $server) {
            $connection = stream_socket_accept($server, 0);

            if ($connection !== false) {
                $connections[(int) $connection] = $connection;
                $buffers[(int) $connection] = '';
            }

            continue;
        }

        $id = (int) $stream;
        $chunk = (string) fread($stream, 8192);
        $buffers[$id] .= $chunk;
        $close = $chunk === '';
        $parts = explode("\r\n\r\n", $buffers[$id], 2);

        if (isset($parts[1])) {
            $length = preg_match('/^content-length:\s*(\d+)/mi', $parts[0], $match) === 1 ? (int) $match[1] : 0;

            if (strlen($parts[1]) >= $length) {
                ++$received;
                $buffers[$id] = '';

                if (isset($answered[$id])) {
                    $close = true;
                } else {
                    $answered[$id] = true;
                    $body = (string) $received;
                    fwrite($stream, "HTTP/1.1 200 OK\r\nContent-Length: " . strlen($body) . "\r\n\r\n{$body}");
                }
            }
        }

        if ($close) {
            fclose($stream);
            unset($connections[$id], $buffers[$id], $answered[$id]);
        }
    }
}
