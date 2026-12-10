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

use RV\Security\Php2ShellVersionCheck;

/**
 * Regression tests for PHP2Shell (CVE-2026-109618 / CVE-2026-109619) runtime checks.
 *
 * @package    Revive Adserver
 * @subpackage TestSuite
 */
class Test_RV_Security_Php2ShellVersionCheck extends UnitTestCase
{
    public function testRejectsVulnerableAndEolVersions(): void
    {
        $vulnerable = [
            '7.4.33',
            '8.0.30',
            '8.1.0',
            '8.1.33',
            '8.2.34',
            '8.2.35-beta1',
            '8.3.35',
            '8.3.36-RC1',
            '8.3.36-dev',
            '8.4.26',
            '8.5.11',
            '8.5.12-alpha1',
            'invalid',
            '',
        ];

        foreach ($vulnerable as $version) {
            $result = Php2ShellVersionCheck::check($version);
            $this->assertFalse($result['patched'], "Expected PHP {$version} to be rejected as vulnerable/unsupported");
        }
    }

    public function testAcceptsPatchedVersions(): void
    {
        $patched = [
            '8.2.35',
            '8.2.36',
            '8.3.36',
            '8.3.36-1ubuntu1',
            '8.4.27',
            '8.5.12',
            '8.6.0',
        ];

        foreach ($patched as $version) {
            $result = Php2ShellVersionCheck::check($version);
            $this->assertTrue($result['patched'], "Expected PHP {$version} to be accepted as patched");
        }
    }

    public function testCurrentRuntimeIsPatched(): void
    {
        $result = Php2ShellVersionCheck::check(PHP_VERSION);
        $this->assertTrue($result['patched'], $result['message']);
    }

    public function testWorkflowDropsEolPhp81AndRunsVersionGate(): void
    {
        $testWorkflow = file_get_contents(MAX_PATH . '/.github/workflows/test.yml');
        $this->assertNotEqual($testWorkflow, false);
        $this->assertFalse(
            str_contains($testWorkflow, '"8.1"'),
            'test.yml matrix must not include EOL PHP 8.1',
        );
        $setupPhpCount = substr_count($testWorkflow, 'shivammathur/setup-php@');
        $gateCount = substr_count($testWorkflow, 'scripts/security/check-php2shell.php');
        $this->assertTrue($setupPhpCount > 0, 'test.yml must configure PHP via setup-php');
        $this->assertEqual(
            $gateCount,
            $setupPhpCount,
            'Every setup-php job in test.yml must run scripts/security/check-php2shell.php',
        );
    }
}
