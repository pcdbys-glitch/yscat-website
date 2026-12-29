<?php
declare(strict_types=1);

/** UTC calendar-day buckets: today and the preceding 14 days. */
function yscat_click_window(array $entry, int $now): array {
    $today = (int)gmdate('Ymd', $now);
    $days = isset($entry['days']) && is_array($entry['days']) ? $entry['days'] : [];
    $count = 0;
    $last = 0;
    for ($i = 0; $i < 15; $i++) {
        $day = gmdate('Ymd', $now - $i * 86400);
        $bucket = $days[$day] ?? null;
        if (is_array($bucket)) {
            $count += max(0, (int)($bucket['count'] ?? 0));
            $last = max($last, (int)($bucket['last_at'] ?? 0));
        }
    }
    return ['count'=>$count, 'last_at'=>$last];
}

function yscat_click_record(array $entry, int $now): array {
    $days = isset($entry['days']) && is_array($entry['days']) ? $entry['days'] : [];
    $valid = [];
    for ($i = 0; $i < 15; $i++) $valid[gmdate('Ymd', $now - $i * 86400)] = true;
    $days = array_intersect_key($days, $valid);
    $day = gmdate('Ymd', $now);
    $bucket = $days[$day] ?? ['count'=>0, 'last_at'=>0];
    $days[$day] = ['count'=>(int)($bucket['count'] ?? 0) + 1, 'last_at'=>$now];
    $entry['days'] = $days;
    $entry['count'] = (int)($entry['count'] ?? 0) + 1;
    $entry['last_at'] = $now;
    return $entry;
}
