<?php

declare(strict_types=1);

namespace QualitySystem\Support;

/** Interface texts from app/Lang/{language}.php. The choice is kept in the session. */
final class Translator
{
    public const LANGUAGES = ['ar', 'en'];
    private array $texts;

    public function __construct(public readonly string $language)
    {
        $this->texts = require dirname(__DIR__) . '/Lang/' . (in_array($language, self::LANGUAGES, true) ? $language : 'ar') . '.php';
    }

    public static function fromRequest(): self
    {
        $asked = $_GET['lang'] ?? null;
        if (is_string($asked) && in_array($asked, self::LANGUAGES, true)) $_SESSION['ui_language'] = $asked;
        $language = $_SESSION['ui_language'] ?? 'ar';
        return new self(in_array($language, self::LANGUAGES, true) ? $language : 'ar');
    }

    public function get(string $key, array $values = []): string
    {
        $text = $this->texts[$key] ?? $key;
        foreach ($values as $name => $value) $text = str_replace('{' . $name . '}', (string)$value, $text);
        return $text;
    }

    public function direction(): string
    {
        return $this->language === 'ar' ? 'rtl' : 'ltr';
    }
}
