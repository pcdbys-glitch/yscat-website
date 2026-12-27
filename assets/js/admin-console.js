const api = 'api/index.php?route=';
const login = document.querySelector('#login-view');
const app = document.querySelector('#app-view');
const status = document.querySelector('#status');
const settings = document.querySelector('#settings-form');
let csrf = '';
const messages = {invalid_credentials:'账号或密码错误',rate_limited:'尝试次数过多，请稍后再试',not_configured:'后台尚未完成部署配置',unauthorized:'登录已失效，请重新登录',csrf_failed:'会话已失效，请刷新页面',internal_error:'服务器异常，请稍后重试'};
function message(value=''){status.textContent=messages[value]||value;}
async function request(route, method='GET', data){
  const response=await fetch(api+encodeURIComponent(route),{method,credentials:'same-origin',headers:{'Accept':'application/json',...(data?{'Content-Type':'application/json','X-CSRF-Token':csrf}:{})},body:data?JSON.stringify(data):undefined});
  const result=await response.json();
  if(!response.ok) throw new Error(result.error||'请求失败');
  if(result.csrf) csrf=result.csrf;
  return result;
}
function show(auth){login.hidden=auth;app.hidden=!auth;}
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
try{const session=await request('session');show(session.authenticated);if(session.authenticated)await load();}
catch(err){show(false);message(err.message);}
