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
$defaults=yscat_limit_defaults();
if ($defaults['search']['maximum']!==10 || $defaults['dedupeSeconds']!==60) exit(6);
yscat_store_set('request_limits',['search'=>['window'=>120,'maximum'=>2],'dedupeSeconds'=>0]);
$config=yscat_limit_settings();
if ($config['search']['window']!==120 || $config['search']['maximum']!==2 || $config['dedupeSeconds']!==0 || $config['detail']['maximum']!==30) exit(7);
yscat_store_update(static function (&$state): void { unset($state['request_limits']); });
echo "Rate limit OK\n";
