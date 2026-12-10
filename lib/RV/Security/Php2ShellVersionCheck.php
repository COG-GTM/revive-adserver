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

namespace RV\Security;

/**
 * Verifies a PHP runtime version against PHP2Shell (CVE-2026-109618 / CVE-2026-109619).
 */
class Php2ShellVersionCheck
{
    /**
     * Minimum upstream PHP versions containing the PHP2Shell fix per supported minor branch.
     * PHP 8.1 and earlier are EOL and have no fixed upstream release.
     *
     * @var array<string, string>
     */
    public const MINIMUM_PATCHED_VERSIONS = [
        '8.2' => '8.2.35',
        '8.3' => '8.3.36',
        '8.4' => '8.4.27',
        '8.5' => '8.5.12',
    ];

    /**
     * Evaluates whether a PHP version string meets the PHP2Shell minimum patched release.
     * Fails closed on PHP < 8.2 or unparseable version strings.
     *
     * @return array{patched: bool, version: string, message: string}
     */
    public static function check(string $version): array
    {
        if (!preg_match('/^(\d+)\.(\d+)\.(\d+)(.*)$/', trim($version), $matches)) {
            return [
                'patched' => false,
                'version' => $version,
                'message' => sprintf(
                    'Unable to parse PHP version "%s" for PHP2Shell (CVE-2026-109618 / CVE-2026-109619) check.',
                    $version,
                ),
            ];
        }

        $major = (int) $matches[1];
        $minor = (int) $matches[2];
        $normalized = sprintf('%d.%d.%d', $major, $minor, (int) $matches[3]);
        $suffix = $matches[4];
        $isPrerelease = $suffix !== '' && preg_match('/^[-.]?(?:dev|alpha|beta|rc)\b|^[-.]?(?:dev|alpha|beta|rc)\d/i', $suffix) === 1;
        $branch = sprintf('%d.%d', $major, $minor);

        if ($major > 8 || ($major === 8 && $minor >= 6)) {
            return [
                'patched' => true,
                'version' => $normalized,
                'message' => sprintf('PHP %s is patched against PHP2Shell (CVE-2026-109618 / CVE-2026-109619).', $version),
            ];
        }

        if (!isset(self::MINIMUM_PATCHED_VERSIONS[$branch])) {
            return [
                'patched' => false,
                'version' => $normalized,
                'message' => sprintf(
                    'PHP %s is on an EOL/unsupported branch with no upstream PHP2Shell (CVE-2026-109618 / CVE-2026-109619) release; upgrade to >= 8.2.35 / 8.3.36 / 8.4.27 / 8.5.12.',
                    $version,
                ),
            ];
        }

        $required = self::MINIMUM_PATCHED_VERSIONS[$branch];
        $belowMinimum = version_compare($normalized, $required, '<')
            || ($isPrerelease && version_compare($normalized, $required, '=='));
        if ($belowMinimum) {
            return [
                'patched' => false,
                'version' => $normalized,
                'message' => sprintf(
                    'PHP %s is vulnerable to PHP2Shell (CVE-2026-109618 / CVE-2026-109619); branch %s requires >= %s.',
                    $version,
                    $branch,
                    $required,
                ),
            ];
        }

        return [
            'patched' => true,
            'version' => $normalized,
            'message' => sprintf(
                'PHP %s meets the PHP2Shell (CVE-2026-109618 / CVE-2026-109619) minimum patched release (%s >= %s).',
                $version,
                $normalized,
                $required,
            ),
        ];
    }
}
