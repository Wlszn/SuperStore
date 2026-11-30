import assert from 'node:assert/strict';
import vm from 'node:vm';
import fs from 'node:fs';
const button = {
    attrs: {}, textContent:'Export CSV', href:'/reports/customers/export?from=2026-11-02&to=2026-11-04',
    addEventListener(event,fn) {this[event]=fn;},
    setAttribute(key,value){this.attrs[key]=value;}, getAttribute(key){return this.attrs[key];}, removeAttribute(key){delete this.attrs[key];},
};
const form = {elements:{mode:{value:'range'},day:{value:'2026-11-04'},from:{value:'2026-11-02'},to:{value:'2026-11-04'}},addEventListener(event,fn){this[event]=fn;}};
const note={hidden:true}; const notifications=[];let requests=0, downloads=0, resolveFetch;
const context={
    document:{querySelector:()=>null,getElementById:id=>({'activity-export':button,'report-period-form':form,'activity-filter-note':note}[id]||null),createElement:()=>({click:()=>downloads++})},
    window:{setLocalizedText:(el,value)=>el.textContent=value,showNotification:(message,error)=>notifications.push({message,error})},
    URL:{createObjectURL:()=> 'blob:download',revokeObjectURL:()=>{}},AbortSignal,Error,JSON,
    setTimeout:()=>{},fetch:()=>{requests++;return new Promise(resolve=>resolveFetch=resolve);},
};
vm.runInNewContext(fs.readFileSync(new URL('../public/assets/js/customer-activity.js',import.meta.url),'utf8'),context);
assert.equal(note.hidden,true);
form.elements.from.value='2026-11-01';form.input();
assert.equal(note.hidden,false);assert.equal(button.attrs['aria-disabled'],'true');
await button.click({preventDefault(){}});assert.equal(requests,0,'Cannot download stale applied period');
form.elements.from.value='2026-11-02';form.change();assert.equal(note.hidden,true);
const job=button.click({preventDefault(){}});
assert.equal(button.textContent,'Preparing CSV…');assert.equal(button.attrs['aria-busy'],'true');
await button.click({preventDefault(){}});assert.equal(requests,1,'Duplicate download prevented');
resolveFetch({ok:true,status:200,headers:{get:name=>name==='content-type'?'text/csv':'attachment; filename="activity.csv"'},blob:async()=>({})});await job;
assert.equal(downloads,1);assert.equal(button.textContent,'Export CSV');assert.equal(button.attrs['aria-busy'],'false');
assert.match(notifications.at(-1).message,/downloaded/);
const denied=button.click({preventDefault(){}});resolveFetch({ok:false,status:403});await denied;
assert.match(notifications.at(-1).message,/sign in/);assert.equal(button.attrs['aria-disabled'],undefined);
const failed=button.click({preventDefault(){}});resolveFetch({ok:false,status:503});await failed;
assert.match(notifications.at(-1).message,/Could not export/);assert.equal(notifications.at(-1).error,true);
form.elements.day.value='2026-11-03';form.input();assert.equal(note.hidden,true,'Inactive day changes do not dirty range');
console.log('PASS: pending filter notice, stale export guard, progress, duplicate clicks, success, expired access and failed download');
