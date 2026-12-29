<?php
declare(strict_types=1);
require_once __DIR__.'/file-store.php';

/** Fetch exactly one bounded page; never follow redirects. */
function yscat_sync_fetch(string $endpoint, int $page): array {
    $url = filter_var($endpoint, FILTER_VALIDATE_URL);
    if (!$url || parse_url($url, PHP_URL_SCHEME) !== 'https' || !parse_url($url, PHP_URL_HOST)
        || parse_url($url, PHP_URL_USER) || parse_url($url, PHP_URL_PASS)
        || parse_url($url, PHP_URL_QUERY) || parse_url($url, PHP_URL_FRAGMENT)) {
        throw new RuntimeException('内容接口必须是已配置的 HTTPS 地址，不能包含查询参数。');
    }
    $context = stream_context_create(['http'=>[
        'timeout'=>8,'follow_location'=>0,'ignore_errors'=>true,
        'header'=>"Accept: application/json\r\nConnection: close\r\n"
    ]]);
    $body = @file_get_contents($endpoint.'?'.http_build_query(['ac'=>'detail','pg'=>$page,'pagesize'=>30]),false,$context,0,1048577);
    if ($body === false || strlen($body)>1048576 || !preg_match('/^HTTP\/\S+ 200\b/',$http_response_header[0]??'')) throw new RuntimeException('内容接口连接失败或响应异常。');
    $data = json_decode($body,true);
    if (!is_array($data) || !isset($data['list']) || !is_array($data['list']) || count($data['list'])>30) throw new RuntimeException('内容接口返回结构无效。');
    $pages = filter_var($data['pagecount'] ?? null,FILTER_VALIDATE_INT);
    return ['list'=>$data['list'],'pages'=>$pages !== false && $pages !== null ? max(0,(int)$pages) : null];
}

function yscat_sync_import(array $list, int $page, ?int $pages): array {
    return yscat_store_update(static function (&$state) use ($list,$page,$pages): array {
        $catalog = is_array($state['movie_catalog'] ?? null) ? $state['movie_catalog'] : [];
        $excluded = is_array($state['movie_exclusions'] ?? null) ? $state['movie_exclusions'] : [];
        $added=0; $updated=0; $skipped=0;
        $clean=static function ($v,$limit): string { return is_string($v) ? mb_substr(trim(strip_tags($v)),0,$limit,'UTF-8') : ''; };
        foreach ($list as $vod) {
            if (!is_array($vod) || (!is_int($vod['vod_id'] ?? null) && !is_string($vod['vod_id'] ?? null))) { $skipped++; continue; }
            $id=(string)$vod['vod_id'];
            $title=$clean($vod['vod_name'] ?? '',200);
            if (!preg_match('/^[1-9][0-9]{0,15}$/D',$id) || $title==='' || isset($excluded[$id])) { $skipped++; continue; }
            $item=['id'=>$id,'title'=>$title];
            foreach (['vod_pic'=>['pic',2048],'vod_actor'=>['cast',500],'vod_content'=>['desc',3000]] as $source=>$field) {
                if (isset($vod[$source])) {
                    $value=$clean($vod[$source],$field[1]);
                    if ($field[0]==='pic' && (!filter_var($value,FILTER_VALIDATE_URL) || !in_array(parse_url($value,PHP_URL_SCHEME),['http','https'],true))) $value='';
                    if ($value!=='') $item[$field[0]]=$value;
                }
            }
            $score=$clean($vod['vod_douban_score'] ?? $vod['vod_score'] ?? '',20);
            if ($score!=='') $item['rate']=$score;
            if (isset($catalog[$id]) && is_array($catalog[$id])) { $catalog[$id]=array_merge($catalog[$id],$item); $updated++; }
            else { $catalog[$id]=$item; $added++; }
        }
        if (count($catalog)>5000) $catalog=array_slice($catalog,-4000,null,true);
        $state['movie_catalog']=$catalog;
        $state['movie_sync']=['page'=>$page,'pages'=>$pages,'added'=>$added,'updated'=>$updated,'skipped'=>$skipped,'at'=>time()];
        return $state['movie_sync'];
    });
}
