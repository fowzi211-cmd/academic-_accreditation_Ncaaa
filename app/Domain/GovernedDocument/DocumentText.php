<?php

declare(strict_types=1);

namespace QualitySystem\Domain\GovernedDocument;

/** Turns the plain text of a section into blocks: "- " bullets, "1. " numbers, "| a | b |" tables. */
final class DocumentText
{
    /** @return list<array{type:string, items?:list<string>, rows?:list<list<string>>, text?:string}> */
    public static function blocks(string $text): array
    {
        $blocks = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            $last = count($blocks) - 1;
            if ($line === '') {
                $blocks[] = ['type' => 'gap'];
            } elseif (preg_match('/^\|(.+)\|$/u', $line, $match)) {
                $cells = array_map('trim', explode('|', $match[1]));
                if (preg_match('/^[\s|:\-]+$/', $match[1]) && str_contains($match[1], '-')) continue; // Markdown separator row
                if ($last >= 0 && $blocks[$last]['type'] === 'table') $blocks[$last]['rows'][] = $cells;
                else $blocks[] = ['type' => 'table', 'rows' => [$cells]];
            } elseif (preg_match('/^[-•*]\s+(.+)$/u', $line, $match)) {
                if ($last >= 0 && $blocks[$last]['type'] === 'bullets') $blocks[$last]['items'][] = $match[1];
                else $blocks[] = ['type' => 'bullets', 'items' => [$match[1]]];
            } elseif (preg_match('/^[0-9٠-٩]{1,3}[.)\-]\s+(.+)$/u', $line, $match)) {
                if ($last >= 0 && $blocks[$last]['type'] === 'numbers') $blocks[$last]['items'][] = $match[1];
                else $blocks[] = ['type' => 'numbers', 'items' => [$match[1]]];
            } else {
                $blocks[] = ['type' => 'text', 'text' => $line];
            }
        }
        return array_values(array_filter($blocks, static fn(array $block): bool => $block['type'] !== 'gap'));
    }

    public static function html(string $text): string
    {
        $h = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $html = '';
        foreach (self::blocks($text) as $block) {
            if ($block['type'] === 'table') {
                $html .= '<table class="doc-table">';
                foreach ($block['rows'] as $index => $row) {
                    $tag = $index === 0 ? 'th' : 'td';
                    $html .= '<tr>' . implode('', array_map(static fn(string $cell): string => "<$tag>" . $h($cell) . "</$tag>", $row)) . '</tr>';
                }
                $html .= '</table>';
            } elseif ($block['type'] === 'text') {
                $html .= '<p>' . $h($block['text']) . '</p>';
            } else {
                $tag = $block['type'] === 'bullets' ? 'ul' : 'ol';
                $html .= "<$tag>" . implode('', array_map(static fn(string $item): string => '<li>' . $h($item) . '</li>', $block['items'])) . "</$tag>";
            }
        }
        return $html;
    }
}
