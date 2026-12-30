<?php
declare(strict_types=1);

/**
 * Inline SVG icon set - no icon font, no external requests.
 * Usage: icon('phone', 'ic ic-sm')
 */
function icon(string $name, string $class = 'ic'): string
{
    $paths = [
        'arrow' => '<path d="M7 17 17 7M9 7h8v8"/>',
        'arrow-down' => '<path d="M12 5v14M6 13l6 6 6-6"/>',
        'phone' => '<path d="M6.5 3h3l1.5 4-2 1.5a12 12 0 0 0 6.5 6.5L17 13l4 1.5v3A2.5 2.5 0 0 1 18.5 20C10.5 19.4 4.6 13.5 4 5.5A2.5 2.5 0 0 1 6.5 3Z"/>',
        'pin' => '<path d="M12 21s7-6.1 7-11a7 7 0 1 0-14 0c0 4.9 7 11 7 11Z"/><circle cx="12" cy="10" r="2.6"/>',
        'check' => '<path d="m4.5 12.5 5 5 10-11"/>',
        'chat' => '<path d="M20 12a7.5 7.5 0 0 1-7.5 7.5H8L4 22v-4.6A7.5 7.5 0 0 1 12.5 4.5 7.5 7.5 0 0 1 20 12Z"/>',
        'mind' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 3.5v17M8 8.5c1.6 0 2.6 1.2 2.6 3.5S9.6 15.5 8 15.5M16 8.5c-1.6 0-2.6 1.2-2.6 3.5s1 3.5 2.6 3.5"/>',
        'pulse' => '<path d="M3 12h4l2.2-6 4 12 2.3-6H21"/>',
        'family' => '<circle cx="8.5" cy="8" r="3"/><circle cx="16.5" cy="9.5" r="2.4"/><path d="M3 20c0-3.3 2.5-5.5 5.5-5.5S14 16.7 14 20M15 20c0-2.4 1.6-4 3.6-4s2.9 1.2 3 3"/>',
        'path' => '<path d="M6 20c0-4 3-4 3-8s-3-4-3-8M18 20c0-4-3-4-3-8s3-4 3-8"/><path d="M9 12h6"/>',
        'shield' => '<path d="M12 3 5 6v5.5c0 4.4 3 8 7 9.5 4-1.5 7-5.1 7-9.5V6l-7-3Z"/><path d="m9 12 2 2 4-4.5"/>',
        'heart' => '<path d="M12 20s-7-4.4-7-9a4 4 0 0 1 7-2.6A4 4 0 0 1 19 11c0 4.6-7 9-7 9Z"/>',
        'quote' => '<path d="M9 6C6 7 4.5 9.4 4.5 12.5A5 5 0 0 0 9 17.5c2 0 3.5-1.4 3.5-3.4 0-1.9-1.3-3.2-3.1-3.2h-.6c.2-1.4 1-2.4 2.3-3L9 6Zm9 0c-3 1-4.5 3.4-4.5 6.5A5 5 0 0 0 18 17.5c2 0 3.5-1.4 3.5-3.4 0-1.9-1.3-3.2-3.1-3.2h-.6c.2-1.4 1-2.4 2.3-3L18 6Z"/>',
        'send' => '<path d="m4 12 16-8-6.5 16L11 14l-7-2Z"/>',
        'close' => '<path d="M6 6l12 12M18 6 6 18"/>',
        'spark' => '<path d="M12 3v5M12 16v5M3 12h5M16 12h5M6.5 6.5l3 3M14.5 14.5l3 3M17.5 6.5l-3 3M9.5 14.5l-3 3"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'whatsapp' => '<path d="M4 20l1.4-4A8 8 0 1 1 12 20a8 8 0 0 1-3.8-1L4 20Z"/><path d="M9 9.5c0 3 2.5 5.5 5.5 5.5.6 0 1.2-.6 1.2-1.2l-1.6-.8-1 .8c-1-.5-1.9-1.4-2.4-2.4l.8-1-.8-1.6c-.6 0-1.7.1-1.7 1.2Z"/>',
    ];
    $body = $paths[$name] ?? $paths['spark'];
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
        . 'stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" '
        . 'focusable="false">' . $body . '</svg>';
}