<?php
require __DIR__ . '/../api/poster-url.php';
$base = 'https://ysmao.cc/api.php/provide/vod/';
$cases = [
    '/upload/vod/a.jpg' => 'https://ysmao.cc/upload/vod/a.jpg',
    'upload/vod/a.jpg' => 'https://ysmao.cc/upload/vod/a.jpg',
    '//cdn.example.com/a.jpg' => 'https://cdn.example.com/a.jpg',
    'http://ysmao.cc/upload/a.jpg' => 'https://ysmao.cc/upload/a.jpg',
    'https://cdn.example.com/a.jpg' => 'https://cdn.example.com/a.jpg',
    '' => '',
    'javascript:alert(1)' => '',
    'https://user:pass@example.com/a.jpg' => '',
];
foreach ($cases as $input => $expected) {
    if (yscat_poster_url($input, $base) !== $expected) {
        throw new RuntimeException('Poster URL mismatch for ' . $input);
    }
}
echo "Poster URL tests passed.\n";
