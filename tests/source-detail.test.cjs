const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {JSDOM}=require('jsdom');
// beta.22 front end: Android app referrers ride along as the entry source, and a later page without a usable marker says why.
const root=path.join(__dirname,'../xiaoman-inquiry-center');
const form='<form class="brxe-form" data-xi-inquiry="quick"><input name="FullName"><textarea name="Message"></textarea><button type="submit">Submit</button></form>';
const links='<a id="product" href="/products/x/">x</a><a id="lang" href="https://fixture.example.invalid/fr/products/x/">fr</a>';
const inside='https://fixture.example.invalid/products/';
function page(suffix='',choice='rejected',opt={}){
 const dom=new JSDOM(form+links,{url:'https://fixture.example.invalid/contact/'+suffix,referrer:opt.referrer,runScripts:'outside-only'});const w=dom.window;
 w.XIContextConfig={host:'fixture.example.invalid',service:'xiaoman-inquiry-attribution'};
 w.__consent=choice;
 w.consentApi={consentSync(){return {cookie:{id:1},consentGiven:true,cookieOptIn:w.__consent==='accepted'};}};
 if(opt.nav)w.performance.getEntriesByType=()=>[{type:opt.nav}];
 w.eval(fs.readFileSync(path.join(root,'form-context.js'),'utf8'));
 w.document.dispatchEvent(new w.Event('DOMContentLoaded'));return dom;
}
function packet(dom){return JSON.parse(dom.window.document.querySelector('[name="xi_context"]').value);}
function press(dom,id){const a=dom.window.document.getElementById(id);a.dispatchEvent(new dom.window.MouseEvent('mousedown',{bubbles:true}));return a.getAttribute('href');}
function carried(href){const h=new URL(href,'https://fixture.example.invalid/').hash;assert.ok(h.startsWith('#xi='),href);return new URLSearchParams(decodeURIComponent(h.slice(4)));}
function mark(query){return '#xi='+encodeURIComponent(query);}
function refill(dom){dom.window.document.querySelector('textarea').dispatchEvent(new dom.window.FocusEvent('focusin',{bubbles:true}));}

test('an Android app referrer is kept as that app and carried without consent',()=>{
 const d=page('','rejected',{referrer:'android-app://com.whatsapp/'});const p=packet(d);
 assert.equal(p._request.referrer,'android-app://com.whatsapp/','the entry page sends the app');assert.equal('entry_referrer' in p._request,false);
 assert.equal(carried(press(d,'product')).get('src'),'android-app://com.whatsapp');assert.equal(d.window.localStorage.length,0);d.window.close();
 const n=page(mark('src=android-app://com.whatsapp&t='+Date.now()),'rejected',{referrer:inside});
 assert.equal(packet(n)._request.entry_referrer,'android-app://com.whatsapp/');assert.equal(carried(press(n,'lang')).get('src'),'android-app://com.whatsapp');n.window.close();
 const bad=page(mark('src=android-app://whatsapp&t='+Date.now()),'rejected',{referrer:inside});assert.equal('entry_referrer' in packet(bad)._request,false,'a malformed app is ignored');bad.window.close();
});
test('a consented visitor keeps the Android app as the first source',()=>{
 const d=page('','accepted',{referrer:'android-app://com.google.android.gm/'});const p=packet(d);
 assert.equal(p.R1,'android-app://com.google.android.gm/');assert.equal(p.R3,'android-app://com.google.android.gm/');assert.equal(p._source.ref,'android-app://com.google.android.gm/');
 assert.equal('chain' in p._request,false);d.window.close();
});
test('a later page without a marker says why: no marker, reload, back / forward',()=>{
 for(const [nav,want] of [[undefined,'no_marker'],['navigate','no_marker'],['reload','reload'],['back_forward','back_forward']]){
  const d=page('','rejected',{referrer:inside,nav});assert.deepEqual(packet(d)._request.chain,{reason:want},String(nav));d.window.close();
 }
});
test('an expired or broken marker is reported, with the age in minutes',()=>{
 const d=page(mark('campaign=pmex-cp-eu&src=https://www.google.com&t='+(Date.now()-135*60000)),'rejected',{referrer:inside});const c=packet(d)._request.chain;
 assert.equal(c.reason,'expired');assert.ok(Math.abs(c.age_min-135)<=1,String(c.age_min));assert.equal(packet(d).A1,'');d.window.close();
 const b=page('#xi=%E0%A4%A','rejected',{referrer:inside});assert.equal(packet(b)._request.chain.reason,'broken');b.window.close();
 const f=page(mark('campaign=x&t='+(Date.now()+3600000)),'rejected',{referrer:inside});assert.equal(packet(f)._request.chain.reason,'broken','a time in the future');f.window.close();
});
test('staying more than two hours on the page before sending is reported as expired',()=>{
 const d=page(mark('src=https://www.google.com&t='+(Date.now()-85*60000)),'rejected',{referrer:inside});
 assert.equal(packet(d)._request.entry_referrer,'https://www.google.com/');assert.equal('chain' in packet(d)._request,false);
 const now=Date.now();d.window.Date.now=()=>now+40*60000;refill(d);
 const p=packet(d);assert.equal('entry_referrer' in p._request,false);assert.equal(p._request.chain.reason,'expired');assert.ok(Math.abs(p._request.chain.age_min-125)<=1);d.window.close();
});
test('no reason is sent with consent, on an entry page, or when the source came along',()=>{
 const a=page('','accepted',{referrer:inside});assert.equal('chain' in packet(a)._request,false);a.window.close();
 const e=page('','rejected',{referrer:'https://www.google.com/'});assert.equal('chain' in packet(e)._request,false);e.window.close();
 const o=page('','rejected');assert.equal('chain' in packet(o)._request,false,'opened directly is an entry page');o.window.close();
 const c=page(mark('src=direct&t='+Date.now()),'rejected',{referrer:inside});assert.equal('chain' in packet(c)._request,false);assert.equal(packet(c)._request.entry_referrer,'');c.window.close();
 const g=page(mark('campaign=pmex-cp-eu&t='+Date.now()),'rejected',{referrer:inside});assert.equal('chain' in packet(g)._request,false,'carried codes decide the label');assert.equal(packet(g).A1,'pmex-cp-eu');g.window.close();
});
