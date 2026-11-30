<?php

require_once __DIR__ . '/Logger.php';
require_once __DIR__ . '/db_config.php';

function getDatabaseConnection(): mysqli
{
    try {
        return openMysqliConnection();
    } catch (Throwable $e) {
        Logger::error("Database Connection Failed", $e);
        http_response_code(500);
        die("A database connection error occurred. Please try again later.");
    }
}

$db = $GLOBALS['db'] = getDatabaseConnection();