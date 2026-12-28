<?php

declare(strict_types=1);

namespace QualitySystem\Support;

/** Compares Arabic and English codes and names, ignoring spelling variants and punctuation. */
final class LabelMatcher
{
    private const VARIANTS = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ة' => 'ه', 'ـ' => '',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ];

    public static function normalize(string $value): string
    {
        // Punctuation, spaces and Arabic diacritics are dropped; letters of any script are kept.
        return preg_replace('/[^\p{L}\p{N}]+/u', '', strtr(strtolower($value), self::VARIANTS)) ?? '';
    }

    /** Similarity of two normalized labels, 0 to 100. */
    public static function similarity(string $first, string $second): float
    {
        // similar_text() compares bytes, and Arabic letters share their first byte, which
        // inflates the score. Give every distinct character its own single byte instead.
        $characters = array_values(array_unique(preg_split('//u', $first . $second, -1, PREG_SPLIT_NO_EMPTY) ?: []));
        if (count($characters) <= 256) {
            $map = [];
            foreach ($characters as $index => $character) {
                $map[$character] = chr($index);
            }
            $first = strtr($first, $map);
            $second = strtr($second, $map);
        }
        similar_text($first, $second, $percent);
        return $percent;
    }
}
