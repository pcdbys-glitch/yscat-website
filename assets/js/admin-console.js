const api = 'api/index.php?route=';
const login = document.querySelector('#login-view');
const install = document.querySelector('#install-view');
const app = document.querySelector('#app-view');
const status = document.querySelector('#status');
const settings = document.querySelector('#settings-form');
let csrf = '';
const messages = {invalid_credentials:'账号或密码错误',rate_limited:'尝试次数过多，请稍后再试',not_configured:'后台尚未完成部署配置',unauthorized:'登录已失效，请重新登录',csrf_failed:'会话已失效，请刷新页面',internal_error:'服务器异常，请稍后重试',invalid_storage:'数据库目录不可写，请检查服务器权限',invalid_install_credentials:'用户名需为4至32位字母、数字或 ._-，密码需为12至72字节',already_installed:'系统已安装，不能重复安装'};
function message(value=''){status.textContent=messages[value]||value;}
async function request(route, method='GET', data){
  const response=await fetch(api+encodeURIComponent(route),{method,credentials:'same-origin',headers:{'Accept':'application/json',...(data?{'Content-Type':'application/json','X-CSRF-Token':csrf}:{})},body:data?JSON.stringify(data):undefined});
  const raw=await response.text();
  let result;
  try { result=JSON.parse(raw); }
  catch {
    console.error('Admin API returned non-JSON response', {route,status:response.status});
    throw new Error('接口返回异常（HTTP '+response.status+'），请检查服务器 PHP 错误日志及部署配置');
  }
  if (!result || typeof result !== 'object') throw new Error('接口返回格式异常');
  if(!response.ok) throw new Error(result.error||'请求失败');
  if(result.csrf) csrf=result.csrf;
  return result;
}
function show(auth){install.hidden=true;login.hidden=auth;app.hidden=!auth;}
async function load(){
  const {config}=await request('admin/config');
  for(const field of settings.elements) if(field.name) field.value=config[field.name]||'';
}
document.querySelector('#login-form').addEventListener('submit',async e=>{
  e.preventDefault();const btn=e.submitter;btn.disabled=true;message();
  try{await request('login','POST',Object.fromEntries(new FormData(e.target)));await load();show(true);e.target.reset();}
  catch(err){message(err.message);}
  finally{btn.disabled=false;}
});
settings.addEventListener('submit',async e=>{
  e.preventDefault();const btn=e.submitter;btn.disabled=true;message();
  try{await request('admin/config','PUT',Object.fromEntries(new FormData(settings)));message('设置已保存');}
  catch(err){message(err.message);if(err.message==='unauthorized')show(false);}
  finally{btn.disabled=false;}
});
document.querySelector('#logout').addEventListener('click',async()=>{
  try{await request('logout','POST',{});show(false);settings.reset();message();}
  catch(err){message(err.message);}
});
document.querySelector('#install-form').addEventListener('submit',async e=>{
  e.preventDefault();const btn=e.submitter;const data=Object.fromEntries(new FormData(e.target));
  if(data.password!==data.confirm){message('两次密码不一致');return;}
  delete data.confirm;btn.disabled=true;message();
  try{await request('install','POST',data);e.target.reset();show(false);message('安装成功，请登录');}
  catch(err){message(err.message);}
  finally{btn.disabled=false;}
});
try{
  const state=await request('install/status');
  if(!state.installed){login.hidden=true;app.hidden=true;install.hidden=false;}
  else {const session=await request('session');show(session.authenticated);if(session.authenticated)await load();}
}catch(err){login.hidden=true;app.hidden=true;install.hidden=true;message(err.message);}
