<?php

declare(strict_types=1);

/*
 * Cron entry point for the managed server (docs/deploy.md). Its cron panel starts a PHP file without arguments, so
 * this file is `php artisan schedule:run`. The scheduler starts each task as `php artisan <command>`, so `artisan`
 * must sit next to this file.
 */

use Illuminate\Foundation\Application;
use Symfony\Component\Console\Input\ArgvInput;

define('LARAVEL_START', microtime(true));

require __DIR__ . '/vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__ . '/bootstrap/app.php';

exit($app->handleCommand(new ArgvInput(['artisan', 'schedule:run'])));
