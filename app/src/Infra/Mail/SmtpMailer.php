<?php
declare(strict_types=1);

namespace Ilmu\Infra\Mail;

use Ilmu\Config;
use Ilmu\Infra\Db\Repo;
use RuntimeException;

/**
 * Minimal SMTP mailer (no Composer dependency). Works with implicit TLS
 * (port 465), STARTTLS (port 587) and plain port 25. Used for account
 * confirmation emails.
 */
final class SmtpMailer
{
    public function __construct(private readonly Repo $repo)
    {
    }

    public function enabled(): bool
    {
        $flag = strtolower($this->read('smtp_enabled', 'SMTP_ENABLED', '0'));
        if (!in_array($flag, ['1', 'true', 'yes', 'on'], true)) {
            return false;
        }
        if ($this->fromAddress() === '') {
            return false;
        }
        if ($this->transport() === 'php') {
            return function_exists('mail');
        }
        return $this->host() !== '';
    }

    public function transport(): string
    {
        $value = strtolower($this->read('mail_transport', 'MAIL_TRANSPORT', 'php'));
        return $value === 'smtp' ? 'smtp' : 'php';
    }

    public function host(): string
    {
        return $this->clean($this->read('smtp_host', 'SMTP_HOST'));
    }

    public function port(): int
    {
        return max(1, min(65535, (int) $this->read('smtp_port', 'SMTP_PORT', '465')));
    }

    public function secure(): string
    {
        $value = strtolower($this->read('smtp_secure', 'SMTP_SECURE', 'ssl'));
        return in_array($value, ['ssl', 'tls', 'none'], true) ? $value : 'ssl';
    }

    public function username(): string
    {
        return $this->read('smtp_user', 'SMTP_USER');
    }

    private function password(): string
    {
        return $this->read('smtp_pass', 'SMTP_PASS');
    }

    public function fromAddress(): string
    {
        $from = $this->read('smtp_from', 'SMTP_FROM');
        if ($from !== '') {
            return $from;
        }
        $user = $this->username();
        if (filter_var($user, FILTER_VALIDATE_EMAIL)) {
            return $user;
        }
        $host = (string) parse_url(Config::get('APP_URL', ''), PHP_URL_HOST);
        return $host !== '' ? 'no-reply@' . $host : '';
    }

    public function fromName(): string
    {
        $name = $this->read('smtp_from_name', 'SMTP_FROM_NAME');
        return $name !== '' ? $name : (Config::get('APP_NAME', 'Rakota') ?: 'Rakota');
    }

