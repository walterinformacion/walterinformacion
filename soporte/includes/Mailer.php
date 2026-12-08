<?php
declare(strict_types=1);

/**
 * Envío de correo por SMTP (SSL 465 / STARTTLS 587 / sin cifrado) sin dependencias.
 * Si no hay servidor SMTP configurado, usa la función mail() de PHP (sendmail de cPanel).
 */
class SpMailer
{
    /** @var resource|null */
    private $sock;
    private $log = [];

    /**
     * @param array $opts ['in_reply_to' => id, 'references' => [ids], 'attachments' => [[name,mime,path]], 'auto' => bool]
     * @return string Message-ID generado (sin < >)
     */
    public function send(string $toEmail, string $toName, string $subject, string $text, array $opts = []): string
    {
        $fromEmail = (string)setting('from_email', '');
        $fromName = (string)setting('from_name', setting('empresa_nombre', 'Soporte'));
        if ($fromEmail === '') {
            throw new RuntimeException('Configure el correo remitente en Configuración > Correo.');
        }
        $domain = substr(strrchr($fromEmail, '@') ?: '@localhost', 1);
        $messageId = bin2hex(random_bytes(12)) . '.' . time() . '@' . $domain;

        $headers = [
            'Date'         => date('r'),
            'From'         => self::addr($fromEmail, $fromName),
            'To'           => self::addr($toEmail, $toName),
            'Subject'      => self::encodeHeader($subject),
            'Message-ID'   => '<' . $messageId . '>',
            'MIME-Version' => '1.0',
            'X-Mailer'     => 'Soporte ' . SP_VERSION,
        ];
        $replyTo = (string)setting('reply_to_email', '');
        if ($replyTo !== '') {
            $headers['Reply-To'] = self::addr($replyTo, $fromName);
        }
        if (!empty($opts['in_reply_to'])) {
            $headers['In-Reply-To'] = '<' . $opts['in_reply_to'] . '>';
        }
        if (!empty($opts['references'])) {
            $headers['References'] = implode(' ', array_map(function ($r) {
                return '<' . $r . '>';
            }, array_slice($opts['references'], -10)));
        }
        if (!empty($opts['auto'])) {
            $headers['Auto-Submitted'] = 'auto-replied';
            $headers['X-Auto-Response-Suppress'] = 'All';
        }

        $html = self::textToHtml($text);
        $alt = 'alt_' . bin2hex(random_bytes(8));
        $altBody = "--$alt\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($text))
            . "--$alt\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($html))
            . "--$alt--\r\n";

        $attachments = $opts['attachments'] ?? [];
        if ($attachments) {
            $mix = 'mix_' . bin2hex(random_bytes(8));
            $headers['Content-Type'] = "multipart/mixed; boundary=\"$mix\"";
            $body = "--$mix\r\nContent-Type: multipart/alternative; boundary=\"$alt\"\r\n\r\n" . $altBody;
            foreach ($attachments as $a) {
                $name = self::encodeHeader($a['name']);
                $body .= "--$mix\r\n"
                    . 'Content-Type: ' . ($a['mime'] ?: 'application/octet-stream') . "; name=\"$name\"\r\n"
                    . "Content-Transfer-Encoding: base64\r\n"
                    . "Content-Disposition: attachment; filename=\"$name\"\r\n\r\n"
                    . chunk_split(base64_encode((string)file_get_contents($a['path'])));
            }
            $body .= "--$mix--\r\n";
        } else {
            $headers['Content-Type'] = "multipart/alternative; boundary=\"$alt\"";
            $body = $altBody;
        }

        if (trim((string)setting('smtp_host', '')) === '') {
            $this->sendWithMail($toEmail, $headers, $body, $fromEmail);
        } else {
            $this->sendWithSmtp($fromEmail, $toEmail, $headers, $body);
        }
        return $messageId;
    }

    public function lastLog(): string
    {
        return implode("\n", $this->log);
    }

    /* ---------------------------------------------------------------- */

