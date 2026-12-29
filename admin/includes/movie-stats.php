<?php
declare(strict_types=1);

/** UTC calendar-day buckets: today and the preceding 14 days. */
function yscat_click_window(array $entry, int $now): array {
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

/** Suppress repeated clicks from the same hashed visitor on one movie for 60 seconds. */
function yscat_click_deduplicate(array &$state, string $id, string $visitor, int $now, int $seconds=60): bool {
    if ($seconds <= 0) return true;
    $items = isset($state['movie_click_dedupe']) && is_array($state['movie_click_dedupe']) ? $state['movie_click_dedupe'] : [];
    foreach ($items as $key => $expires) if (!is_int($expires) || $expires <= $now) unset($items[$key]);
    $key = hash('sha256', $visitor . ':' . $id);
    if (isset($items[$key])) { $state['movie_click_dedupe'] = $items; return false; }
    $items[$key] = $now + $seconds;
    if (count($items) > 10000) { asort($items); $items = array_slice($items, -8000, null, true); }
    $state['movie_click_dedupe'] = $items;
    return true;
}

/** Persistent editorial exclusions, keyed by upstream movie ID. */
function yscat_movie_exclusions(): array {
    $items = yscat_store_get('movie_exclusions', []);
    return is_array($items) ? $items : [];
}
