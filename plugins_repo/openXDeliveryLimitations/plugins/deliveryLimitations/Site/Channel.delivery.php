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

/**
 * @package    OpenXPlugin
 * @subpackage DeliveryLimitations
 */

if (!isset($GLOBALS['_MAX']['FILES']['/lib/max/Delivery/cache.php'])) {
    require_once(MAX_PATH . '/lib/max/Delivery/cache.php');
}

/**
 * Check to see if this impression contains the valid channel.
 *
 * @param string $limitation The channel limitation
 * @param string $op The operator (either '==' or '=~', or '!~')
 * @param array $aParams An array of additional parameters to be checked
 * @return boolean Whether this impression's channel passes this limitation's test.
 */
function MAX_checkSite_Channel($limitation, $op, $aParams = [])
{
    if (empty($limitation)) {
        return true;
    }
    if (!isset($GLOBALS['_MAX']['FILES']['aIncludedPlugins'])) {
        $GLOBALS['_MAX']['FILES']['aIncludedPlugins'] = [];
    }
    if (isset($GLOBALS['_MAX']['channel_results'][$limitation][$op])) {
        return $GLOBALS['_MAX']['channel_results'][$limitation][$op];
    }

    $aLimitations = MAX_cacheGetChannelLimitations($limitation);

    $aConf = $GLOBALS['_MAX']['CONF'];

    // Include required deliveryLimitation files...
    if (strlen($aLimitations['acl_plugins'])) {
        $acl_plugins = explode(',', $aLimitations['acl_plugins']);
        foreach ($acl_plugins as $acl_plugin) {
            [$extension, $package, $name] = explode(':', $acl_plugin);
            $pluginName = MAX_PATH . $aConf['pluginPaths']['plugins'] . "{$extension}/{$package}/{$name}.delivery.php";
            if (!isset($GLOBALS['_MAX']['FILES']['aIncludedPlugins'][$pluginName]) && file_exists($pluginName)) {
                require($pluginName);
                $GLOBALS['_MAX']['FILES']['aIncludedPlugins'][$pluginName] = true;
            }
        }
    }
    $result = true; // Set to true in case of error evaluating compiled limitation
    if (!empty($aLimitations['compiledlimitation'])) {
        $result = _MAX_evalSiteChannelCompiledLimitation($aLimitations['compiledlimitation']);
    }

    // Store the channel result for later use.
    $GLOBALS['_MAX']['channels'][$result][] = ['limitation' => $limitation, 'op' => $op];
    $GLOBALS['_MAX']['channel_results'][$limitation][$op] = $result;

    return $result;
}

