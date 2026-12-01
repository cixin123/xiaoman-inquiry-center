const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {JSDOM}=require('jsdom');
// beta.23 front end: without consent, a directly opened first page sends along whether it was a home page (h=1 / h=0), never its path.
const root=path.join(__dirname,'../xiaoman-inquiry-center');
const form='<form class="brxe-form" data-xi-inquiry="quick"><input name="FullName"><textarea name="Message"></textarea><button type="submit">Submit</button></form>';
const links='<a id="product" href="/products/x/">x</a><a id="home" href="/">home</a><a id="other" href="/about/">about</a>';
const site='https://fixture.example.invalid';
const inside=site+'/products/';
function page(where,choice='rejected',opt={}){
 const dom=new JSDOM(form+links,{url:site+where,referrer:opt.referrer,runScripts:'outside-only'});const w=dom.window;
 w.XIContextConfig={host:'fixture.example.invalid',service:'xiaoman-inquiry-attribution'};
 w.consentApi={consentSync(){return {cookie:{id:1},consentGiven:true,cookieOptIn:choice==='accepted'};}};
 w.eval(fs.readFileSync(path.join(root,'form-context.js'),'utf8'));
 w.document.dispatchEvent(new w.Event('DOMContentLoaded'));return dom;
}
function packet(dom){return JSON.parse(dom.window.document.querySelector('[name="xi_context"]').value);}
function press(dom,id){const a=dom.window.document.getElementById(id);a.dispatchEvent(new dom.window.MouseEvent('mousedown',{bubbles:true}));return a.getAttribute('href');}
function carried(href){const h=new URL(href,site+'/').hash;assert.ok(h.startsWith('#xi='),href);return new URLSearchParams(decodeURIComponent(h.slice(4)));}
function mark(query){return '#xi='+encodeURIComponent(query);}

test('a directly opened home page (or language home) marks h=1, an inner page h=0',()=>{
 for(const [where,want] of [['/','1'],['/es/','1'],['/es_ar/','1'],['/pt-br/','1'],['/products/x/','0'],['/es/tractores/','0'],['/contact/','0']]){
  const d=page(where);const q=carried(press(d,'other'));
  assert.equal(q.get('src'),'direct',where);assert.equal(q.get('h'),want,where);
  assert.equal(q.has('path'),false);assert.equal([...q.keys()].join(','),'src,h,t',where+': nothing else rides along');
  assert.equal('entry_page' in packet(d)._request,false,'the first page itself sends no flag');assert.equal(d.window.localStorage.length,0);d.window.close();
 }
});
test('a later page sends the flag with the form and passes it on',()=>{
 const d=page('/products/x/'+mark('src=direct&h=1&t='+Date.now()),'rejected',{referrer:site+'/'});const r=packet(d)._request;
 assert.equal(r.entry_referrer,'');assert.equal(r.entry_page,'home');assert.equal(carried(press(d,'home')).get('h'),'1');d.window.close();
 const i=page('/'+mark('src=direct&h=0&t='+Date.now()),'rejected',{referrer:inside});
 assert.equal(packet(i)._request.entry_page,'inner','the first page decides, not this home page');assert.equal(carried(press(i,'product')).get('h'),'0');i.window.close();
});
test('older or bad markers send no flag',()=>{
 for(const q of ['src=direct','src=direct&h=2','src=direct&h=yes','src=direct&h=']){
  const d=page('/products/x/'+mark(q+'&t='+Date.now()),'rejected',{referrer:inside});const r=packet(d)._request;
  assert.equal(r.entry_referrer,'',q);assert.equal('entry_page' in r,false,q);assert.equal(carried(press(d,'home')).has('h'),false,q+': not invented later');d.window.close();
 }
});
test('a web or app source never carries the flag',()=>{
 const g=page('/products/x/'+mark('src=https://www.google.com&h=1&t='+Date.now()),'rejected',{referrer:inside});
 assert.equal(packet(g)._request.entry_referrer,'https://www.google.com/');assert.equal('entry_page' in packet(g)._request,false);assert.equal(carried(press(g,'home')).has('h'),false);g.window.close();
 const e=page('/','rejected',{referrer:'https://www.google.com/search?q=x'});assert.equal(carried(press(e,'product')).has('h'),false,'entered from Google');e.window.close();
 const a=page('/','rejected',{referrer:'android-app://com.whatsapp/'});assert.equal(carried(press(a,'product')).has('h'),false,'entered from an app');a.window.close();
});
test('an ad landing opened without a referrer carries its codes and the flag; consent sends nothing',()=>{
 const d=page('/?campaign=sefk-x&device=m&loc=1001&gclid=G1');const q=carried(press(d,'product'));
 assert.equal(q.get('campaign'),'sefk-x');assert.equal(q.get('h'),'1');assert.equal(q.has('gclid'),false);d.window.close();
 const c=page('/products/x/'+mark('src=direct&h=1&t='+Date.now()),'accepted',{referrer:site+'/'});
 assert.equal('entry_page' in packet(c)._request,false);assert.equal('entry_referrer' in packet(c)._request,false);c.window.close();
});
test('the flag expires with the marker',()=>{
 const d=page('/products/x/'+mark('src=direct&h=1&t='+(Date.now()-125*60000)),'rejected',{referrer:site+'/'});const r=packet(d)._request;
 assert.equal('entry_page' in r,false);assert.equal(r.chain.reason,'expired');d.window.close();
});
