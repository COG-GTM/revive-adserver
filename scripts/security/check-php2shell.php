#!/usr/bin/env php
<?php

/*
+---------------------------------------------------------------------------+
| Revive Adserver                                                           |
| http://www.revive-adserver.com                                            |
|                                                                           |
| Copyright: See the COPYRIGHT.txt file.                                    |
| License: GPLv2 or later, see the LICENSE.txt file.                        |
+---------------------------------------------------------------------------+
*/

require_once __DIR__ . '/../../lib/RV/Security/Php2ShellVersionCheck.php';

use RV\Security\Php2ShellVersionCheck;

$version = PHP_VERSION;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--version=')) {
        $version = substr($arg, strlen('--version='));
    }
}

$result = Php2ShellVersionCheck::check($version);
fwrite($result['patched'] ? STDOUT : STDERR, $result['message'] . PHP_EOL);
exit($result['patched'] ? 0 : 1);
