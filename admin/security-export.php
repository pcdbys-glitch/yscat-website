<?php
require __DIR__.'/includes/bootstrap.php';
requireAdmin();

$rules=yscat_store_get('security_custom_rules',[]);
if(!is_array($rules))$rules=[];
$disabled=yscat_store_get('security_disabled_categories',[]);
if(!is_array($disabled))$disabled=[];
$allowlist=yscat_store_get('security_search_allowlist',[]);
if(!is_array($allowlist))$allowlist=[];
$allowlist=array_values(array_filter($allowlist,'is_string'));
$export=[];
foreach($rules as $rule){
    if(!is_array($rule))continue;
    $export[]=[
        'term'=>(string)($rule['term']??''),
        'category'=>(string)($rule['category']??'other'),
        'severity'=>(string)($rule['severity']??'medium'),
        'mode'=>(string)($rule['mode']??'contains'),
        'enabled'=>!empty($rule['enabled'])
    ];
}
$payload=[
    'format'=>'yscat-security-rules',
    'version'=>1,
    'exported_at'=>gmdate('c'),
    'disabled_categories'=>array_values(array_filter($disabled,'is_string')),
    'allowlist'=>$allowlist,
    'rules'=>$export
];
header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="yscat-security-rules.json"');
header('X-Content-Type-Options: nosniff');
echo json_encode($payload,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
exit;
