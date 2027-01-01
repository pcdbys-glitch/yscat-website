<?php
declare(strict_types=1);

/**
 * Small, dependency-free persistent store.
 * Data is stored as a PHP return file so direct HTTP requests execute an empty
 * return instead of exposing credentials/settings. All mutations are serialized
 * with flock and committed using an atomic rename.
 */
function yscat_store_paths(): array {
    static $cachedPaths = null;
    if ($cachedPaths !== null) return $cachedPaths;
    $dir = dirname(__DIR__, 2) . '/storage/data';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('无法自动创建 storage/data。请在主机面板的文件管理中创建该目录，并将目录所有者设置为网站 PHP 运行用户。');
    }
    // Existing deployments may have extracted this directory with restrictive
    // permissions. Try a safe owner-only permission repair before failing.
    clearstatcache(true, $dir);
    if (!is_writable($dir)) {
        @chmod($dir, 0700);
        clearstatcache(true, $dir);
    }
    // Probe the real PHP-FPM write path; is_writable alone can be misleading.
    $probe = @tempnam($dir, '.write-check-');
    if ($probe === false || realpath(dirname($probe)) !== realpath($dir)) {
        if ($probe !== false) @unlink($probe);
        throw new RuntimeException('PHP 无法写入 storage/data。通常是目录所有者与 PHP 运行用户不一致，或主机权限/ACL 限制；请在宝塔文件管理中调整 storage 目录权限和所有者。');
    }
    @unlink($probe);
    $cachedPaths = [$dir . '/state.php', $dir . '/state.lock'];
    return $cachedPaths;
}
/** Report storage readiness without allowing a permission error to crash public pages. */
function yscat_store_status(): array {
    try {
        yscat_store_paths();
        return ['ok'=>true, 'path'=>dirname(__DIR__, 2) . '/storage/data', 'message'=>''];
    } catch (Throwable $e) {
        return ['ok'=>false, 'path'=>dirname(__DIR__, 2) . '/storage/data', 'message'=>$e->getMessage()];
    }
}
function yscat_store_read_unlocked(string $file): array {
    if (!is_file($file)) return [];
    $value = require $file;
    return is_array($value) ? $value : [];
}
function yscat_store_update(callable $callback) {
    [$file, $lockFile] = yscat_store_paths();
    $lock = @fopen($lockFile, 'c');
    if (!$lock) throw new RuntimeException('Cannot open storage lock');
    try {
        if (!flock($lock, LOCK_EX)) throw new RuntimeException('Cannot lock storage');
        $state = yscat_store_read_unlocked($file);
        $result = $callback($state);
        $source = "<?php\n// Private application state. Do not edit manually.\nreturn " . var_export($state, true) . ";\n";
        $tmp = dirname($file) . '/.state-' . bin2hex(random_bytes(6)) . '.tmp.php';
        if (file_put_contents($tmp, $source, LOCK_EX) === false) {
            @unlink($tmp);
            throw new RuntimeException('Cannot write storage');
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $file)) { @unlink($tmp); throw new RuntimeException('Cannot commit storage'); }
        @chmod($file, 0600);
        if (function_exists('opcache_invalidate')) @opcache_invalidate($file, true);
        flock($lock, LOCK_UN);
        return $result;
    } finally {
        fclose($lock);
    }
}
function yscat_store_get(string $key, $default = null) {
    try {
        [$file, $lockFile] = yscat_store_paths();
        $lock = @fopen($lockFile, 'c');
        if (!$lock) throw new RuntimeException('Cannot open storage lock');
    } catch (Throwable $e) {
        // Public read-only pages should still render with safe defaults when
        // optional persisted settings are temporarily unavailable.
        static $reported = false;
        if (!$reported) { error_log('yscat storage read unavailable: ' . $e->getMessage()); $reported = true; }
        return $default;
    }
    try {
        if (!flock($lock, LOCK_SH)) throw new RuntimeException('Cannot lock storage');
        $state = yscat_store_read_unlocked($file);
        return $state[$key] ?? $default;
    } finally { fclose($lock); }
}
function yscat_store_set(string $key, $value): void {
    yscat_store_update(static function (&$state) use ($key, $value): void { $state[$key] = $value; });
}
/** Administrative request limits; defaults apply to existing installations. */
function yscat_limit_defaults(): array {
    return [
        'api-login'=>['window'=>900,'maximum'=>5],
        'search'=>['window'=>60,'maximum'=>10],
        'detail'=>['window'=>60,'maximum'=>30],
        'movie-click'=>['window'=>60,'maximum'=>60],
        'recommend'=>['window'=>60,'maximum'=>60],
        'hot'=>['window'=>60,'maximum'=>60],
        'app-download'=>['window'=>60,'maximum'=>5],
        'dedupeSeconds'=>60
    ];
}
function yscat_limit_settings(): array {
    $defaults=yscat_limit_defaults();
    $saved=yscat_store_get('request_limits', []);
    if (!is_array($saved)) $saved=[];
    foreach ($defaults as $key=>$default) {
        if (is_array($default)) {
            $value=$saved[$key] ?? [];
            if (!is_array($value)) $value=[];
            foreach ($default as $field=>$fallback) {
                $n=filter_var($value[$field] ?? null,FILTER_VALIDATE_INT);
                $defaults[$key][$field]=$n!==false && $n!==null ? max(1,min(86400,$n)) : $fallback;
            }
        } else {
            $n=filter_var($saved[$key] ?? null,FILTER_VALIDATE_INT);
            $defaults[$key]=$n!==false && $n!==null ? max(0,min(86400,$n)) : $default;
        }
    }
    return $defaults;
}
function yscat_api_rate_limit(string $bucket, string $identity): bool {
    $settings=yscat_limit_settings();
    if (!isset($settings[$bucket]) || !is_array($settings[$bucket])) return true;
    return yscat_store_rate_limit($bucket,$identity,$settings[$bucket]['window'],$settings[$bucket]['maximum']);
}
function yscat_store_rate_limit(string $bucket, string $identity, int $window, int $maximum): bool {
    $now = time();
    return yscat_store_update(static function (&$state) use ($bucket, $identity, $window, $maximum, $now): bool {
        $items = $state['limits'][$bucket][$identity] ?? [];
        if (!is_array($items)) $items = [];
        $items = array_values(array_filter($items, static function ($t) use ($now, $window) { return is_int($t) && $t >= $now - $window; }));
        $allowed = count($items) < $maximum;
        if ($allowed) $items[] = $now;
        $state['limits'][$bucket][$identity] = $items;
        // Bound the number of retained identities to avoid unbounded growth.
        if (count($state['limits'][$bucket]) > 5000) $state['limits'][$bucket] = array_slice($state['limits'][$bucket], -4000, null, true);
        return $allowed;
    });
}
function yscat_store_consume_once(string $bucket, string $digest, int $ttl): bool {
    $now = time();
    return yscat_store_update(static function (&$state) use ($bucket, $digest, $ttl, $now): bool {
        $items = $state['once'][$bucket] ?? [];
        if (!is_array($items)) $items = [];
        foreach ($items as $key => $expires) if (!is_int($expires) || $expires < $now) unset($items[$key]);
        if (isset($items[$digest])) { $state['once'][$bucket] = $items; return false; }
        $items[$digest] = $now + $ttl;
        if (count($items) > 10000) $items = array_slice($items, -8000, null, true);
        $state['once'][$bucket] = $items;
        return true;
    });
}
function yscat_store_credentials(): ?array {
    $user = getenv('YSCAT_ADMIN_USER'); $hash = getenv('YSCAT_ADMIN_HASH');
    if (is_string($user) && $user !== '' && is_string($hash) && $hash !== '') return [$user, $hash];
    $value = yscat_store_get('admin_credentials');
    return is_array($value) && isset($value['username'], $value['hash']) ? [$value['username'], $value['hash']] : null;
}
function yscat_install_key(): string {
    $environmentKey = getenv('YSCAT_INSTALL_KEY');
    if (is_string($environmentKey) && strlen($environmentKey) >= 32 && strlen($environmentKey) <= 1024) return $environmentKey;
    $paths = yscat_store_paths();
    $keyFile = dirname($paths[0]) . '/install.key';
    if (!is_file($keyFile) || !is_readable($keyFile)) return '';
    $contents = @file_get_contents($keyFile, false, null, 0, 1025);
    if (!is_string($contents)) return '';
    $key = trim($contents);
    return strlen($key) >= 32 && strlen($key) <= 1024 ? $key : '';
}
function yscat_store_install(string $username, string $hash): bool {
    $installed = yscat_store_update(static function (&$state) use ($username, $hash): bool {
        if (!empty($state['admin_credentials']) || (getenv('YSCAT_ADMIN_USER') && getenv('YSCAT_ADMIN_HASH'))) return false;
        $state['admin_credentials'] = ['username'=>$username, 'hash'=>$hash, 'created_at'=>time()];
        return true;
    });
    if ($installed) {
        $paths = yscat_store_paths();
        @unlink(dirname($paths[0]) . '/install.key');
    }
    return $installed;
}

