<?php
declare(strict_types=1);

/**
 * Cliente IMAP mínimo sobre sockets (no requiere la extensión php-imap,
 * que ya no viene incluida desde PHP 8.4).
 */
class SpImap
{
    /** @var resource|null */
    private $sock;
    private $tag = 0;

    public function connect(string $host, int $port, string $secure): void
    {
        $ctx = stream_context_create(['ssl' => ['SNI_enabled' => true, 'peer_name' => $host]]);
        $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $this->sock = @stream_socket_client($remote, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx);
        if (!$this->sock) {
            throw new RuntimeException("No se pudo conectar al IMAP $host:$port ($errstr)");
        }
        stream_set_timeout($this->sock, 60);
        $greet = fgets($this->sock);
        if ($greet === false || stripos($greet, '* OK') !== 0) {
            throw new RuntimeException('Respuesta inesperada del servidor IMAP: ' . trim((string)$greet));
        }
        if ($secure === 'tls') {
            $this->command('STARTTLS');
            if (!stream_socket_enable_crypto($this->sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('No se pudo iniciar TLS con el servidor IMAP.');
            }
        }
    }

    public function login(string $user, string $pass): void
    {
        $this->command('LOGIN ' . self::quote($user) . ' ' . self::quote($pass), 'LOGIN');
    }

    /** @return int cantidad de mensajes en la carpeta */
    public function select(string $folder): int
    {
        $r = $this->command('SELECT ' . self::quote($folder));
        foreach ($r['lines'] as $l) {
            if (preg_match('/^\* (\d+) EXISTS/i', $l, $m)) {
                return (int)$m[1];
            }
        }
        return 0;
    }

    /** @return int[] UIDs */
    public function searchUnseen(): array
    {
        $r = $this->command('UID SEARCH UNSEEN');
        foreach ($r['lines'] as $l) {
            if (preg_match('/^\* SEARCH\s*(.*)$/i', $l, $m)) {
                return array_values(array_filter(array_map('intval', preg_split('/\s+/', trim($m[1])))));
            }
        }
        return [];
    }

    public function fetchRaw(int $uid): string
    {
        $r = $this->command("UID FETCH $uid BODY.PEEK[]");
        return $r['literals'][0] ?? '';
    }

    public function markSeen(int $uid): void
    {
        $this->command("UID STORE $uid +FLAGS.SILENT (\\Seen)");
    }

    public function logout(): void
    {
        if ($this->sock) {
            try {
                $this->command('LOGOUT');
            } catch (Throwable $e) {
                // ignorar
            }
            fclose($this->sock);
            $this->sock = null;
        }
    }

    /* ---------------------------------------------------------------- */

    private function command(string $cmd, string $logAs = ''): array
    {
        $tag = 'A' . (++$this->tag);
        fwrite($this->sock, "$tag $cmd\r\n");
        $lines = [];
        $literals = [];
        while (true) {
            $line = fgets($this->sock);
            if ($line === false) {
                throw new RuntimeException('Conexión IMAP cerrada durante: ' . ($logAs ?: $cmd));
            }
            // Literal {n}: leer exactamente n bytes
            if (preg_match('/\{(\d+)\}\r\n$/', $line, $m)) {
                $len = (int)$m[1];
                $data = '';
                while (strlen($data) < $len) {
                    $chunk = fread($this->sock, min(8192, $len - strlen($data)));
                    if ($chunk === false || $chunk === '') {
                        throw new RuntimeException('Lectura IMAP incompleta.');
                    }
                    $data .= $chunk;
                }
                $literals[] = $data;
                $lines[] = rtrim($line);
                continue;
            }
            if (strpos($line, $tag . ' ') === 0) {
                if (!preg_match('/^' . $tag . ' OK/i', $line)) {
                    throw new RuntimeException('IMAP ' . ($logAs ?: strtok($cmd, ' ')) . ': ' . trim(substr($line, strlen($tag) + 1)));
                }
                break;
            }
            $lines[] = rtrim($line);
        }
        return ['lines' => $lines, 'literals' => $literals];
    }

    private static function quote(string $s): string
    {
        return '"' . addcslashes($s, "\"\\") . '"';
    }
}
