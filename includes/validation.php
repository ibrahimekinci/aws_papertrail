<?php

declare(strict_types=1);

/**
 * Shared input checks for customer contact details.
 * Each function returns an error message, or '' when the value is fine.
 */

function validate_full_name(string $name): string
{
    $len = mb_strlen($name);
    return ($len < 2 || $len > 100) ? 'Please enter your full name (2 to 100 characters).' : '';
}

function validate_email_address(string $email): string
{
    if ($email === '' || mb_strlen($email) > 100 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return 'Please enter a valid email address.';
    }
    return '';
}

function validate_phone(string $phone): string
{
    // Digits with optional +, spaces, dashes, dots and brackets. 8 to 15 digits in total.
    $digits = preg_replace('/\D/', '', $phone);
    if (preg_match('/^\+?[0-9 ().-]{8,25}$/', $phone) !== 1 || strlen((string)$digits) < 8 || strlen((string)$digits) > 15) {
        return 'Please enter a valid contact number, for example 0412 345 678.';
    }
    return '';
}

function validate_address(string $address): string
{
    $len = mb_strlen($address);
    return ($len < 10 || $len > 500) ? 'Please enter a full shipping address (10 to 500 characters).' : '';
}