/** Normalize blocked search terms without storing user queries. */
function yscat_search_block_normalize(string $value): string {
    // Decode common transport/entity obfuscation a bounded number of times.
    for ($i = 0; $i < 2; $i++) {
        $decoded = rawurldecode($value);
        if ($decoded === $value) break;
        $value = $decoded;
    }
    $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    // Remove SQL-style block comments before whitespace/punctuation folding.
    // This catches common comment insertion without stripping ordinary punctuation.
    $value = preg_replace('~/\\*.*?\\*/~s', '', $value) ?? $value;
    if (function_exists('mb_convert_kana')) $value = mb_convert_kana($value, 'as', 'UTF-8');
    $value = mb_strtolower(strtr($value, ['．'=>'.','。'=>'.','｡'=>'.','：'=>':','／'=>'/','？'=>'?','＃'=>'#','＠'=>'@']), 'UTF-8');
    return preg_replace('/[\\s\\p{C}\\p{Z}]+/u', '', $value) ?? '';
}
/** Return the first matching rule, preserving the legacy custom-keyword behavior. */
function yscat_search_block_match_detail(string $query, array $settings): ?array {
    $normalized = yscat_search_block_normalize($query);
    if ($normalized === '') return null;

    // Legacy TXT keywords are now stored under the Security Center. Read the
    // former search setting as a compatibility fallback until every installation
    // has completed its one-time migration.
    $disabledCategories = yscat_store_get('security_disabled_categories', []);
    if (!is_array($disabledCategories)) $disabledCategories = [];
    if (!in_array('legacy', $disabledCategories, true)) {
        $legacyWords = yscat_store_get('security_legacy_keywords', []);
        if (!is_array($legacyWords)) $legacyWords = [];
        $legacyWords = array_merge($legacyWords, is_array($settings['blockedKeywords'] ?? null) ? $settings['blockedKeywords'] : []);
        $seenLegacy = [];
        foreach ($legacyWords as $word) {
            if (!is_string($word)) continue;
            $term = yscat_search_block_normalize($word);
            if ($term === '' || isset($seenLegacy[$term])) continue;
            $seenLegacy[$term] = true;
            if (mb_strpos($normalized, $term, 0, 'UTF-8') !== false) {
                return ['source'=>'legacy','term'=>$term,'category'=>'legacy','severity'=>'high','mode'=>'contains'];
            }
        }
    }

    // Bundled rules are read once per PHP worker. The JSON file is data-only;
    // invalid or missing files fail closed only for this optional rule source.
    static $rules = null;
    if ($rules === null) {
        $rules = [];
        $path = dirname(__DIR__, 2) . '/security/keyword-rules.json';
        if (is_file($path) && is_readable($path)) {
            $raw = @file_get_contents($path);
            $payload = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($payload) && is_array($payload['rules'] ?? null)) {
                foreach ($payload['rules'] as $rule) {
                    if (!is_array($rule) || empty($rule['enabled']) || !is_string($rule['term'] ?? null)) continue;
                    $term = yscat_search_block_normalize($rule['term']);
                    if (mb_strlen($term, 'UTF-8') < 3) continue;
                    $mode = ($rule['mode'] ?? 'contains') === 'exact' ? 'exact' : 'contains';
                    $rules[] = [
                        'term'=>$term,
                        'category'=>is_string($rule['category'] ?? null) ? $rule['category'] : 'other',
                        'label'=>is_string($rule['label'] ?? null) ? $rule['label'] : '其他',
                        'severity'=>in_array(($rule['severity'] ?? ''), ['low','medium','high','critical'], true) ? $rule['severity'] : 'medium',
                        'mode'=>$mode
                    ];
                }
            }
        }
    }
    $disabledCategories = yscat_store_get('security_disabled_categories', []);
    if (!is_array($disabledCategories)) $disabledCategories = [];
    // Exact-query allowlisting is limited to low/medium rules. Legacy keywords
    // and high/critical matches are never bypassed by this list.
    $allowlist = yscat_store_get('security_search_allowlist', []);
    if (!is_array($allowlist)) $allowlist = [];
    $allowlistSet = [];
    foreach ($allowlist as $allowedTerm) {
        if (!is_string($allowedTerm)) continue;
        $allowedNormalized = yscat_search_block_normalize($allowedTerm);
        if ($allowedNormalized !== '') $allowlistSet[$allowedNormalized] = true;
    }
    $allowlisted = isset($allowlistSet[$normalized]);
    foreach ($rules as $rule) {
        if (in_array($rule['category'], $disabledCategories, true)) continue;
        $matched = $rule['mode'] === 'exact'
            ? hash_equals($rule['term'], $normalized)
            : mb_strpos($normalized, $rule['term'], 0, 'UTF-8') !== false;
        if ($matched) {
            if ($allowlisted && !in_array($rule['severity'], ['high','critical'], true)) continue;
            return ['source'=>'builtin','term'=>$rule['term'],'category'=>$rule['category'],'label'=>$rule['label'],'severity'=>$rule['severity'],'mode'=>$rule['mode']];
        }
    }

    // Administrator-managed structured rules are stored separately from the
    // legacy TXT keyword list and survive bundled rule-library upgrades.
    $customRules = yscat_store_get('security_custom_rules', []);
    if (is_array($customRules)) {
        foreach ($customRules as $rule) {
            if (!is_array($rule) || empty($rule['enabled']) || !is_string($rule['term'] ?? null)) continue;
            if (in_array((string)($rule['category'] ?? 'custom'), $disabledCategories, true)) continue;
            $term = yscat_search_block_normalize($rule['term']);
            if ($term === '' || mb_strlen($term, 'UTF-8') < 3) continue;
            $mode = ($rule['mode'] ?? 'contains') === 'exact' ? 'exact' : 'contains';
            $matched = $mode === 'exact'
                ? hash_equals($term, $normalized)
                : mb_strpos($normalized, $term, 0, 'UTF-8') !== false;
            if ($matched) {
                $severity = in_array(($rule['severity'] ?? ''), ['low','medium','high','critical'], true) ? $rule['severity'] : 'medium';
                if ($allowlisted && !in_array($severity, ['high','critical'], true)) continue;
                return [
                    'source'=>'custom_rule',
                    'term'=>$term,
                    'category'=>is_string($rule['category'] ?? null) ? $rule['category'] : 'custom',
                    'label'=>is_string($rule['label'] ?? null) ? $rule['label'] : '管理员自定义',
                    'severity'=>$severity,
                    'mode'=>$mode
                ];
            }
        }
    }
    return null;
}

function yscat_search_block_match(string $query, array $settings): bool {
    if (yscat_search_block_match_detail($query, $settings) !== null) return true;
    $normalized = yscat_search_block_normalize($query);
    if (!empty($settings['blockDomains'])) {
        return preg_match('/(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.)+(?:xn--[a-z0-9-]{2,59}|[a-z]{2,63})(?![a-z0-9-])/iu', $normalized) === 1
            || preg_match('/(?<![0-9])(?:[0-9]{1,3}\\.){3}[0-9]{1,3}(?![0-9])/u', $normalized) === 1;
    }
    return false;
}
