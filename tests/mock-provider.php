<?php
header('Content-Type: application/json; charset=utf-8');
if (($_GET['ac'] ?? '') === 'detail' && isset($_GET['ids'])) {
    $ids = array_filter(array_map('trim', explode(',', (string)$_GET['ids'])));
    $rows = [];
    foreach ($ids as $id) {
        if ($id === '123') $rows[] = ['vod_id'=>123,'vod_name'=>'测试影片','vod_pic'=>'/upload/vod/poster.jpg','vod_douban_score'=>'8.1','vod_actor'=>'测试演员','vod_content'=>'搜索代理自动化测试数据','type_id'=>5];
        if ($id === '124') $rows[] = ['vod_id'=>124,'vod_name'=>'相关推荐测试影片','vod_pic'=>'/upload/vod/related-poster.jpg','vod_remarks'=>'更新至第8集','type_id'=>5];
    }
    echo json_encode(['code'=>1,'list'=>$rows], JSON_UNESCAPED_UNICODE);
    exit;
}
if (($_GET['ac'] ?? '') === 'list' && (string)($_GET['t'] ?? '') === '5') {
    echo json_encode(['code'=>1,'list'=>[
        ['vod_id'=>123,'vod_name'=>'当前影片','type_id'=>5],
        ['vod_id'=>124,'vod_name'=>'相关推荐测试影片','type_id'=>5]
    ]], JSON_UNESCAPED_UNICODE);
    exit;
}
if (($_GET['ac'] ?? '') !== 'detail' || !isset($_GET['wd']) || trim((string)$_GET['wd']) === '') {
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
        'vod_pic' => '/upload/vod/poster.jpg',
        'vod_douban_score' => '8.1',
        'vod_actor' => '测试演员',
        'vod_content' => '搜索代理自动化测试数据'
    ]]
], JSON_UNESCAPED_UNICODE);
