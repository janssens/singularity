<?php
declare(strict_types=1);

final class Mailer
{
    /**
     * @param array $attachments liste de ['name' => ..., 'type' => ..., 'data' => binaire]
     */
    public static function send(string $to, string $subject, string $text, array $attachments = []): bool
    {
        $from = cfg('mail_from');
        $subjectEnc = mb_encode_mimeheader($subject, 'UTF-8', 'Q');
        $headers = [
            'From: ' . $from,
            'MIME-Version: 1.0',
            'Auto-Submitted: auto-generated',
            'X-Mailer: Singularite',
        ];

        if (!$attachments) {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: 8bit';
            $body = $text;
        } else {
            $b = 'sg-' . bin2hex(random_bytes(12));
            $headers[] = 'Content-Type: multipart/mixed; boundary="' . $b . '"';
            $body = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $text . "\r\n";
            foreach ($attachments as $a) {
                $name = preg_replace('/[^A-Za-z0-9._-]/', '_', $a['name']);
                $body .= "--$b\r\nContent-Type: {$a['type']}; name=\"$name\"\r\n"
                    . "Content-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$name\"\r\n\r\n"
                    . chunk_split(base64_encode($a['data'])) . "\r\n";
            }
            $body .= "--$b--\r\n";
        }

        if (cfg('mail_debug')) { // développement uniquement : écrit les emails dans un fichier au lieu de les envoyer
            file_put_contents(STORAGE . '/logs/mail-debug.log', "To: $to\nSubject: $subject\n\n$text\n" . str_repeat('-', 60) . "\n", FILE_APPEND);
            return true;
        }
        if (cfg('smtp.enabled')) {
            return self::smtp($to, $subjectEnc, implode("\r\n", $headers), $body);
        }
        $fromAddr = self::addr($from);
        return @mail($to, $subjectEnc, $body, implode("\r\n", $headers), '-f' . $fromAddr);
    }

    private static function addr(string $s): string
    {
        return preg_match('/<([^>]+)>/', $s, $m) ? $m[1] : trim($s);
    }

    /** Client SMTP minimal (AUTH LOGIN, SSL implicite ou STARTTLS). */
    private static function smtp(string $to, string $subject, string $headers, string $body): bool
    {
        $host = cfg('smtp.host');
        $port = (int)cfg('smtp.port');
        $remote = ($port === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $fp = @stream_socket_client($remote, $errno, $errstr, 15);
        if (!$fp) {
            logmsg("SMTP connexion impossible: $errstr");
            return false;
        }
        stream_set_timeout($fp, 15);
        $read = function () use ($fp) {
            $data = '';
            while (($line = fgets($fp, 515)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') break;
            }
            return $data;
        };
        $cmd = function (string $c, string $expect) use ($fp, $read) {
            fwrite($fp, $c . "\r\n");
            $r = $read();
            if (strpos($r, $expect) !== 0) throw new RuntimeException('SMTP: ' . trim($r) . ' (après ' . strtok($c, ' ') . ')');
            return $r;
        };
        try {
            $read();
            $ehlo = parse_url(cfg('base_url'), PHP_URL_HOST) ?: 'localhost';
            $cmd("EHLO $ehlo", '250');
            if ($port !== 465) {
                $cmd('STARTTLS', '220');
                stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                $cmd("EHLO $ehlo", '250');
            }
            $cmd('AUTH LOGIN', '334');
            $cmd(base64_encode(cfg('smtp.user')), '334');
            $cmd(base64_encode(cfg('smtp.pass')), '235');
            $cmd('MAIL FROM:<' . self::addr(cfg('mail_from')) . '>', '250');
            $cmd("RCPT TO:<$to>", '25');
            $cmd('DATA', '354');
            $msg = "To: <$to>\r\nSubject: $subject\r\nDate: " . date('r') . "\r\nMessage-ID: <" . bin2hex(random_bytes(8)) . "@$ehlo>\r\n" . $headers . "\r\n\r\n" . $body;
            $msg = preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], ["\n", "\r\n"], $msg));
            $cmd($msg . "\r\n.", '250');
            $cmd('QUIT', '221');
            return true;
        } catch (Throwable $e) {
            logmsg($e->getMessage());
            return false;
        } finally {
            fclose($fp);
        }
    }
}
