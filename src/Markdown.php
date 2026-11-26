<?php

declare(strict_types=1);

function render_markdown(string $text): string
{
    $lines = preg_split('/\R/', trim($text)) ?: [];
    $html = [];
    $inCode = false;
    $code = [];

    foreach ($lines as $line) {
        if (trim($line) === '```') {
            if ($inCode) {
                $html[] = '<pre><code>' . e(implode("\n", $code)) . '</code></pre>';
                $code = [];
            }
            $inCode = !$inCode;
            continue;
        }
        if ($inCode) {
            $code[] = $line;
            continue;
        }

        $safe = e($line);
        $safe = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $safe) ?? $safe;
        $safe = preg_replace('/`([^`]+)`/', '<code>$1</code>', $safe) ?? $safe;
        $safe = preg_replace(
            '/\[(.+?)\]\((https?:\/\/[^\s)]+)\)/',
            '<a href="$2" rel="nofollow noopener">$1</a>',
            $safe
        ) ?? $safe;
        $html[] = $safe === '' ? '<br>' : '<p>' . $safe . '</p>';
    }

    if ($inCode) {
        $html[] = '<pre><code>' . e(implode("\n", $code)) . '</code></pre>';
    }
    return implode("\n", $html);
}
