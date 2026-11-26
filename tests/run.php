<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/Security.php';
require dirname(__DIR__) . '/src/Markdown.php';

session_start();

assert(e('<script>') === '&lt;script&gt;');
$html = render_markdown('**bold** and `<script>`' . "\n\n```php\n echo \"safe\";\n```");
assert(str_contains($html, '<strong>bold</strong>'));
assert(str_contains($html, '&lt;script&gt;'));
assert(str_contains($html, '<pre><code>'));
assert(!str_contains($html, '<script>'));

$_SESSION['csrf'] = 'known-token';
assert(str_contains(csrf_field(), 'known-token'));

echo "All smoke tests passed.\n";
