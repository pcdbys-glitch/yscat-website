<?php
declare(strict_types=1);
require __DIR__ . '/../admin/includes/file-store.php';

$status = yscat_store_status();
if (!is_array($status) || !array_key_exists('ok', $status) || !is_string($status['path'] ?? null)) {
    fwrite(STDERR, "Storage status must always return a diagnostic result.\n");
    exit(1);
}
if (!$status['ok']) {
    fwrite(STDERR, "Writable test storage expected in CI: " . ($status['message'] ?? 'unknown') . "\n");
    exit(2);
}
$sentinel = new stdClass();
if (yscat_store_get('__missing_storage_resilience_test__', $sentinel) !== $sentinel) {
    fwrite(STDERR, "Missing store keys must preserve the caller's fallback value.\n");
    exit(3);
}
echo "Storage resilience checks OK\n";
