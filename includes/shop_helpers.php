<?php

declare(strict_types=1);

/**
 * Small view helpers for the shop. Every function returns HTML-safe output.
 */

function format_price($amount): string
{
    return htmlspecialchars('$' . number_format((float)$amount, 2), ENT_QUOTES, 'UTF-8');
}

function order_status_badge(string $status): string
{
    $map = [
        'placed' => ['badge-status-placed', 'Placed'],
        'shipped' => ['badge-status-shipped', 'Shipped'],
        'completed' => ['badge-status-completed', 'Completed'],
        'cancelled' => ['badge-status-cancelled', 'Cancelled'],
    ];
    [$class, $label] = $map[$status] ?? ['badge-secondary', ucfirst($status)];

    return '<span class="badge badge-status ' . $class . '">'
        . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
        . '</span>';
}
