<?php
require __DIR__.'/includes/bootstrap.php';
requireAdmin();

$keywords=yscat_store_get('security_legacy_keywords',[]);
if(!is_array($keywords))$keywords=[];
$lines=[];
foreach($keywords as $word){
    if(!is_string($word))continue;
    $word=trim($word);
    if($word!=='')$lines[]=$word;
}
header('Content-Type: text/plain; charset=utf-8');
header('Content-Disposition: attachment; filename="yscat-legacy-keywords.txt"');
header('X-Content-Type-Options: nosniff');
echo implode("\n",$lines);
if($lines)echo "\n";
exit;
