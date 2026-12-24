<?php

namespace App\Logging;

use Monolog\Formatter\LineFormatter;
use Monolog\Handler\FilterHandler;
use Monolog\Handler\HandlerInterface;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Handler\WhatFailureGroupHandler;
use Monolog\Logger;

/**
 * Logs by date and kind: errors in storage/logs/error/error-YYYY-MM-DD.log, everything below in
 * storage/logs/info/info-YYYY-MM-DD.log. Old files are removed by App\Support\LogRetention.
 */
class SplitDailyLogger
{
    public function __invoke(array $config): Logger
    {
        $lowest = Logger::toMonologLevel($config['level'] ?? 'debug');

        return new Logger('payroll', [
            new FilterHandler($this->file('error', $config), max($lowest, Logger::ERROR), Logger::EMERGENCY),
            new FilterHandler($this->file('info', $config), $lowest, Logger::WARNING),
        ]);
    }

    private function file(string $kind, array $config): HandlerInterface
    {
        $folder = $config['path'] . DIRECTORY_SEPARATOR . $kind;
        if (! is_dir($folder)) {
            // The web server and the command line both write here.
            $mask = umask(0002);
            @mkdir($folder, 0775, true);
            umask($mask);
        }
        // 0 files = no limit here: LogRetention removes by date, not by how many files there are.
        $handler = new RotatingFileHandler($folder . DIRECTORY_SEPARATOR . $kind . '.log', 0, Logger::DEBUG, true, $config['permission'] ?? 0666);
        $formatter = new LineFormatter(null, 'Y-m-d H:i:s', true, true);
        $formatter->includeStacktraces();
        $handler->setFormatter($formatter);

        // A log file that cannot be written (e.g. made by another user) must never stop the page or the save.
        return new WhatFailureGroupHandler([$handler]);
    }
}
