<?php

declare(strict_types=1);

/**
 * Small view helpers for the shop. Every function returns HTML-safe output.
 */

function format_price($amount): string
{
    return htmlspecialchars('$' . number_format((float)$amount, 2), ENT_QUOTES, 'UTF-8');
}

/** "In stock", "Only N left" or "Out of stock" as a small coloured label. */
function stock_badge($stock): string
{
    $stock = (int)$stock;
    if ($stock <= 0) {
        return '<span class="stock-badge stock-out">Out of stock</span>';
    }
    if ($stock <= 3) {
        return '<span class="stock-badge stock-low">Only ' . $stock . ' left</span>';
    }
    return '<span class="stock-badge stock-in">In stock</span>';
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
