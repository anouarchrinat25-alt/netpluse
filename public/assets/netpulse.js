'use strict';
(() => {
  const $=(s,r=document)=>r.querySelector(s), $$=(s,r=document)=>Array.from(r.querySelectorAll(s));
  const NS='http://www.w3.org/2000/svg';
  const svg=(tag,attrs={},text)=>{const el=document.createElementNS(NS,tag);for(const [k,v] of Object.entries(attrs))el.setAttribute(k,v);if(text!==undefined)el.textContent=text;return el};
  const csrf=$('meta[name="csrf-token"]')?.content;
  const statuses={up:'EN LIGNE',down:'HORS LIGNE',degraded:'DÉGRADÉ',unknown:'INCONNU',stale:'PÉRIMÉ'};
  const parse=(s,fallback)=>{try{return JSON.parse(s)}catch{return fallback}};
  const theme=$('#theme-toggle');
  theme?.addEventListener('click',()=>{const mode=document.documentElement.dataset.theme==='dark'?'light':'dark';document.documentElement.dataset.theme=mode;try{localStorage.setItem('np-theme',mode)}catch{};renderCharts()});
  $('#menu-toggle')?.addEventListener('click',()=>$('#sidebar')?.classList.toggle('open'));
  document.addEventListener('click',e=>{if(window.innerWidth<=800 && !e.target.closest('#sidebar') && !e.target.closest('#menu-toggle'))$('#sidebar')?.classList.remove('open')});
  document.addEventListener('submit',e=>{if(e.target.matches('[data-confirm]')&&!window.confirm(e.target.dataset.confirm))e.preventDefault()});

  const reduceMotion=()=>window.matchMedia?.('(prefers-reduced-motion: reduce)').matches??false;
  function flashValue(el,previous,next){
    if(previous===next||reduceMotion()||!el.animate||!/(?:\d|—)/.test(next))return;
    // Show the latest real number immediately; animate only its presentation.
    el.animate([{opacity:.56,backgroundColor:'#4b77f022'},{opacity:1,backgroundColor:'transparent'}],{duration:420,easing:'ease-out'});
  }
  function niceStep(span){
    const rough=Math.max(span/4,1e-9),power=Math.pow(10,Math.floor(Math.log10(rough)));
    return ([1,2,2.5,5,10].find(n=>n*power>=rough)||10)*power;
  }
  function chartBounds(values,limit,adaptive){
    const hi=Math.max(0,...values),lo=Math.max(0,Math.min(...values));
    if(adaptive){
      const pad=Math.max(2,(hi-lo)*.12),step=niceStep(hi-lo+2*pad);
      const min=Math.max(0,Math.floor((lo-pad)/step)*step);
      const max=Math.min(limit>0?limit:Infinity,Math.ceil((hi+pad)/step)*step);
      if(max>min)return [min,max];
    }
    if(limit>0)return [0,limit];
    if(hi===0)return [0,1];
    const step=niceStep(hi*1.06);
    return [0,Math.ceil(hi*1.06/step)*step];
  }
  function drawChart(el,animate=false){
    const data=parse(el.dataset.points,[]),series=parse(el.dataset.series,[]),scale=Number(el.dataset.scale)||1;
    el.replaceChildren();if(!data.length||!series.length||!data.some(d=>series.some(s=>d[s.key]!==null&&Number.isFinite(Number(d[s.key]))))){let msg=document.createElement('div');msg.className='chart-empty';msg.textContent='Pas encore de mesures pour cette période.';el.append(msg);return}
    const w=Math.max(230,Math.round(el.clientWidth||300)),h=185,pad={l:38,r:10,t:12,b:28},bw=w-pad.l-pad.r,bh=h-pad.t-pad.b;
    const values=data.flatMap(d=>series.map(s=>d[s.key]===null||d[s.key]===undefined?null:Number(d[s.key])/scale)).filter(v=>v!==null&&Number.isFinite(v));
    const [min,max]=chartBounds(values,Number(el.dataset.max),el.dataset.adaptive==='1');
    const canvas=svg('svg',{viewBox:`0 0 ${w} ${h}`,'aria-hidden':'true'});
    const x=i=>pad.l+(data.length<=1?bw/2:i*bw/(data.length-1));
    const y=v=>pad.t+bh-((v-min)/(max-min))*bh;
    const clamp=v=>Math.max(min,Math.min(max,v));
    const precision=Math.max(0,Math.min(5,Math.ceil(-Math.log10((max-min)/4))+1));
    const tick=v=>v>=1000?(v/1000).toFixed(1)+'k':Number(v.toFixed(Math.max(precision,1)));
    for(let i=0;i<=4;i++){const v=min+(max-min)*i/4,yy=y(v);canvas.append(svg('line',{x1:pad.l,y1:yy,x2:w-pad.r,y2:yy,stroke:'var(--line)','stroke-dasharray':'3 4'}));canvas.append(svg('text',{x:pad.l-7,y:yy+4,'text-anchor':'end',fill:'var(--muted)','font-size':9},tick(v)))}
    const ticks=Math.min(5,data.length),indices=new Set();
    for(let i=0;i<ticks;i++)indices.add(ticks===1?0:Math.round(i*(data.length-1)/(ticks-1)));
    for(const i of indices){const label=String(data[i].label??'');canvas.append(svg('text',{x:x(i),y:h-7,'text-anchor':i===0?'start':i===data.length-1?'end':'middle',fill:'var(--muted)','font-size':9},label))}
    for(const s of series){
      let path='',previous=false,lastIndex=-Infinity;
      let latest=null;const gap=Number(el.dataset.gap)||0;
      data.forEach((d,i)=>{
        const v=d[s.key];
        if(v===null||v===undefined||!Number.isFinite(Number(v))){
          // Short empty time bins are not fabricated samples. Bridge only a
          // small scheduling delay; an explicit missing measurement breaks the line.
          if(d.sampled!==false||i-lastIndex>gap)previous=false;
          return;
        }
        const value=Number(v)/scale;
        path+=(previous?'L':'M')+x(i)+' '+y(clamp(value))+' ';previous=true;lastIndex=i;latest={i,value};
      });
      canvas.append(svg('path',{d:path,stroke:s.color,fill:'none','stroke-width':2.2,'stroke-linejoin':'round','stroke-linecap':'round'}));
      data.forEach((d,i)=>{if(d[s.key]===null||d[s.key]===undefined)return;const v=Number(d[s.key])/scale;if(!Number.isFinite(v))return;const dot=svg('circle',{cx:x(i),cy:y(clamp(v)),r:data.length<25?3:data.length<85?1.9:1.15,fill:s.color});dot.append(svg('title',{},`${d.label} · ${s.label}: ${v.toFixed(2)}`));canvas.append(dot)});
      if(latest){
        const cx=x(latest.i),cy=y(clamp(latest.value));
        if(animate&&!reduceMotion())canvas.append(svg('circle',{cx,cy,r:6,fill:'none',stroke:s.color,'stroke-width':1.8,class:'chart-pulse'}));
        canvas.append(svg('circle',{cx,cy,r:3.8,fill:s.color,stroke:'var(--solid)','stroke-width':1.4}));
      }
    }
    el.append(canvas);
    const legend=document.createElement('div');legend.className='chart-legend';for(const s of series){let item=document.createElement('span'),line=document.createElement('i');line.style.backgroundColor=s.color;item.append(line,document.createTextNode(s.label));legend.append(item)}el.append(legend);
  }
  function renderCharts(){ $$('[data-chart]').forEach(el=>drawChart(el)) }
  const regionSelector='[data-live-region]';
  const regionMarkup=new Map($$(regionSelector).map(el=>[el.dataset.liveRegion,el.outerHTML]));
  renderCharts();let resizeTimer;window.addEventListener('resize',()=>{clearTimeout(resizeTimer);resizeTimer=setTimeout(renderCharts,150)});

  // Refresh server-rendered data in place. Never navigate, resubmit filters, or
  // replace forms being edited. Polling reads existing measurements; the worker
  // still controls the actual ICMP/SNMP sampling cadence.
  const statusUrl=document.body.dataset.statusUrl;
  const livePage=document.body.dataset.livePage;
  const detail=livePage==='devices.show', discovery=livePage==='discovery.index';
  const longHistory=detail&&['1h','24h','7d','30d'].includes(new URLSearchParams(location.search).get('period'));
  let refreshInterval=detail?2000:4000;
  const pageFallbackInterval=longHistory?45000:detail?8000:20000, regionMinInterval=longHistory?20000:detail?4000:10000, requestTimeout=12000;
  let inFlight=false,refreshTimer,lastPageAt=0,lastPageSignature='',lastFreshnessSignature='';
  const get=(url,accept)=>fetch(url,{
    headers:{Accept:accept},credentials:'same-origin',cache:'no-store',
    signal:AbortSignal.timeout(requestTimeout),
  });
  function setConnection(connected){
    if($('#connection-text'))$('#connection-text').textContent=connected?'Interface connectée':'Actualisation interrompue';
    if($('#connection-dot'))$('#connection-dot').className='status-dot '+(connected?'up':'down');
    if($('#live-error'))$('#live-error').hidden=connected;
    document.body.classList.toggle('live-disconnected',!connected);
  }
  function updateStatus(data){
    if(!data.stats||!Array.isArray(data.devices))throw new Error('Réponse invalide');
    const devices=new Map(data.devices.map(d=>[String(d.id),d]));
    refreshInterval=data.devices.some(d=>d.target_interval_seconds<=2)?2000:4000;
    const setValue=(el,next,animate=true)=>{
      const before=el.textContent.trim();if(before===next)return;
      el.textContent=next;
      if(animate)flashValue(el,before,next);
    };
    $$('[data-stat]').forEach(e=>{
      const value=data.stats[e.dataset.stat];if(value!==undefined)setValue(e,value===null?'—':String(value)+(e.dataset.stat.endsWith('health')?' %':''));
    });
    $$('[data-live-value]').forEach(e=>{
      const [id,key]=e.dataset.liveValue.split(':');const val=devices.get(id)?.[key];
      if(val!==undefined)setValue(e,val===null?'—':String(val)+(e.dataset.unit||''),key!=='last_checked_human');
    });
    $$('[data-live-status]').forEach(e=>{
      const d=devices.get(e.dataset.liveStatus);if(!d)return;
      const s=statuses[d.status]?d.status:'unknown';if(e.className==='badge '+s&&e.textContent.trim()===statuses[s])return;
      e.className='badge '+s;const dot=document.createElement('span');dot.className='status-dot '+s;e.replaceChildren(dot,document.createTextNode(statuses[s]));
    });
    if($('#sync-time'))$('#sync-time').textContent=new Date(data.updated_at).toLocaleTimeString('fr-FR');
    for(const [id,key] of [['scheduler-time','scheduler_at'],['worker-time','worker_at']]){
      const el=$('#'+id);if(el){el.textContent=data[key]?new Date(data[key]).toLocaleString('fr-FR'):'non observé';el.className=!data[key]||new Date(data.updated_at).getTime()-new Date(data[key]).getTime()>(key==='scheduler_at'?15000:360000)?'text-warning':''}
    }
    document.dispatchEvent(new CustomEvent('netpulse:status',{detail:devices}));
  }
  function updateRegions(page){
    const incoming=new Map($$(regionSelector,page).map(el=>[el.dataset.liveRegion,el]));
    for(const old of $$(regionSelector)){
      const key=old.dataset.liveRegion,next=incoming.get(key);
      if(!next)throw new Error('Section dynamique absente');
      const markup=next.outerHTML;
      if(regionMarkup.get(key)===markup)continue;
      // Leave focused controls alone (e.g. a keyboard-selected alert action).
      if(old.contains(document.activeElement))continue;
      // Preserve internal table scroll and the page position, including history.
      const scrollers=[old,...$$('.table-wrap',old)].map(el=>[el.scrollLeft,el.scrollTop]);
      const numeric='[data-live-value], [data-stat], .mini-metric strong, .kpi-value, .cpu-value, .site-meta span, .site-name > span:last-child, td';
      const beforeValues=$$(numeric,old).map(el=>el.textContent.trim());
      const beforeCharts=$$('[data-chart]',old).map(el=>el.dataset.revision||el.dataset.points);
      const replacement=document.importNode(next,true);
      old.replaceWith(replacement);
      regionMarkup.set(key,markup);
      $$('[data-chart]',replacement).forEach((chart,i)=>drawChart(chart,beforeCharts[i]!==undefined&&beforeCharts[i]!==(chart.dataset.revision||chart.dataset.points)));
      $$(numeric,replacement).forEach((el,i)=>{
        if(el.dataset.liveValue?.endsWith(':last_checked_human'))return;
        const nextText=el.textContent.trim();
        if(beforeValues[i]!==undefined&&/^(?:—|[+-]?\d+(?:[.,]\d+)?\s*(?:%|ms|Mb\/s|appareils|accessibles|down)?)$/.test(nextText))flashValue(el,beforeValues[i],nextText);
      });
      [replacement,...$$('.table-wrap',replacement)].forEach((el,i)=>{if(scrollers[i])[el.scrollLeft,el.scrollTop]=scrollers[i]});
    }
  }
  async function refreshLive(){
    clearTimeout(refreshTimer);
    if(inFlight||document.hidden||!statusUrl)return;
    inFlight=true;
    try{
      const pageUrl=location.href;
      if(discovery){
        const res=await get(pageUrl,'text/html');
        if(!res.ok||res.redirected)throw new Error('Page indisponible');
        const page=new DOMParser().parseFromString(await res.text(),'text/html');
        if(location.href!==pageUrl||document.hidden)return;
        updateRegions(page);setConnection(true);return;
      }
      const status=await get(statusUrl,'application/json');
      if(!status.ok||!status.headers.get('content-type')?.includes('application/json'))throw new Error('Statut indisponible');
      const data=await status.json();
      if(location.href!==pageUrl||document.hidden)return;
      // Apply fresh counters immediately, before the history query finishes.
      updateStatus(data);
      const signature=JSON.stringify([data.stats,data.devices.map(d=>[d.id,d.status,d.last_checked_at,d.cpu_usage,d.ram_usage,d.latency_ms,d.packet_loss,d.jitter_ms])]);
      const freshnessSignature=JSON.stringify(data.devices.map(d=>[d.id,d.freshness]));
      const freshnessChanged=freshnessSignature!==lastFreshnessSignature;
      if(regionMarkup.size&&(freshnessChanged||(signature!==lastPageSignature&&Date.now()-lastPageAt>=regionMinInterval)||Date.now()-lastPageAt>=pageFallbackInterval||document.body.classList.contains('live-disconnected'))){
        const res=await get(pageUrl,'text/html');
        if(!res.ok||res.redirected||!res.headers.get('content-type')?.includes('text/html'))throw new Error('Page indisponible');
        const page=new DOMParser().parseFromString(await res.text(),'text/html');
        if(location.href!==pageUrl||document.hidden)return;
        updateRegions(page);
        lastPageSignature=signature;lastFreshnessSignature=freshnessSignature;lastPageAt=Date.now();
      }
      setConnection(true);
    }catch{
      setConnection(false);
      lastPageSignature='';
    }
    finally{inFlight=false;scheduleRefresh()}
  }
  function scheduleRefresh(){
    clearTimeout(refreshTimer);
    if(statusUrl&&!document.hidden)refreshTimer=setTimeout(refreshLive,refreshInterval);
  }
  document.addEventListener('visibilitychange',()=>{
    if(document.hidden)clearTimeout(refreshTimer);
    else refreshLive();
  });
  window.addEventListener('online',refreshLive);
  // Start after the topology's event listener has been installed.
  if(statusUrl)setTimeout(refreshLive,0);

  const frame=$('#topology');
  if(frame){
    const root=$('#topo-svg'),admin=frame.dataset.admin==='1',nodes=parse(frame.dataset.nodes,[]).map((n,i)=>({...n,x:n.position_x??65+(i%4)*205,y:n.position_y??50+Math.floor(i/4)*132})),links=parse(frame.dataset.links,[]);
    const byId=new Map(nodes.map(n=>[Number(n.id),n]));
    const layer=svg('g'),lineLayer=svg('g'),nodeLayer=svg('g');layer.append(lineLayer,nodeLayer);root.append(layer);
    let width=0,height=0,zoom=1,panX=0,panY=0,drag=null;
    function transform(){layer.setAttribute('transform',`translate(${panX} ${panY}) scale(${zoom})`)}
    function fit(){width=root.clientWidth||800;height=root.clientHeight||500;if(!nodes.length){zoom=1;panX=panY=0;transform();return}
      const minX=Math.min(...nodes.map(n=>n.x)),minY=Math.min(...nodes.map(n=>n.y)),maxX=Math.max(...nodes.map(n=>n.x+165)),maxY=Math.max(...nodes.map(n=>n.y+78));
      zoom=Math.max(.15,Math.min(1.3,(width-40)/Math.max(1,maxX-minX),(height-40)/Math.max(1,maxY-minY)));
      panX=(width-(maxX-minX)*zoom)/2-minX*zoom;panY=(height-(maxY-minY)*zoom)/2-minY*zoom;transform()}
    const nodeElements=new Map();
    function drawLinks(){lineLayer.replaceChildren();for(const l of links){const a=byId.get(Number(l.source_id)),b=byId.get(Number(l.target_id));if(!a||!b)continue;let color=a.status==='down'||b.status==='down'?'var(--bad)':['unknown','stale'].includes(a.status)||['unknown','stale'].includes(b.status)?'var(--muted)':a.status==='degraded'||b.status==='degraded'?'var(--warn)':'var(--ok)';
      lineLayer.append(svg('line',{x1:a.x+82.5,y1:a.y+39,x2:b.x+82.5,y2:b.y+39,class:'topo-link',style:'stroke:'+color+((a.is_virtual||b.is_virtual)?';stroke-dasharray:6 5':'')}));if(l.label)lineLayer.append(svg('text',{x:(a.x+b.x)/2+82.5,y:(a.y+b.y)/2+35,class:'topo-link-label','text-anchor':'middle'},l.label))}}
    function positionNode(n){nodeElements.get(Number(n.id))?.group.setAttribute('transform',`translate(${n.x},${n.y})`)}
    function color(n){return n.status==='up'?'var(--ok)':n.status==='down'?'var(--bad)':n.status==='degraded'?'var(--warn)':'var(--muted)'}
    for(const n of nodes){
      const g=svg('g',{class:'topo-node','data-id':n.id,tabindex:'0',role:'link','aria-label':n.name+' '+n.ip_address});
      const rect=svg('rect',{width:165,height:78,rx:12,class:n.is_virtual?'node-card virtual-node':'node-card'}),mark=svg('rect',{x:0,y:0,width:5,height:78,rx:2.5,fill:color(n)}),symbol=svg('path',{d:'M13 17h18v12H13zM16 32h12M22 29v3',stroke:color(n),'stroke-width':1.6,fill:'none','stroke-linecap':'round'});
      const name=svg('text',{x:39,y:23,class:'node-name'},String(n.name).length>15?String(n.name).slice(0,14)+'…':n.name),ip=svg('text',{x:15,y:49,class:'node-ip'},n.ip_address),status=svg('text',{x:15,y:65,class:'node-ip',fill:color(n)},(n.is_virtual?'SIM · ':'')+(statuses[n.status]??'INCONNU'));
      g.append(rect,mark,symbol,name,ip,status);g.append(svg('title',{},n.name+' · '+n.ip_address));nodeLayer.append(g);nodeElements.set(Number(n.id),{group:g,mark,symbol,status});positionNode(n);
      g.addEventListener('dblclick',e=>{e.stopPropagation();location.href=frame.dataset.deviceBase+'/'+n.id});
      g.addEventListener('keydown',e=>{if(e.key==='Enter')location.href=frame.dataset.deviceBase+'/'+n.id});
    }
    if(!nodes.length)root.append(svg('text',{x:'50%',y:'50%','text-anchor':'middle',fill:'var(--muted)'},'Ajoutez d’abord des équipements.'));
    drawLinks();fit();
    root.addEventListener('pointerdown',e=>{if(e.button!==0)return;const g=e.target.closest('[data-id]'),node=g?byId.get(Number(g.dataset.id)):null;if(node&&!admin)return;drag={node,x:e.clientX,y:e.clientY,ox:node?node.x:panX,oy:node?node.y:panY};root.setPointerCapture(e.pointerId)});
    root.addEventListener('pointermove',e=>{if(!drag)return;const dx=e.clientX-drag.x,dy=e.clientY-drag.y;if(drag.node){drag.node.x=Math.min(5000,Math.max(-5000,drag.ox+dx/zoom));drag.node.y=Math.min(5000,Math.max(-5000,drag.oy+dy/zoom));positionNode(drag.node);drawLinks()}else{panX=drag.ox+dx;panY=drag.oy+dy;transform()}});
    const end=()=>{drag=null};root.addEventListener('pointerup',end);root.addEventListener('pointercancel',end);
    function doZoom(factor,cx=root.clientWidth/2,cy=root.clientHeight/2){const next=Math.max(.15,Math.min(3,zoom*factor));panX=cx-(cx-panX)*next/zoom;panY=cy-(cy-panY)*next/zoom;zoom=next;transform()}
    root.addEventListener('wheel',e=>{e.preventDefault();const r=root.getBoundingClientRect();doZoom(e.deltaY<0?1.1:1/1.1,e.clientX-r.left,e.clientY-r.top)},{passive:false});
    $('#zoom-in')?.addEventListener('click',()=>doZoom(1.2));$('#zoom-out')?.addEventListener('click',()=>doZoom(1/1.2));$('#zoom-fit')?.addEventListener('click',fit);
    $('#save-topology')?.addEventListener('click',async e=>{const button=e.currentTarget,msg=$('#topo-message');button.disabled=true;try{const res=await fetch(frame.dataset.save,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify({nodes:nodes.map(n=>({id:n.id,x:n.x,y:n.y}))})});if(!res.ok)throw new Error();msg.textContent='Positions enregistrées.'}catch{msg.textContent='Échec d’enregistrement.'}finally{button.disabled=false}});
    document.addEventListener('netpulse:status',e=>{for(const n of nodes){const d=e.detail.get(String(n.id));if(!d)continue;n.status=d.status;const el=nodeElements.get(Number(n.id));if(el){el.mark.setAttribute('fill',color(n));el.symbol.setAttribute('stroke',color(n));el.status.textContent=(n.is_virtual?'SIM · ':'')+(statuses[n.status]??'INCONNU');el.status.setAttribute('fill',color(n))}}drawLinks()});
  }
})();