if (!function_exists('_MAX_evalSiteChannelCompiledLimitation')) {
    /**
     * Safely evaluates a compiled delivery limitation expression without eval().
     *
     * Supports boolean literals (true/false), parentheses, negation (!),
     * logical operators (and, or, &&, ||), and MAX_check*() calls generated
     * by DeliveryLimitations::compileData(). Returns true on parse error.
     */
    function _MAX_evalSiteChannelCompiledLimitation(string $compiled): bool
    {
        $tokens = [];
        $len = strlen($compiled);
        $i = 0;

        while ($i < $len) {
            if (ctype_space($compiled[$i])) {
                $i++;
                continue;
            }
            $ch = $compiled[$i];
            if ($ch === '(' || $ch === ')' || $ch === ',' || $ch === '!') {
                $tokens[] = [$ch, $ch];
                $i++;
                continue;
            }
            if ($ch === '&' && $i + 1 < $len && $compiled[$i + 1] === '&') {
                $tokens[] = ['&&', '&&'];
                $i += 2;
                continue;
            }
            if ($ch === '|' && $i + 1 < $len && $compiled[$i + 1] === '|') {
                $tokens[] = ['||', '||'];
                $i += 2;
                continue;
            }
            if ($ch === "'") {
                $i++;
                $val = '';
                $closed = false;
                while ($i < $len) {
                    if ($compiled[$i] === '\\' && $i + 1 < $len && ($compiled[$i + 1] === "'" || $compiled[$i + 1] === '\\')) {
                        $val .= $compiled[$i + 1];
                        $i += 2;
                    } elseif ($compiled[$i] === "'") {
                        $i++;
                        $closed = true;
                        break;
                    } else {
                        $val .= $compiled[$i];
                        $i++;
                    }
                }
                if (!$closed) {
                    return true;
                }
                $tokens[] = ['STR', $val];
                continue;
            }
            if (preg_match('/\G[A-Za-z_]\w*/', $compiled, $m, 0, $i)) {
                $word = $m[0];
                $lower = strtolower($word);
                if ($lower === 'and' || $lower === 'or' || $lower === 'true' || $lower === 'false') {
                    $tokens[] = [$lower, $lower];
                } else {
                    $tokens[] = ['IDENT', $word];
                }
                $i += strlen($word);
                continue;
            }
            return true;
        }

        $pos = 0;
        $count = count($tokens);
        $error = false;

        $parsePrimary = null;
        $parseNot = null;
        $parseBinAnd = null;
        $parseBinOr = null;
        $parseWordAnd = null;
        $parseWordOr = null;

        $parsePrimary = static function () use (&$tokens, &$pos, $count, &$error, &$parseWordOr): bool {
            if ($error || $pos >= $count) {
                $error = true;
                return true;
            }
            [$type, $val] = $tokens[$pos];
            if ($type === '(') {
                $pos++;
                $res = $parseWordOr();
                if ($error || $pos >= $count || $tokens[$pos][0] !== ')') {
                    $error = true;
                    return true;
                }
                $pos++;
                return $res;
            }
            if ($type === 'true') {
                $pos++;
                return true;
            }
            if ($type === 'false') {
                $pos++;
                return false;
            }
            if ($type === 'IDENT' && str_starts_with($val, 'MAX_check')) {
                $fn = $val;
                $pos++;
                if ($pos >= $count || $tokens[$pos][0] !== '(') {
                    $error = true;
                    return true;
                }
                $pos++;
                $args = [];
                if ($pos < $count && $tokens[$pos][0] !== ')') {
                    while (true) {
                        if ($pos >= $count || $tokens[$pos][0] !== 'STR') {
                            $error = true;
                            return true;
                        }
                        $args[] = $tokens[$pos][1];
                        $pos++;
                        if ($pos < $count && $tokens[$pos][0] === ',') {
                            $pos++;
                            continue;
                        }
                        break;
                    }
                }
                if ($pos >= $count || $tokens[$pos][0] !== ')') {
                    $error = true;
                    return true;
                }
                $pos++;
                if (!function_exists($fn)) {
                    $error = true;
                    return true;
                }
                return (bool) $fn(...$args);
            }
            $error = true;
            return true;
        };

        $parseNot = static function () use (&$tokens, &$pos, $count, &$error, &$parseNot, &$parsePrimary): bool {
            if (!$error && $pos < $count && $tokens[$pos][0] === '!') {
                $pos++;
                return !$parseNot();
            }
            return $parsePrimary();
        };

        $parseBinAnd = static function () use (&$tokens, &$pos, $count, &$error, &$parseNot): bool {
            $left = $parseNot();
            while (!$error && $pos < $count && $tokens[$pos][0] === '&&') {
                $pos++;
                $right = $parseNot();
                $left = $left && $right;
            }
            return $left;
        };

        $parseBinOr = static function () use (&$tokens, &$pos, $count, &$error, &$parseBinAnd): bool {
            $left = $parseBinAnd();
            while (!$error && $pos < $count && $tokens[$pos][0] === '||') {
                $pos++;
                $right = $parseBinAnd();
                $left = $left || $right;
            }
            return $left;
        };

        $parseWordAnd = static function () use (&$tokens, &$pos, $count, &$error, &$parseBinOr): bool {
            $left = $parseBinOr();
            while (!$error && $pos < $count && $tokens[$pos][0] === 'and') {
                $pos++;
                $right = $parseBinOr();
                $left = $left && $right;
            }
            return $left;
        };

        $parseWordOr = static function () use (&$tokens, &$pos, $count, &$error, &$parseWordAnd): bool {
            $left = $parseWordAnd();
            while (!$error && $pos < $count && $tokens[$pos][0] === 'or') {
                $pos++;
                $right = $parseWordAnd();
                $left = $left || $right;
            }
            return $left;
        };

        $result = $parseWordOr();
        if ($error || $pos !== $count) {
            return true;
        }
        return $result;
    }
}
