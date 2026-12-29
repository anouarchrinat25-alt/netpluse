const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const { test } = require('node:test');
const path = require('node:path');

test('live polling updates regions without replacing filters, reloading or overlapping', async () => {
  const regions = [];
  const timers = new Map();
  const listeners = new Map();
  let timerId = 0;
  let version = 1;
  let failed = false;
  let calls = [];
  const animations=[];
  const indicator = { textContent: '' };
  const dot = { className: '' };
  const filter = { value: '24h' };
  const heading = { dataset: { liveValue: '1:cpu_usage', unit: '%' }, textContent: '—', closest: () => null, animate: (...args)=>animations.push(args) };
  const mkChart = (v) => ({
    dataset: { points: JSON.stringify([{ label: '12:00', cpu: v }]), series: JSON.stringify([{ key:'cpu', label:'CPU', color:'#fff' }]), scale: '1' },
    clientWidth: 300, children: [], replaceChildren() { this.children = []; }, append(...nodes) { this.children.push(...nodes); }
  });
  const region = (v, name = 'device-data') => {
    const chart = mkChart(v);
    const scroll = { scrollLeft: 4, scrollTop: 17 };
    return {
      dataset: { liveRegion: name }, outerHTML: name + ':' + v,
      scrollLeft: 0, scrollTop: 0, chart, scroll,
      contains: (el) => el === filter && name === 'focused',
      querySelectorAll: (s) => s === '[data-chart]' ? [chart] : s === '.table-wrap' ? [scroll] : [],
      replaceWith(next) { regions[regions.indexOf(this)] = next; }
    };
  };
  regions.push(region(0), region(0, 'focused'));
  const original = regions[0];
  const element = () => ({ children: [], style: {}, setAttribute(){}, append(...n){this.children.push(...n);} });
  const doc = {
    body: { dataset:{ statusUrl:'/api/status' } }, hidden:false, activeElement:filter,
    querySelector(s){ return { '#connection-text':indicator, '#connection-dot':dot }[s] || null; },
    querySelectorAll(s){
      if(s === '[data-live-region]') return regions;
      if(s === '[data-chart]') return regions.map(r=>r.chart);
      if(s === '[data-live-value]') return [heading];
      return [];
    },
    importNode: (n) => n,
    createElement: element, createElementNS: element, createTextNode: (s) => s,
    addEventListener(name,fn) {listeners.set(name,fn);}, dispatchEvent(){},
  };
  const ctx = vm.createContext({
    document:doc, window:{addEventListener(){}}, location:{href:'http://netpulse.test/devices/1?period=24h'},
    setTimeout(fn,ms){const id=++timerId;timers.set(id,{fn,ms});return id;},
    clearTimeout(id){timers.delete(id);},
    AbortSignal, CustomEvent:class {},
    DOMParser:class {parseFromString(){return {querySelectorAll(){return [region(version),region(version,'focused')];}};}},
    fetch: async (url)=>{
      calls.push(url);
      const json = url === '/api/status';
      return {ok:!failed, redirected:false, headers:{get:()=>json?'application/json':'text/html'},
        json:async()=>({stats:{},devices:[{id:1,cpu_usage:version}],updated_at:new Date().toISOString()}),
        text:async()=>'<html></html>'};
    },
  });
  const source=fs.readFileSync(path.join(__dirname,'../../public/assets/netpulse.js'),'utf8').replace(
    '  function drawChart(el,animate=false){',
    '  globalThis.__testChartBounds=chartBounds;\n  function drawChart(el,animate=false){'
  );
  vm.runInContext(source,ctx);
  const [lo,hi]=ctx.__testChartBounds([19,21,41,43],100,true);
  assert.ok(lo<=19&&hi>=43&&hi<100,'adaptive chart must keep all real data visible and use a tighter axis');
  assert.deepEqual(Array.from(ctx.__testChartBounds([100],100,true)).slice(-1),[100]);
  assert.deepEqual(Array.from(ctx.__testChartBounds([0],0,false)),[0,1]);
  const tick = async (ms) => {
    const next = [...timers].find(([,value])=>value.ms===ms);
    assert.ok(next, 'expected scheduled refresh');
    timers.delete(next[0]); await next[1].fn();
  };
  await tick(0);
  assert.notEqual(regions[0],original);
  assert.equal(regions[0].outerHTML,'device-data:1');
  assert.equal(regions[0].scroll.scrollTop,17);
  assert.equal(regions[0].chart.children.length,2);
  assert.equal(regions[1].outerHTML,'focused:0');
  assert.equal(heading.textContent,'1%');
  assert.equal(animations.length,1,'the changed value should flash once');
  assert.equal(filter.value,'24h');
  assert.equal(indicator.textContent,'Interface connectée · Live');
  assert.ok(calls.includes('http://netpulse.test/devices/1?period=24h'));
  const afterFirst=regions[0];
  const historyCalls=calls.filter(url=>url.includes('/devices/')).length;
  await tick(1000);
  assert.equal(calls.filter(url=>url.includes('/devices/')).length,historyCalls,'unchanged readings should not require another history request');
  assert.equal(animations.length,1,'a stable numeric value must not be animated again');
  assert.equal(regions[0],afterFirst,'unchanged markup should not be reinserted');
  version=2;
  doc.activeElement=null;
  await tick(1000);
  assert.equal(regions[0].outerHTML,'device-data:2');
  assert.equal(regions[1].outerHTML,'focused:2');
  failed=true;
  await tick(1000);
  assert.equal(indicator.textContent,'Actualisation interrompue');
  assert.equal(regions[0].outerHTML,'device-data:2','last valid data stays visible');
  failed=false;
  version=3;
  await tick(1000);
  assert.equal(regions[0].outerHTML,'device-data:3');
  assert.equal(indicator.textContent,'Interface connectée · Live');
  doc.hidden=true;
  listeners.get('visibilitychange')();
  assert.equal(timers.size,0,'hidden tab pauses refresh');
  doc.hidden=false;
  await listeners.get('visibilitychange')();
  await new Promise(resolve=>setImmediate(resolve));
  assert.equal([...timers.values()].filter(t=>t.ms===1000).length,1);
});