    /**
     * Send an HTML email with a plain-text alternative.
     *
     * @throws RuntimeException when connecting, authenticating or sending fails
     */
    public function send(string $to, string $subject, string $html, string $text = ''): void
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Invalid recipient email.');
        }
        if (!$this->enabled()) {
            throw new RuntimeException('SMTP is not configured.');
        }
        if ($this->transport() === 'php') {
            $this->sendPhp($to, $subject, $html);
            return;
        }
        $host = $this->host();
        $port = $this->port();
        $secure = $this->secure();
        $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;

        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client($remote, $errno, $errstr, 20, STREAM_CLIENT_CONNECT);
        if (!is_resource($fp)) {
            throw new RuntimeException('Could not connect to the mail server: ' . ($errstr !== '' ? $errstr : 'connection failed'));
        }
        stream_set_timeout($fp, 20);

        try {
            $this->expect($fp, [220]);
            $this->command($fp, 'EHLO ' . $this->ehloHost(), [250]);

            if ($secure === 'tls') {
                $this->command($fp, 'STARTTLS', [220]);
                if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('Could not start TLS with the mail server.');
                }
                $this->command($fp, 'EHLO ' . $this->ehloHost(), [250]);
            }

            $user = $this->username();
            if ($user !== '') {
                $pass = $this->password();
                try {
                    $this->command($fp, 'AUTH LOGIN', [334]);
                    $this->command($fp, base64_encode($user), [334]);
                    $this->command($fp, base64_encode($pass), [235]);
                } catch (RuntimeException) {
                    // Some servers only accept AUTH PLAIN.
                    $this->command($fp, 'AUTH PLAIN ' . base64_encode("\0" . $user . "\0" . $pass), [235]);
                }
            }

            $from = $this->clean($this->fromAddress());
            if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('The From email address is not valid.');
            }
            $this->command($fp, 'MAIL FROM:<' . $from . '>', [250]);
            $this->command($fp, 'RCPT TO:<' . $to . '>', [250, 251]);
            $this->command($fp, 'DATA', [354]);
            $message = $this->buildMessage($to, $subject, $html, $text);
            // SMTP dot-stuffing.
            $message = (string) preg_replace('/^\./m', '..', $message);
            fwrite($fp, $message . "\r\n.\r\n");
            $this->expect($fp, [250]);
            $this->command($fp, 'QUIT', [221]);
        } finally {
            if (is_resource($fp)) {
                @fclose($fp);
            }
        }
    }

    /** Send through Hostinger's local mail()/sendmail (no mailbox password). */
    private function sendPhp(string $to, string $subject, string $html): void
    {
        $from = $this->clean($this->fromAddress());
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('The From email address is not valid.');
        }
        $name = $this->fromName();
        $display = preg_match('/[^\x20-\x7E]/', $name) ? $this->encodeHeader($name) : $this->clean($name);
        $headers = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        $headers .= 'From: ' . $display . ' <' . $this->clean($from) . ">\r\n";
        $headers .= 'To: <' . $this->clean($to) . ">\r\n";
        $headers .= 'Reply-To: ' . $this->clean($from) . "\r\n";
        $headers .= 'Date: ' . date('r') . "\r\n";
        $headers .= 'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $this->ehloHost() . ">\r\n";
        $headers .= 'X-Mailer: PHP/' . phpversion();
        $ok = @mail($to, $this->clean($subject), $html, $headers, '-f' . $from);
        if (!$ok) {
            throw new RuntimeException('PHP mail() returned false.');
        }
    }

    private function read(string $setting, string $envKey, string $default = ''): string
    {
        $value = $this->repo->setting($setting);
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }
        $env = Config::get($envKey);
        return $env !== '' ? trim($env) : $default;
    }

    private function ehloHost(): string
    {
        $host = $this->clean((string) parse_url(Config::get('APP_URL', ''), PHP_URL_HOST));
        return $host !== '' ? $host : 'localhost';
    }

    /** @param resource $fp @param int[] $codes */
    private function expect($fp, array $codes): string
    {
        [$code, $text] = $this->response($fp);
        if (!in_array($code, $codes, true)) {
            throw new RuntimeException('Mail server refused the request (' . $code . ').');
        }
        return $text;
    }

    /** @param resource $fp @param int[] $codes */
    private function command($fp, string $command, array $codes): string
    {
        fwrite($fp, $command . "\r\n");
        return $this->expect($fp, $codes);
    }

    /** @return array{0:int,1:string} */
    private function response($fp): array
    {
        $lines = [];
        $code = 0;
        while (($line = fgets($fp, 2048)) !== false) {
            $line = rtrim($line, "\r\n");
            $lines[] = $line;
            if (preg_match('/^(\d{3})([ -])/', $line, $m)) {
                $code = (int) $m[1];
                if ($m[2] === ' ') {
                    break;
                }
            } else {
                break;
            }
        }
        return [$code, implode(' ', $lines)];
    }

    private function buildMessage(string $to, string $subject, string $html, string $text): string
    {
        $from = $this->fromAddress();
        $fromName = $this->fromName();
        $host = $this->ehloHost();
        $boundary = '=_rakota_' . bin2hex(random_bytes(12));
        $plain = $text !== '' ? $text : trim((string) preg_replace('/\s+/', ' ', strip_tags(str_replace(['<br>', '</p>', '</div>'], "\n", $html))));

        $headers = [
            'Date: ' . date('r'),
            'From: ' . $this->encodeHeader($fromName) . ' <' . $this->clean($from) . '>',
            'To: <' . $this->clean($to) . '>',
            'Subject: ' . $this->encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $host . '>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            'X-Mailer: Rakota',
        ];

        $body = '--' . $boundary . "\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($plain), 76, "\r\n")
            . '--' . $boundary . "\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($html), 76, "\r\n")
            . '--' . $boundary . '--';

        return implode("\r\n", $headers) . "\r\n\r\n" . $body;
    }

    private function encodeHeader(string $value): string
    {
        return '=?UTF-8?B?' . base64_encode($this->clean($value)) . '?=';
    }

    private function clean(string $value): string
    {
        return trim((string) preg_replace('/[\r\n]+/', ' ', $value));
    }
}
