<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use QualitySystem\Support\AppLogger;

/** Hands messages to the institution's mail server (RFC 5321). One connection serves several messages. */
final class SmtpClient
{
    private const TIMEOUT = 15;

    /** @var resource|null */
    private $stream = null;
    /** @var array<string,string> */
    private array $abilities = [];

    public function __construct(private readonly string $host, private readonly int $port, private readonly string $security, private readonly string $username, #[\SensitiveParameter] private readonly string $password, private readonly string $from) {}

    /** @throws MailException */
    public function send(string $to, string $message): void
    {
        if ($this->stream === null) $this->open();
        $this->ask("MAIL FROM:<{$this->from}>", [250], 'error_mail_sender', true);
        try {
            $this->ask("RCPT TO:<$to>", [250, 251], 'error_mail_recipient', false);
            $this->ask('DATA', [354], 'error_mail_refused', false);
        } catch (MailException $error) {
            if (!$error->everyone) $this->ask('RSET', [250], 'error_mail_connection', true);
            throw $error;
        }
        $body = preg_replace('/^\./m', '..', str_replace("\n", "\r\n", str_replace("\r\n", "\n", $message)));
        $this->write($body . "\r\n.", true);
        $this->expect([250], 'error_mail_refused', false, true);
    }

    public function close(): void
    {
        if ($this->stream === null) return;
        @fwrite($this->stream, "QUIT\r\n");
        $this->drop();
    }

    private function open(): void
    {
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $this->host, 'SNI_enabled' => true, 'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT]]);
        $name = str_contains($this->host, ':') ? "[{$this->host}]" : $this->host;
        // Reached without encryption first, so that a wrong certificate can be told from a closed port.
        $stream = @stream_socket_client("tcp://$name:{$this->port}", $number, $reason, 10, STREAM_CLIENT_CONNECT, $context);
        if ($stream === false) $this->fail('error_mail_connection', "connect $number");
        $this->stream = $stream;
        stream_set_timeout($stream, self::TIMEOUT);
        if ($this->security === 'ssl') $this->encrypt();
        $this->expect([220], 'error_mail_connection', true);
        $this->hello();
        if ($this->security === 'tls') {
            if (!isset($this->abilities['STARTTLS'])) $this->fail('error_mail_tls', 'STARTTLS is not offered');
            $this->ask('STARTTLS', [220], 'error_mail_tls', true);
            // Anything already received was sent before encryption and could be forged.
            if (stream_get_meta_data($stream)['unread_bytes'] > 0) $this->fail('error_mail_tls', 'data before encryption');
            $this->encrypt();
            $this->hello();
        }
        if ($this->username !== '') $this->signIn();
    }

    private function encrypt(): void
    {
        if (@stream_socket_enable_crypto($this->stream, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT) !== true) $this->fail('error_mail_tls', 'encryption failed');
    }

    private function hello(): void
    {
        $name = preg_replace('/[^a-z0-9.-]/i', '', substr((string)strrchr($this->from, '@'), 1)) ?: 'localhost';
        $this->abilities = [];
        foreach (array_slice($this->ask("EHLO $name", [250], 'error_mail_connection', true), 1) as $line) {
            [$ability, $values] = explode(' ', $line, 2) + [1 => ''];
            $this->abilities[strtoupper($ability)] = strtoupper($values);
        }
    }

    private function signIn(): void
    {
        if ($this->security === 'none') $this->fail('error_mail_open', 'password without encryption');
        $ways = explode(' ', $this->abilities['AUTH'] ?? '');
        if (in_array('PLAIN', $ways, true)) {
            $this->ask('AUTH PLAIN ' . base64_encode("\0{$this->username}\0{$this->password}"), [235], 'error_mail_login', true);
        } elseif (in_array('LOGIN', $ways, true)) {
            $this->ask('AUTH LOGIN', [334], 'error_mail_login', true);
            $this->ask(base64_encode($this->username), [334], 'error_mail_login', true);
            $this->ask(base64_encode($this->password), [235], 'error_mail_login', true);
        } else {
            $this->fail('error_mail_login_way', 'no supported sign-in');
        }
    }

    /** @return list<string> the lines of the answer without their code */
    private function ask(string $command, array $codes, string $key, bool $everyone): array
    {
        $this->write($command, false);
        return $this->expect($codes, $key, $everyone);
    }

    private function write(string $text, bool $message): void
    {
        $text .= "\r\n";
        for ($done = 0, $length = strlen($text); $done < $length; $done += $written) {
            $written = @fwrite($this->stream, substr($text, $done, 8192));
            // The server takes a message only after its last line, so an interrupted one was not sent.
            if (!$written) $this->fail('error_mail_connection', $message ? 'broke while sending' : 'broke');
        }
    }

    private function expect(array $codes, string $key, bool $everyone, bool $handed = false): array
    {
        $lines = [];
        do {
            $line = count($lines) < 100 ? @fgets($this->stream, 2048) : false;
            if ($line === false || !preg_match('/^(\d{3})([ -]?)(.*)$/D', rtrim($line, "\r\n"), $found)) $this->fail('error_mail_connection', 'no answer', 0, $handed);
            $lines[] = $found[3];
        } while ($found[2] === '-');
        $code = (int)$found[1];
        if (in_array($code, $codes, true)) return $lines;
        // 421 closes the connection whatever was asked.
        if ($everyone || $code === 421) $this->fail($code === 421 ? 'error_mail_connection' : $key, 'answer', $code);
        AppLogger::write('mail_refused', ['reason' => $key, 'answer' => $code]);
        throw new MailException($key, false, false, $code);
    }

    /** The server's own words may repeat an address, so only the step and its code are logged. */
    private function fail(string $key, string $step, int $code = 0, bool $maybeSent = false): never
    {
        $this->drop();
        AppLogger::write('mail_server_failed', ['reason' => $key, 'step' => $step, 'answer' => $code]);
        throw new MailException($key, true, $maybeSent, $code);
    }

    private function drop(): void
    {
        if (is_resource($this->stream)) @fclose($this->stream);
        $this->stream = null;
    }
}
