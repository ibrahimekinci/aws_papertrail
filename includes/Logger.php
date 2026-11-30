<?php

class Logger
{
    public static function error(string $message, ?Throwable $exception = null): void
    {
        self::writeLog("ERROR", $message, $exception);
    }

    public static function info(string $message): void
    {
        self::writeLog("INFO", $message);
    }

    private static function writeLog(string $level, string $message, ?Throwable $exception = null): void
    {
        $timestamp = date('Y-m-d H:i:s');

        $logMessage = "[$timestamp] $level: $message";
        if ($exception) {
            $logMessage .= " | Exception: " . $exception->getMessage() . " | File: " . $exception->getFile() . ":" . $exception->getLine();
        }

        // Send logs through PHP's error_log so Apache and CLI stream to stderr/CloudWatch.
        error_log(trim($logMessage));
    }
}