    private function sendWithMail(string $to, array $headers, string $body, string $from): void
    {
        $subject = $headers['Subject'];
        unset($headers['To'], $headers['Subject']);
        $h = '';
        foreach ($headers as $k => $v) {
            $h .= "$k: $v\r\n";
        }
        if (!@mail($to, $subject, $body, rtrim($h), '-f' . $from)) {
            throw new RuntimeException('La función mail() del servidor rechazó el envío.');
        }
    }

    private function sendWithSmtp(string $from, string $to, array $headers, string $body): void
    {
        $host = trim((string)setting('smtp_host'));
        $port = (int)setting('smtp_port', '465');
        $secure = (string)setting('smtp_secure', 'ssl');
        $user = (string)setting('smtp_user', '');
        $pass = setting_secret('smtp_pass');

        $ctx = stream_context_create(['ssl' => ['SNI_enabled' => true, 'peer_name' => $host]]);
        $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $this->sock = @stream_socket_client($remote, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx);
        if (!$this->sock) {
            throw new RuntimeException("No se pudo conectar a $host:$port ($errstr)");
        }
        stream_set_timeout($this->sock, 30);
        try {
            $this->expect(220);
            $ehloHost = gethostname() ?: 'localhost';
            $this->cmd("EHLO $ehloHost", 250);
            if ($secure === 'tls') {
                $this->cmd('STARTTLS', 220);
                if (!stream_socket_enable_crypto($this->sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('No se pudo iniciar TLS con el servidor SMTP.');
                }
                $this->cmd("EHLO $ehloHost", 250);
            }
            if ($user !== '') {
                $this->cmd('AUTH LOGIN', 334);
                $this->cmd(base64_encode($user), 334, 'AUTH usuario');
                $this->cmd(base64_encode($pass), 235, 'AUTH contraseña');
            }
            $this->cmd("MAIL FROM:<$from>", 250);
            $this->cmd("RCPT TO:<$to>", [250, 251]);
            $this->cmd('DATA', 354);
            $data = '';
            foreach ($headers as $k => $v) {
                $data .= "$k: $v\r\n";
            }
            $data .= "\r\n" . $body;
            $data = preg_replace('/^\./m', '..', $data); // dot-stuffing
            fwrite($this->sock, $data . "\r\n.\r\n");
            $this->expect(250);
            $this->cmd('QUIT', 221);
        } finally {
            fclose($this->sock);
            $this->sock = null;
        }
    }

    /** @param int|int[] $expect */
    private function cmd(string $line, $expect, string $logAs = ''): string
    {
        fwrite($this->sock, $line . "\r\n");
        $this->log[] = '> ' . ($logAs ?: $line);
        return $this->expect($expect);
    }

    /** @param int|int[] $expect */
    private function expect($expect): string
    {
        $resp = '';
        while (($line = fgets($this->sock, 1024)) !== false) {
            $resp .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        $this->log[] = '< ' . trim($resp);
        $code = (int)substr($resp, 0, 3);
        if (!in_array($code, (array)$expect, true)) {
            throw new RuntimeException('Error SMTP: ' . trim($resp ?: 'sin respuesta del servidor'));
        }
        return $resp;
    }

    public static function encodeHeader(string $s): string
    {
        if (preg_match('/[^\x20-\x7E]/', $s)) {
            return mb_encode_mimeheader($s, 'UTF-8', 'B', "\r\n");
        }
        return $s;
    }

    private static function addr(string $email, string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return $email;
        }
        $enc = preg_match('/[^\x20-\x7E]/', $name) ? self::encodeHeader($name) : '"' . addcslashes($name, '"\\') . '"';
        return $enc . ' <' . $email . '>';
    }

    public static function textToHtml(string $text): string
    {
        $safe = nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'));
        $safe = preg_replace('#(https?://[^\s<]+)#', '<a href="$1">$1</a>', $safe);
        return '<!DOCTYPE html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#222">'
            . $safe . '</body></html>';
    }
}
