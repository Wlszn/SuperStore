import vm from 'node:vm';
import fs from 'node:fs';
import assert from 'node:assert/strict';
const nodes = new Map();
const node = id => {
    if (!nodes.has(id)) nodes.set(id, { textContent: '', dataset: {}, disabled: false, classes: {}, classList: { toggle() {} }, addEventListener(name, fn) { this[name] = fn; }, removeAttribute(name) { delete this[name]; } });
    return nodes.get(id);
};
let now = Date.now(), pending, fetchError = false;
const timers = [], notices = [], events = {};
const document = { hidden: false, documentElement: {lang:'en'}, querySelector:()=>node('panel'), getElementById:node, addEventListener:(name,fn)=>events[name]=fn };
const context = {
    document, Date, Number, Object, Error, AbortSignal, MutationObserver:class {observe(){}},
    window: { setLocalizedText:(el,text)=>el.textContent=text, showNotification:(message,error)=>notices.push({message,error}), clearNotification:()=>{} },
    setTimeout:fn=>{timers.push(fn);return timers.length;}, clearTimeout:()=>{}, setInterval:()=>{},
    fetch:async()=>{if(fetchError)throw new Error('network');return {ok:true,json:async()=>pending};},
};
const reading={temperature:0,humidity:0,illuminance:0,motion:false,battery:85,recorded_at:new Date(now).toISOString()};
pending={status:'success',reading,last_motion_at:'2026-11-01T12:00:00Z'};
vm.runInNewContext(fs.readFileSync(new URL('../public/assets/js/msp01.js',import.meta.url),'utf8'),context);
const settle=()=>new Promise(resolve=>setImmediate(resolve)); await settle();
assert.equal(node('msp-temperature').textContent,'0');assert.equal(node('msp-motion').textContent,'Not detected');
assert.equal(node('panel').dataset.offline,'false');assert.equal(node('msp-last-motion').dateTime,pending.last_motion_at);
reading.motion=true;await node('msp-retry').click();await settle();assert.equal(node('msp-motion').textContent,'Detected');
reading.recorded_at=new Date(now-121000).toISOString();await node('msp-retry').click();await settle();
assert.equal(node('panel').dataset.offline,'true');assert.equal(node('msp-motion').textContent,'Unknown');assert.match(notices.at(-1).message,/offline/);
const noticeCount=notices.length;await node('msp-retry').click();await settle();assert.equal(notices.length,noticeCount,'No repeated offline toast');
reading.recorded_at=new Date().toISOString();await node('msp-retry').click();await settle();assert.match(notices.at(-1).message,/back online/);
fetchError=true;await node('msp-retry').click();await settle();assert.equal(node('msp-status-text').textContent,'Reconnecting...');assert.equal(node('msp-retry').disabled,false);
fetchError=false;pending={status:'success',reading:null,last_motion_at:null};await node('msp-retry').click();await settle();assert.equal(node('msp-temperature').textContent,'—');assert.equal(node('msp-last-motion').textContent,'Not recorded');
console.log('PASS: MSP01 zero values, motion, persisted last motion, stale data, one-time alerts, recovery, network failure, empty state');
