<?php
declare(strict_types=1);
require __DIR__.'/../admin/includes/file-store.php';
$bucket='test-'.bin2hex(random_bytes(8));
if (!yscat_store_rate_limit($bucket,'a',60,2)) exit(1);
if (!yscat_store_rate_limit($bucket,'a',60,2)) exit(2);
if (yscat_store_rate_limit($bucket,'a',60,2)) exit(3);
if (!yscat_store_rate_limit($bucket,'b',60,2)) exit(4);
yscat_store_update(static function (&$state) use ($bucket): void { $state['limits'][$bucket]['a']=[time()-61]; });
if (!yscat_store_rate_limit($bucket,'a',60,2)) exit(5);
yscat_store_update(static function (&$state) use ($bucket): void { unset($state['limits'][$bucket]); });
echo "Rate limit OK\n";
