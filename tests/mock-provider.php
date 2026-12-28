<?php
header('Content-Type: application/json; charset=utf-8');
if (($_GET['ac'] ?? '') === 'detail' && (string)($_GET['ids'] ?? '') === '123') {
    echo json_encode(['code'=>1,'list'=>[['vod_id'=>123,'vod_name'=>'测试影片','vod_pic'=>'https://example.test/poster.jpg','vod_douban_score'=>'8.1','vod_actor'=>'测试演员','vod_content'=>'搜索代理自动化测试数据']]], JSON_UNESCAPED_UNICODE);
    exit;
}
if (($_GET['ac'] ?? '') !== 'list' || !isset($_GET['wd']) || trim((string)$_GET['wd']) === '') {
    http_response_code(400);
    echo json_encode(['code'=>0,'msg'=>'invalid query','list'=>[]]);
    exit;
}
echo json_encode([
    'code' => 1,
    'msg' => 'ok',
    'page' => 1,
    'pagecount' => 1,
    'limit' => 30,
    'total' => 1,
    'list' => [[
        'vod_id' => 123,
        'vod_name' => '测试影片',
        'vod_pic' => 'https://example.test/poster.jpg',
        'vod_douban_score' => '8.1',
        'vod_actor' => '测试演员',
        'vod_content' => '搜索代理自动化测试数据'
    ]]
], JSON_UNESCAPED_UNICODE);
