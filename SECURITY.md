# Security Policy


## Reporting a Vulnerability

For responsible disclosure of security concerns, see our program page at https://hackerone.com/revive_adserver

## PHP2Shell (CVE-2026-109618 / CVE-2026-109619)

PHP2Shell affects the PHP engine across all web-serving SAPIs (`mod_php`, PHP-FPM, `php-cgi`, FrankenPHP, LiteSpeed, and `php -S`). Because this repository does not bundle a PHP runtime, operators must patch the PHP runtime on every host serving Revive Adserver:

- **Minimum patched upstream PHP releases:** `8.2.35`, `8.3.36`, `8.4.27`, or `8.5.12` (or a vendor distro backport explicitly addressing both CVEs). PHP `8.1` and earlier are EOL and have no upstream fix.
- **Verification & rollout:** Verify the exact **web-serving SAPI** runtime on every serving host (not only CLI `php -v`, which can differ from Apache `mod_php` or PHP-FPM): check `php-fpm -v`, the loaded Apache `mod_php` module/package version (e.g. `apache2ctl -M` plus distro package changelog/version), or `phpversion()` from the serving SAPI. Confirm the installed release or vendor changelog includes both CVEs, then restart all PHP workers and web server processes so running workers load the patched binary.
- **Temporary mitigations (not a complete fix):** Until PHP is upgraded, set `session.upload_progress.enabled = 0` in `php.ini` or the FPM pool configuration (not via `ini_set()` or `.user.ini`), set `fatal_error_backtraces = 0` on PHP 8.5, tighten `post_max_size` and reverse-proxy body/field/header limits, and restart all PHP workers. Do **not** use `RLIMIT_AS` or `RLIMIT_DATA` as a mitigation.

