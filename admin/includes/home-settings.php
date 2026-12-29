<?php
declare(strict_types=1);
function yscat_home_settings(): array {
    $saved = yscat_store_get('home', []);
    if (!is_array($saved)) $saved = [];
    return [
        'recommendEnabled'=>isset($saved['recommendEnabled']) ? (bool)$saved['recommendEnabled'] : true,
        'recommendCount'=>max(1, min(24, (int)($saved['recommendCount'] ?? 12))),
        'hotEnabled'=>isset($saved['hotEnabled']) ? (bool)$saved['hotEnabled'] : true,
        'hotCount'=>max(1, min(30, (int)($saved['hotCount'] ?? 10)))
    ];
}
