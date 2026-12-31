const assert = require("node:assert/strict");
const fs = require("node:fs");
const vm = require("node:vm");
const source = fs.readFileSync("assets/js/app.js", "utf8");
const page = fs.readFileSync("search.php", "utf8");
const api = fs.readFileSync("api/index.php", "utf8");
const animation = fs.readFileSync("assets/js/search-animation.js", "utf8");
const css = fs.readFileSync("assets/css/search-animation.css", "utf8");

function boot(kind, values = new Map(), fail = false, empty = false) {
  const handlers = {}, calls = [], events = [];
  const input = {value:"庆余年"};
  const button = {dataset:{},textContent:"搜索"};
  const form = {handlers:{},addEventListener(n,f){this.handlers[n]=f;},querySelector(){return button;},insertAdjacentElement(){}};
  function element(tag) {
    return {tagName:tag.toUpperCase(),children:[],dataset:{},textContent:"",className:"",append(...nodes){this.children.push(...nodes);},replaceChildren(...nodes){this.children=nodes;},addEventListener(){},setAttribute(){}};
  }
  const grid = element("div");
  const msg = {textContent:""};
  const ids = {"home-search-msg":msg,"search-msg":msg,"result-grid":grid,"search-input":input,"hero-search-input":input,"empty-state":{style:{}},"result-count":{},"empty-text":{}};
  if(kind==="home") ids["hero-search"]=form; else ids["search-form"]=form;
  const location={href:"https://example.test/",protocol:"https:",assigned:"",search:"?q=ignored",assign(p){events.push("navigate");this.assigned=p;}};
  const document={head:{appendChild(){}},querySelector(){return null;},getElementById(id){return ids[id]||null;},addEventListener(n,f){(handlers[n] ||= []).push(f);},createElement:element};
  const sessionStorage={getItem:k=>values.get(k)||null,setItem(k,v){values.set(k,v);},removeItem(k){values.delete(k);}};
  const ctx={document,location,window:{location},sessionStorage,localStorage:{getItem(){return null;}},URL,URLSearchParams,performance:{now:()=>0},console,setTimeout,clearTimeout,fetch:async(url,opts)=>{
    calls.push({url,opts}); events.push(url);
    if(url.includes("search/config"))return {ok:true,json:async()=>({enabled:false})};
    if(fail)return {ok:false,json:async()=>({error:"content_unavailable"})};
    return {ok:true,json:async()=> empty ? ({items:[]}) : ({handoff:"a".repeat(48),items:[{id:"123",title:"测试影片",pic:"https://example.test/poster.jpg"}]})};
  }};
  vm.runInNewContext(source,ctx); handlers.DOMContentLoaded.forEach(fn=>fn());
  return {form,input,grid,msg,location,calls,events,values,ctx};
}
(async()=>{
  const home=boot("home");
  const providerHttpPoster = "http://images.example.test/poster.jpg";
  assert.equal(home.ctx.safeImageURL(providerHttpPoster), providerHttpPoster,
    "dynamic posters must preserve provider HTTP URLs just like server-rendered posters");
  const dynamicPoster = home.ctx.createPosterImage({pic:providerHttpPoster,title:"测试海报"});
  assert.equal(dynamicPoster.referrerPolicy, "no-referrer");
  assert.equal(dynamicPoster.src, providerHttpPoster);
  let prevented=false;
  await home.form.handlers.submit({preventDefault(){prevented=true;}});
  assert.ok(prevented);
  assert.equal(home.calls.length,2);
  assert.equal(home.location.assigned,"search.php?result="+"a".repeat(48));
  assert.ok(home.events[1].includes("route=search"));
  assert.equal(home.events[2],"navigate");
  assert.equal(JSON.parse(home.calls[1].opts.body).q,"庆余年");
  const noResults=boot("home",new Map(),false,true);
  await noResults.form.handlers.submit({preventDefault(){}});
  assert.equal(noResults.location.assigned,"", "empty search results must stay on the homepage");
  assert.match(noResults.msg.textContent,/没有找到与「庆余年」相关的内容/);
  assert.equal(noResults.calls.length,2);
  const direct=boot("search",home.values);
  assert.equal(direct.calls.length,0);
  assert.equal(direct.grid.children.length,0);
  assert.ok(page.includes("foreach ($items as $item)"));
  assert.ok(page.includes('src="<?= searchEsc($pic) ?>"'));
  assert.ok(page.includes('referrerpolicy="no-referrer"'));
  assert.ok(animation.includes("aria-live"));
  assert.ok(css.includes("prefers-reduced-motion"));
  assert.ok(source.includes('animation?.hide()'));
  assert.ok(source.includes('card.querySelector(".title, .recommend-title")'), "poster radar must read both standard and recommendation card titles");
  assert.ok(source.includes('animation?.show(title, "正在获取影片资料")'), "poster radar must display the clicked movie title instead of the generic placeholder");
  assert.ok(api.includes("session_write_close();"));
  assert.ok(api.includes("if (!$items) reply(200, ['items'=>[]]);"), "empty results must not create a handoff session");
  assert.ok(api.includes("'handoff'=>$handoff"));
  assert.ok(api.includes("['ac'=>'detail','wd'=>$kw,'pg'=>1,'pagesize'=>30]"), "search must request full upstream records");
  const failed=boot("home",new Map(),true);
  await failed.form.handlers.submit({preventDefault(){}});
  assert.equal(failed.location.assigned,"");

  assert.ok(failed.msg.textContent);
  console.log("Search handoff tests passed.");
})().catch(e=>{console.error(e);process.exitCode=1;});

// Mobile hot-posters swipes must not use pointer capture or lose touch momentum.
assert.ok(source.includes("event.pointerType === 'touch' || activePointer || activeTouch"));
assert.ok(source.includes("listen(box, 'touchstart'"));
assert.ok(source.includes("listen(box, 'touchmove'"));
assert.ok(source.includes("listen(document, 'touchcancel', finishTouch"));
assert.ok(source.includes("velocity = (activeTouch.lastX - touch.clientX) / dt"));
assert.ok(source.includes("offset = normalize(offset + velocity * dt)"));
