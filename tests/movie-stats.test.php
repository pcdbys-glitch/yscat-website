<?php
declare(strict_types=1);
require __DIR__.'/../admin/includes/movie-stats.php';
$now = gmmktime(12, 0, 0, 12, 29, 2026);
$entry = [];
$entry = yscat_click_record($entry, $now - 14 * 86400);
$entry = yscat_click_record($entry, $now);
$entry = yscat_click_record($entry, $now + 1);
if (yscat_click_window($entry, $now + 1)['count'] !== 3) exit(1);
if (yscat_click_window($entry, $now + 86400)['count'] !== 2) exit(2);
$legacy = ['count'=>900, 'last_at'=>$now];
if (yscat_click_window($legacy, $now)['count'] !== 0) exit(3);
if (yscat_click_record($legacy, $now)['count'] !== 901) exit(4);
echo "Movie click window OK\n";
