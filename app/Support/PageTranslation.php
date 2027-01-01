<?php

declare(strict_types=1);

namespace QualitySystem\Support;

/**
 * Shows the older, English-only pages in Arabic. The finished page passes through here once:
 * known texts are replaced and the layout is turned to right-to-left. Typed content, form
 * values, scripts and anything that is not an HTML page stay exactly as they are.
 */
final class PageTranslation
{
    private const TAG = '<(?:"[^"]*+"|\'[^\']*+\'|[^"\'>]++)*+>';
    private const SEPARATOR = '/((?<=[\p{L}\)]:)\s|(?<=^Welcome,)\s|\s[|·—-]\s)/u';

    /** @param array<string, string> $texts English text => Arabic text, with # for each number */
    public function __construct(private readonly array $texts) {}

    /** Called once the visitor is known. $file is the page that is about to run, or null for an older template. */
    public static function start(?string $file = null): void
    {
        if ($file !== null && (!is_file($file) || !str_contains((string)file_get_contents($file), 'nav.php'))) return;
        if (Translator::fromRequest()->language !== 'ar') return;
        ob_start(static function (string $page): string {
            foreach (headers_list() as $header) {
                if (preg_match('#^Content-Disposition:|^Content-Type:(?!\s*text/html)#i', $header)) return $page;
            }
            return (new self(require dirname(__DIR__) . '/Lang/pages_ar.php'))->page($page);
        });
    }

    public function page(string $page): string
    {
        // A choice without its own value sends its text, so the English text becomes the value first.
        $result = preg_replace_callback('#<option(?![^>]*\bvalue\s*=)([^>]*)>([^<]*)#i', static fn(array $m): string => '<option value="' . htmlspecialchars(trim(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')), ENT_QUOTES, 'UTF-8') . '"' . $m[1] . '>' . $m[2], $page);
        if ($result === null) return $page;
        $result = preg_replace_callback('#(?<keep><!--.*?-->|<script\b.*?</script>)|(?<style><style(?![^>]*\bdata-logical)[^>]*>.*?</style>|<style\b.*?</style>)|(?<typed>' . self::TAG . '(?<=>))|(?<text>[^<]+)#is', $this->part(...), $result);
        return $result ?? $page;
    }

    private bool $raw = false;

    private function part(array $m): string
    {
        if (($m['keep'] ?? '') !== '') return $m[0];
        if (($m['style'] ?? '') !== '') return str_contains(strtok($m[0], '>'), 'data-logical') ? $m[0] : self::mirror($m[0]);
        if (($m['typed'] ?? '') !== '') {
            if (preg_match('#^<(/?)(?:textarea|pre|code)\b#i', $m[0], $tag)) $this->raw = $tag[1] === '';
            return $this->tag($m[0]);
        }
        return $this->raw ? $m[0] : $this->encoded($m[0]);
    }

    private function tag(string $tag): string
    {
        if (preg_match('#^<html\b#i', $tag)) return '<html lang="ar" dir="rtl">';
        $names = 'placeholder|title|aria-label|alt';
        // The label of a button is its value, unless the value is sent under a name.
        if (preg_match('#^<input\b[^>]*\btype=["\']?(?:submit|button|reset)\b#i', $tag) && !preg_match('#\sname\s*=#i', $tag)) $names .= '|value';
        $tag = preg_replace_callback('#(\s(?:' . $names . ')=)"([^"]*)"#i', fn(array $m): string => $m[1] . '"' . $this->encoded($m[2]) . '"', $tag) ?? $tag;
        $tag = preg_replace_callback('#(confirm\((?:\'|&quot;|&\#0?39;))(.*?)((?:\'|&quot;|&\#0?39;)\))#', fn(array $m): string => $m[1] . $this->encoded($m[2]) . $m[3], $tag) ?? $tag;
        return preg_replace_callback('#\sstyle="[^"]*"#i', static fn(array $m): string => self::mirror($m[0]), $tag) ?? $tag;
    }

    /** Text as it stands in the page, with entities. */
    private function encoded(string $text): string
    {
        if (!preg_match('/[A-Za-z]{2}/', $text)) return $text;
        preg_match('/^(\s*)(.*?)(\s*)$/su', $text, $m);
        $plain = preg_replace('/\s+/u', ' ', html_entity_decode($m[2] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($plain === null || $plain === '') return $text;
        $arabic = $this->text($plain);
        return $arabic === null ? $text : $m[1] . htmlspecialchars($arabic, ENT_QUOTES, 'UTF-8') . $m[3];
    }

    /** Arabic for a plain text, or null when nothing in it is known. */
    public function text(string $text): ?string
    {
        $whole = $this->piece($text);
        if ($whole !== null) return $whole;
        if (preg_match('/^([^:]+:) (.+)$/u', $text, $m)) {
            $label = $this->piece($m[1]);
            $rest = $label === null ? null : $this->piece($m[2]);
            if ($rest !== null) return $label . ' ' . $rest;
        }
        $parts = preg_split(self::SEPARATOR, $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        if (count($parts) < 2) return null;
        $known = false;
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) continue;
            $arabic = $this->piece($part);
            if ($arabic !== null) { $parts[$i] = $arabic; $known = true; }
        }
        return $known ? implode('', $parts) : null;
    }

    /** A known text, also with dashes, arrows or numbering in front of it. */
    private function piece(string $text): ?string
    {
        $whole = $this->lookup($text);
        if ($whole !== null) return $whole;
        if (!preg_match('/^([^\p{L}]+)(\p{L}.*)$/u', $text, $m)) return null;
        $rest = $this->lookup($m[2]);
        if ($rest === null) return null;
        return str_starts_with($rest, '--') ? $rest : $m[1] . $rest;
    }

    private function lookup(string $text): ?string
    {
        preg_match_all('/\d+/', $text, $numbers);
        $arabic = $this->texts[preg_replace('/\d+/', '#', $text)] ?? null;
        if ($arabic === null) return null;
        // In "Course Reports #5" the first sign is written in the page and the second stands for the number.
        $arabic = str_replace('##', "\0#", $arabic);
        // Joined numbers such as 2026-2027 keep their order inside Arabic text.
        $arabic = preg_replace('~#(?:[-/.:]#)+~', "\u{2066}$0\u{2069}", $arabic) ?? $arabic;
        foreach ($numbers[0] as $number) $arabic = preg_replace('/#/', $number, $arabic, 1) ?? $arabic;
        return str_replace("\0", '#', $arabic);
    }

    /** Swaps left and right in style rules. */
    private static function mirror(string $css): string
    {
        return preg_replace_callback('/(?<=[\s;:{"-])(left|right)(?=\s*[:;!}"-]|-(?:width|color|style|radius))/', static fn(array $m): string => $m[1] === 'left' ? 'right' : 'left', $css) ?? $css;
    }
}
