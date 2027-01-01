<?php

declare(strict_types=1);

namespace QualitySystem\Support;

/** Builds one message with a plain and a formatted version. Everything typed by people is encoded. */
final class MailMessage
{
    public static function build(string $from, string $fromName, string $to, string $subject, string $plain, string $html): string
    {
        $boundary = 'part-' . bin2hex(random_bytes(12));
        $part = static fn(string $type, string $text): string => "--$boundary\r\nContent-Type: $type; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text)) ;
        return implode("\r\n", [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . ($fromName !== '' ? self::words($fromName) . " <$from>" : $from),
            "To: $to",
            'Subject: ' . self::words($subject),
            'Message-ID: <' . bin2hex(random_bytes(16)) . substr((string)strrchr($from, '@'), 0) . '>',
            'MIME-Version: 1.0',
            // Keeps automatic replies such as "out of office" from answering the platform.
            'Auto-Submitted: auto-generated',
            'X-Auto-Response-Suppress: All',
            "Content-Type: multipart/alternative; boundary=\"$boundary\"",
            '',
            $part('text/plain', $plain) . $part('text/html', $html) . "--$boundary--",
        ]);
    }

    /** RFC 2047: encoded words of at most 75 characters that never split a letter. */
    private static function words(string $text): string
    {
        $words = [];
        $word = '';
        foreach (mb_str_split(preg_replace('/[\x00-\x1f\x7f]+/', ' ', $text)) as $letter) {
            if (strlen($word . $letter) > 45) {
                $words[] = $word;
                $word = '';
            }
            $word .= $letter;
        }
        $words[] = $word;
        return implode("\r\n ", array_map(static fn(string $w): string => '=?UTF-8?B?' . base64_encode($w) . '?=', $words));
    }
}
