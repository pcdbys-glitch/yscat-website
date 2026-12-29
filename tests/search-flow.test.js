const assert = require("node:assert/strict");
const fs = require("node:fs");
const vm = require("node:vm");
const source = fs.readFileSync("assets/js/app.js", "utf8");
const key = "yscat_search_handoff_v1";

function boot(kind, values = new Map(), fail = false) {
  const handlers = {}, calls = [], events = [];
  const input = {value:"庆余年"};
  const button = {dataset:{},textContent:"搜索"};
  const form = {addEventListener(n,f){this[n]=f;},querySelector(){return button;},insertAdjacentElement(){}};
  function element(tag) {
    return {tagName:tag.toUpperCase(),children:[],dataset:{},textContent:"",className:"",append(...nodes){this.children.push(...nodes);},replaceChildren(...nodes){this.children=nodes;},addEventListener(){},setAttribute(){}};
  }
  const grid = element("div");
  const msg = {textContent:""};
  const ids = {"home-search-msg":msg,"search-msg":msg,"result-grid":grid,"search-input":input,"hero-search-input":input,"empty-state":{style:{}},"result-count":{},"empty-text":{}};
  if(kind==="home") ids["hero-search"]=form; else ids["search-form"]=form;
  const location={href:"https://example.test/",protocol:"https:",assigned:"",search:"?q=ignored",assign(p){events.push("navigate");this.assigned=p;}};
  const document={head:{appendChild(){}},getElementById(id){return ids[id]||null;},addEventListener(n,f){handlers[n]=f;},createElement:element};
  const sessionStorage={getItem:k=>values.get(k)||null,setItem(k,v){values.set(k,v);},removeItem(k){values.delete(k);}};
  const ctx={document,location,sessionStorage,localStorage:{getItem(){return null;}},URL,URLSearchParams,console,setTimeout,clearTimeout,fetch:async(url,opts)=>{
    calls.push({url,opts}); events.push(url);
    if(url.includes("search/config"))return {ok:true,json:async()=>({enabled:false})};
    if(fail)return {ok:false,json:async()=>({error:"content_unavailable"})};
    return {ok:true,json:async()=>({items:[{id:"123",title:"测试影片",pic:"https://example.test/poster.jpg"}]})};
  }};
  vm.runInNewContext(source,ctx); handlers.DOMContentLoaded();
  return {form,input,grid,msg,location,calls,events,values};
}
(async()=>{
  const home=boot("home");
  let prevented=false;
  await home.form.submit({preventDefault(){prevented=true;}});
  assert.ok(prevented);
  assert.equal(home.calls.length,2);
  assert.equal(home.location.assigned,"search.html");
  assert.ok(home.events[1].includes("route=search"));
  assert.equal(home.events[2],"navigate");
  assert.equal(JSON.parse(home.calls[1].opts.body).q,"庆余年");
  const result=boot("search",home.values);
  assert.equal(result.calls.length,0);
  assert.equal(result.input.value,"庆余年");
  const card=result.grid.children[0], thumb=card.children[0], image=thumb.children[0];
  assert.equal(image.tagName,"IMG");
  assert.equal(image.src,"https://example.test/poster.jpg");
  assert.equal(image.alt,"测试影片");
  assert.equal(image.loading,undefined);
  assert.equal(card.children[1].children[0].textContent,"测试影片");
  assert.equal(home.values.has(key),false);
  const direct=boot("search",home.values);
  assert.equal(direct.calls.length,0);
  assert.equal(direct.grid.children.length,0);
  const failed=boot("home",new Map(),true);
  await failed.form.submit({preventDefault(){}});
  assert.equal(failed.location.assigned,"");
  assert.equal(failed.values.has(key),false);
  assert.ok(failed.msg.textContent);
  console.log("Search handoff tests passed.");
})().catch(e=>{console.error(e);process.exitCode=1;});
