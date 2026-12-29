<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

$flags = defined('WP_CLI') && WP_CLI ? ($args ?? []) : array_slice($argv, 1);
if ($flags !== [] && $flags !== ['--editors'] && $flags !== ['editors']) {
    fwrite(STDERR, "Usage: php bin/provision.php [--editors]\n");
    exit(2);
}
require_once dirname(__DIR__, 4) . '/wp-load.php';

Nexa_CMS_Role_Manager::provision((bool) $flags);
fwrite(STDOUT, "Provisioned reviewer and publisher roles."
    . ($flags ? " Enabled editor submission." : "") . " No users assigned.\n");
