<?php
require __DIR__.'/includes/bootstrap.php';
requireAdmin();
$categories=['adult'=>'色情及非法成人引流','gambling'=>'赌博博彩','fraud'=>'诈骗及洗钱','drugs'=>'毒品及违禁交易','finance'=>'非法金融','spam'=>'垃圾广告引流','seo'=>'SEO作弊及站群','abuse'=>'恶意刷词与接口滥用','piracy'=>'影视资源非法交易','injection'=>'网络攻击特征','bot'=>'自动化滥用','other'=>'其他违法交易'];
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
 checkCsrf();
 $action=is_string($_POST['action']??null)?$_POST['action']:'';
 $rules=yscat_store_get('security_custom_rules',[]); if(!is_array($rules))$rules=[];
 if($action==='addRule'){
  $term=is_string($_POST['term']??null)?trim($_POST['term']):'';
  $cat=is_string($_POST['category']??null)?$_POST['category']:'other';
  $severity=is_string($_POST['severity']??null)?$_POST['severity']:'medium';
  $mode=is_string($_POST['mode']??null)?$_POST['mode']:'contains';
  $normalized=yscat_search_block_normalize($term);
  if(mb_strlen($term,'UTF-8')<3||mb_strlen($term,'UTF-8')>80)$error='关键词长度必须为 3 至 80 个字符。';
  elseif(!isset($categories[$cat])||!in_array($severity,['low','medium','high','critical'],true)||!in_array($mode,['contains','exact'],true))$error='规则参数无效。';
  elseif(count($rules)>=2000)$error='自定义规则最多 2000 条。';
  else{
   foreach($rules as $r)if(is_array($r)&&yscat_search_block_normalize((string)($r['term']??''))===$normalized){$error='这条规则已经存在。';break;}
   if($error===''){
    $id=bin2hex(random_bytes(8));
    $rules[$id]=['id'=>$id,'term'=>$term,'category'=>$cat,'label'=>$categories[$cat],'severity'=>$severity,'mode'=>$mode,'enabled'=>true,'created_at'=>time()];
    yscat_store_set('security_custom_rules',$rules);go('security.php?saved=1');
   }
  }
 }elseif($action==='toggleRule'||$action==='deleteRule'){
  $id=is_string($_POST['id']??null)?$_POST['id']:'';
  if(!isset($rules[$id]))$error='找不到规则。';
  elseif($action==='deleteRule'){unset($rules[$id]);yscat_store_set('security_custom_rules',$rules);go('security.php?deleted=1');}
  else{$rules[$id]['enabled']=empty($rules[$id]['enabled']);yscat_store_set('security_custom_rules',$rules);go('security.php?changed=1');}
 }elseif($action==='importRules'){
  $json=is_string($_POST['rules_json']??null)?trim($_POST['rules_json']):'';
  if($json===''||strlen($json)>524288)$error='导入内容为空或超过 512 KB。';
  else{
   $payload=json_decode($json,true);
   $incoming=is_array($payload)&&is_array($payload['rules']??null)?$payload['rules']:null;
   if(!is_array($payload)||((isset($payload['format'])&&$payload['format']!=='yscat-security-rules')||(isset($payload['version'])&&(int)$payload['version']!==1)))$error='不支持的规则文件格式或版本。';
   elseif(array_key_exists('disabled_categories',$payload)&&!is_array($payload['disabled_categories']))$error='分类启停配置格式无效。';
   elseif(array_key_exists('allowlist',$payload)&&!is_array($payload['allowlist']))$error='误判白名单格式无效。';
   elseif(count($payload['allowlist']??[])>200)$error='误判白名单最多导入 200 条。';
   elseif(!is_array($incoming))$error='JSON 格式无效，需要包含 rules 数组。';
   elseif(count($incoming)>500)$error='单次最多导入 500 条规则。';
   else{
    $seen=[];
    foreach($rules as $existing)if(is_array($existing))$seen[yscat_search_block_normalize((string)($existing['term']??''))]=true;
    $added=0;$invalid=0;
    foreach($incoming as $item){
     if(!is_array($item)){$invalid++;continue;}
     $term=is_string($item['term']??null)?trim($item['term']):'';
     $cat=is_string($item['category']??null)?$item['category']:'other';
     $severity=is_string($item['severity']??null)?$item['severity']:'medium';
     $mode=is_string($item['mode']??null)?$item['mode']:'contains';
     $normalized=yscat_search_block_normalize($term);
     if(mb_strlen($term,'UTF-8')<3||mb_strlen($term,'UTF-8')>80||!isset($categories[$cat])||!in_array($severity,['low','medium','high','critical'],true)||!in_array($mode,['contains','exact'],true)||$normalized===''||(array_key_exists('enabled',$item)&&!is_bool($item['enabled']))){$invalid++;continue;}
     if(isset($seen[$normalized]))continue;
     if(count($rules)>=2000){$invalid++;continue;}
     $id=bin2hex(random_bytes(8));
     $rules[$id]=['id'=>$id,'term'=>$term,'category'=>$cat,'label'=>$categories[$cat],'severity'=>$severity,'mode'=>$mode,'enabled'=>array_key_exists('enabled',$item)?$item['enabled']:true,'created_at'=>time()];
     $seen[$normalized]=true;$added++;
    }
    if($added>0)yscat_store_set('security_custom_rules',$rules);
    $incomingDisabled=is_array($payload['disabled_categories']??null)?$payload['disabled_categories']:[];
    $validDisabled=array_values(array_unique(array_filter($incomingDisabled,static function($category)use($categories){return is_string($category)&&isset($categories[$category]);})));
    if(array_key_exists('disabled_categories',$payload))yscat_store_set('security_disabled_categories',$validDisabled);
    if(array_key_exists('allowlist',$payload)){
     $cleanAllowlist=[];$allowSeen=[];
     foreach($payload['allowlist'] as $allowedTerm){
      if(!is_string($allowedTerm)){$invalid++;continue;}
      $allowedTerm=trim($allowedTerm);$normalizedAllowed=yscat_search_block_normalize($allowedTerm);
      if(mb_strlen($allowedTerm,'UTF-8')<3||mb_strlen($allowedTerm,'UTF-8')>80||$normalizedAllowed===''){$invalid++;continue;}
      if(isset($allowSeen[$normalizedAllowed]))continue;
      $allowSeen[$normalizedAllowed]=true;$cleanAllowlist[]=$allowedTerm;
     }
     yscat_store_set('security_search_allowlist',$cleanAllowlist);
    }
    go('security.php?imported='.$added.'&invalid='.$invalid);
   }
  }
 }elseif($action==='addAllowlist'){
  $term=is_string($_POST['allow_term']??null)?trim($_POST['allow_term']):'';
  $normalized=yscat_search_block_normalize($term);
  $allowlist=yscat_store_get('security_search_allowlist',[]);
  if(!is_array($allowlist))$allowlist=[];
  if(mb_strlen($term,'UTF-8')<3||mb_strlen($term,'UTF-8')>80||$normalized==='')$error='白名单词长度必须为 3 至 80 个有效字符。';
  elseif(count($allowlist)>=200)$error='误判白名单最多 200 条。';
  else{
   foreach($allowlist as $existing)if(is_string($existing)&&yscat_search_block_normalize($existing)===$normalized){$error='这条白名单词已经存在。';break;}
   if($error===''){$allowlist[]=$term;yscat_store_set('security_search_allowlist',array_values($allowlist));go('security.php?allowSaved=1');}
  }
 }elseif($action==='deleteAllowlist'){
  $term=is_string($_POST['allow_term']??null)?$_POST['allow_term']:'';
  $allowlist=yscat_store_get('security_search_allowlist',[]);
  if(!is_array($allowlist))$allowlist=[];
  $allowlist=array_values(array_filter($allowlist,static function($existing)use($term){return !is_string($existing)||$existing!==$term;}));
  yscat_store_set('security_search_allowlist',$allowlist);
  go('security.php?allowDeleted=1');
 }elseif($action==='toggleCategory'){
  $category=is_string($_POST['category']??null)?$_POST['category']:'';
  if(!isset($categories[$category]))$error='规则分类无效。';
  else{
   $disabled=yscat_store_get('security_disabled_categories',[]);
   if(!is_array($disabled))$disabled=[];
   if(in_array($category,$disabled,true))$disabled=array_values(array_diff($disabled,[$category]));
   else $disabled[]=$category;
   yscat_store_set('security_disabled_categories',$disabled);
   go('security.php?categoryChanged=1');
  }
 }elseif($action==='clearLogs'){
  yscat_store_update(static function(&$state):void{$state['security_block_logs']=[];$state['security_block_stats']=['total'=>0,'categories'=>[],'updated_at'=>time()];});
  go('security.php?cleared=1');
 }else $error='未知操作。';
}
$stats=yscat_store_get('security_block_stats',[]);if(!is_array($stats))$stats=[];
$logs=yscat_store_get('security_block_logs',[]);if(!is_array($logs))$logs=[];
$legacy=yscat_store_get('search',[]);if(!is_array($legacy))$legacy=[];
$custom=yscat_store_get('security_custom_rules',[]);if(!is_array($custom))$custom=[];
$disabledCategories=yscat_store_get('security_disabled_categories',[]);if(!is_array($disabledCategories))$disabledCategories=[];
$allowlist=yscat_store_get('security_search_allowlist',[]);if(!is_array($allowlist))$allowlist=[];
$path=dirname(__DIR__).'/security/keyword-rules.json';
$data=is_file($path)?json_decode((string)file_get_contents($path),true):[];
$builtin=is_array($data['rules']??null)?$data['rules']:[];
$ipRisk=[];
foreach($logs as $entry){
 if(!is_array($entry))continue;
 $hash=(string)($entry['ip_hash']??'');
 if($hash==='')continue;
 if(!isset($ipRisk[$hash]))$ipRisk[$hash]=['count'=>0,'last'=>(int)($entry['time']??0)];
 $ipRisk[$hash]['count']++;
 $ipRisk[$hash]['last']=max($ipRisk[$hash]['last'],(int)($entry['time']??0));
}
uasort($ipRisk,static function($a,$b){return $b['count']<=>$a['count'];});
$ipRisk=array_slice($ipRisk,0,20,true);
$logs=array_slice(array_reverse($logs),0,100);
layout('安全中心',function()use($stats,$logs,$legacy,$custom,$builtin,$categories,$disabledCategories,$allowlist,$ipRisk,$error){
 $enabled=count(array_filter($builtin,static function($r)use($disabledCategories){return is_array($r)&&!empty($r['enabled'])&&!in_array((string)($r['category']??''),$disabledCategories,true); }));
 $enabledCustom=count(array_filter($custom,static function($r)use($disabledCategories){return is_array($r)&&!empty($r['enabled'])&&!in_array((string)($r['category']??'custom'),$disabledCategories,true);}));
 $legacyKeywords=is_array($legacy['blockedKeywords']??null)?$legacy['blockedKeywords']:[];
 notice($error);
 if(isset($_GET['saved']))echo '<p>规则已添加。</p>';
 if(isset($_GET['deleted']))echo '<p>规则已删除。</p>';
 if(isset($_GET['changed']))echo '<p>规则状态已更新。</p>';
 if(isset($_GET['cleared']))echo '<p>拦截日志已清空。</p>';
 if(isset($_GET['categoryChanged']))echo '<p>分类状态已更新。</p>';
 if(isset($_GET['allowSaved']))echo '<p>误判白名单已添加。</p>';
 if(isset($_GET['allowDeleted']))echo '<p>误判白名单已删除。</p>';
 if(isset($_GET['imported']))echo '<p>导入完成：新增 '.number_format((int)$_GET['imported']).' 条，跳过或无效 '.number_format((int)($_GET['invalid']??0)).' 条。</p>';
 echo '<p class="admin-intro">默认规则随网站更新；管理员自定义规则保存在网站数据中，不会被更新包覆盖。</p>';
 echo '<nav class="admin-section-nav" aria-label="安全中心内容导航"><a href="#security-categories">分类开关</a><a href="#security-add-rule">添加规则</a><a href="#security-import">导入 / 导出</a><a href="#security-manage">规则管理</a><a href="#security-allowlist">误判白名单</a><a href="#security-category-stats">命中统计</a><a href="#security-ip-stats">IP 摘要</a><a href="#security-logs">拦截日志</a></nav>';
 echo '<div class="admin-grid"><div class="admin-stat"><span>默认规则</span><strong>'.number_format($enabled).'</strong></div><div class="admin-stat"><span>旧版自定义词</span><strong>'.number_format(count($legacyKeywords)).'</strong></div><div class="admin-stat"><span>启用自定义规则</span><strong>'.number_format($enabledCustom).' / '.number_format(count($custom)).'</strong></div><div class="admin-stat"><span>累计拦截</span><strong>'.number_format((int)($stats['total']??0)).'</strong></div></div>';
 echo '<div class="admin-section-title" id="security-categories">分类规则开关</div><p class="admin-hint">此处控制内置规则和结构化自定义规则；旧版 TXT 关键词仍由「搜索服务」单独管理，不受这些分类开关影响。</p>';
 foreach($categories as $key=>$label){
  $on=!in_array($key,$disabledCategories,true);
  echo '<div class="admin-row"><strong>'.esc($label).'</strong><form method="post" style="display:inline">';
  hiddenToken();
  echo '<input type="hidden" name="action" value="toggleCategory"><input type="hidden" name="category" value="'.esc($key).'"><button class="admin-btn" type="submit">'.($on?'已启用 · 点击停用':'已停用 · 点击启用').'</button></form></div>';
 }
 echo '<div class="admin-section-title" id="security-add-rule">添加自定义规则</div><form method="post" class="admin-form admin-form--panel">';hiddenToken();echo '<input type="hidden" name="action" value="addRule">';
 field('term','关键词或短语','','text',true);
 echo '<label class="admin-field">分类<select name="category">';foreach($categories as $k=>$v)echo '<option value="'.esc($k).'">'.esc($v).'</option>';echo '</select></label>';
 echo '<label class="admin-field">风险等级<select name="severity"><option value="low">低</option><option value="medium" selected>中</option><option value="high">高</option><option value="critical">严重</option></select></label>';
 echo '<label class="admin-field">匹配方式<select name="mode"><option value="contains">包含匹配</option><option value="exact">完整匹配</option></select></label>';button('添加规则');echo '</form>';
 echo '<div class="admin-section-title" id="security-import">批量导入 / 导出</div>';
 echo '<p class="admin-hint">导入 JSON 使用本页面导出的格式；重复关键词自动跳过。单次最多 500 条，最多保存 2000 条自定义规则。</p>';
 echo '<form method="post" class="admin-form admin-form--panel">';hiddenToken();echo '<input type="hidden" name="action" value="importRules"><label class="admin-field">规则 JSON<textarea name="rules_json" rows="8" maxlength="524288" placeholder="{ &quot;rules&quot;: [ ... ] }"></textarea></label><button class="admin-btn" type="submit">导入规则 JSON</button></form>';
 echo '<p><a class="admin-btn" href="security-export.php">导出全部自定义规则 JSON</a></p>';
 echo '<div class="admin-section-title" id="security-manage">自定义规则管理</div>';
 if(!$custom)echo '<p class="admin-hint">尚未添加结构化规则。旧版 TXT 导入关键词仍在「搜索服务」中管理。</p>';
 else{echo '<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>关键词</th><th>分类</th><th>风险</th><th>匹配</th><th>状态</th><th>操作</th></tr></thead><tbody>';
 foreach($custom as $id=>$r){if(!is_array($r))continue;$on=!empty($r['enabled']);echo '<tr><td>'.esc((string)($r['term']??'')).'</td><td>'.esc($categories[$r['category']??'other']??'其他').'</td><td>'.esc((string)($r['severity']??'medium')).'</td><td>'.(($r['mode']??'contains')==='exact'?'完整':'包含').'</td><td>'.($on?'启用':'停用').'</td><td>';
 echo '<form method="post" class="admin-table-action-form">';hiddenToken();echo '<input type="hidden" name="id" value="'.esc((string)$id).'"><input type="hidden" name="action" value="toggleRule"><button class="admin-btn" type="submit">'.($on?'停用':'启用').'</button></form> ';
 echo '<form method="post" class="admin-table-action-form">';hiddenToken();echo '<input type="hidden" name="id" value="'.esc((string)$id).'"><input type="hidden" name="action" value="deleteRule"><button class="admin-btn" type="submit">删除</button></form></td></tr>';}
 echo '</tbody></table></div>';}
 echo '<div class="admin-section-title" id="security-allowlist">误判白名单（精确搜索词）</div>';
 echo '<p class="admin-hint">仅对完整搜索词生效，只能放行低/中风险规则；高危规则和旧版 TXT 关键词仍会拦截。最多 200 条。</p>';
 echo '<form method="post" class="admin-form admin-form--panel">';hiddenToken();echo '<input type="hidden" name="action" value="addAllowlist">';field('allow_term','需要精确放行的完整搜索词','','text',true);button('添加白名单');echo '</form>';
 if(!$allowlist)echo '<p class="admin-hint">尚无误判白名单。</p>';
 else{echo '<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>完整搜索词</th><th>操作</th></tr></thead><tbody>';
 foreach($allowlist as $allowedTerm){if(!is_string($allowedTerm))continue;echo '<tr><td>'.esc($allowedTerm).'</td><td><form method="post" class="admin-table-action-form">';hiddenToken();echo '<input type="hidden" name="action" value="deleteAllowlist"><input type="hidden" name="allow_term" value="'.esc($allowedTerm).'"><button class="admin-btn" type="submit">删除</button></form></td></tr>';}
 echo '</tbody></table></div>';}
 echo '<div class="admin-section-title" id="security-category-stats">分类命中统计</div>';
 $counts=is_array($stats['categories']??null)?$stats['categories']:[];
 if(!$counts)echo '<p class="admin-hint">暂时没有拦截记录。</p>';
 foreach($counts as $k=>$v)echo '<p class="admin-row"><strong>'.esc($categories[$k]??(string)$k).'</strong><span>'.number_format((int)$v).' 次</span></p>';
 echo '<div class="admin-section-title" id="security-ip-stats">高频命中 IP 摘要（最近 500 条记录）</div>';
 if(!$ipRisk)echo '<p class="admin-hint">暂无可统计的 IP 命中数据。</p>';
 else{
  echo '<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>IP 摘要</th><th>命中次数</th><th>最近命中</th></tr></thead><tbody>';
  foreach($ipRisk as $hash=>$risk)echo '<tr><td>'.esc(substr((string)$hash,0,16)).'</td><td>'.number_format((int)$risk['count']).'</td><td>'.esc($risk['last']?date('Y-m-d H:i:s',$risk['last']):'-').'</td></tr>';
  echo '</tbody></table></div>';
 }
 echo '<div class="admin-section-title" id="security-logs">最近拦截记录（最多 100 条）</div>';
 if(!$logs)echo '<p class="admin-hint">尚无命中记录。最多保留 500 条，IP 只保存 SHA-256 摘要。</p>';
 else{echo '<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>时间</th><th>关键词</th><th>分类</th><th>风险</th><th>规则</th><th>IP 摘要</th></tr></thead><tbody>';
 foreach($logs as $r){if(!is_array($r))continue;$t=(int)($r['time']??0);$k=(string)($r['category']??'other');echo '<tr><td>'.esc($t?date('Y-m-d H:i:s',$t):'-').'</td><td>'.esc((string)($r['keyword']??'')).'</td><td>'.esc($categories[$k]??$k).'</td><td>'.esc((string)($r['severity']??'medium')).'</td><td>'.esc((string)($r['term']??'')).'</td><td>'.esc(substr((string)($r['ip_hash']??''),0,12)).'</td></tr>';}
 echo '</tbody></table></div><form method="post" class="admin-inline-form">';hiddenToken();echo '<input type="hidden" name="action" value="clearLogs"><button class="admin-btn" type="submit">清空拦截日志</button></form>';}
 echo '<p><a class="admin-btn" href="search.php">管理旧版关键词导入</a> <a class="admin-btn" href="limits.php">管理接口限流</a></p>';
},true);
