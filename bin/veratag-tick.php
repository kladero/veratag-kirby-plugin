<?php

declare(strict_types=1);

use VeraTag\Kirby\Bootstrap\ServiceContainer;

// The job needs only Composer's autoloader and the site's storage directory. Where that directory lives is part of the
// site's own folder setup, so the cron entry names it.
if ($argc !== 2 || !is_dir($argv[1])) {
    fwrite(STDERR, 'Usage: php veratag-tick.php <Kirby storage directory>' . PHP_EOL);
    exit(1);
}
$autoload = dirname(__DIR__, 4) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, 'Composer-managed Kirby site autoloader is missing.' . PHP_EOL);
    exit(1);
}
require $autoload;
(new ServiceContainer($argv[1]))->jobs->tick();
fwrite(STDOUT, 'vera[tag] tick complete.' . PHP_EOL);
