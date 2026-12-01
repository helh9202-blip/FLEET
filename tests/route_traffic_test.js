const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
let checks=0;const check=(value,label)=>{assert.ok(value,label);checks++;};
const notes={textContent:''},created=[];let calls=0,request,reply,resolveReply;
class Polyline{
 constructor(options){this.options=options;this.map=options.map;this.path=options.path;this.events={};created.push(this);}
 getPath(){return this.path;}getMap(){return this.map;}get(key){return this.options[key];}
 setMap(map){this.map=map;this.events.map_changed?.();}
 setOptions(options){Object.assign(this.options,options);}
 addListener(type,callback){this.events[type]=callback;return {remove:()=>delete this.events[type]};}
}
class InfoWindow{constructor(){this.events={};}addListener(type,callback){this.events[type]=callback;}setContent(content){this.content=content;}setPosition(position){this.position=position;}open(options){this.opened=options;}close(){this.opened=null;}}
const sandbox={window:{},document:{getElementById:()=>notes,createElement:()=>({style:{},children:[],append(...children){this.children.push(...children);}})},setTimeout,clearTimeout,console,google:{maps:{Polyline,InfoWindow,importLibrary:async()=>({Route:{computeRoutes:async options=>{calls++;request=options;return reply;}}})}}};
vm.runInNewContext(fs.readFileSync(__dirname+'/../js/route-traffic.js','utf8'),sandbox);
const api=sandbox.window.TCSelectedRouteTraffic;
const p=(x,y=0)=>({lat:14.6+y/111320,lng:121+x/(111320*Math.cos(14.6*Math.PI/180))});
const path=[p(0),p(100),p(200),p(300)];
const speeds=[{path:[p(0),p(100)],speed:'NORMAL'},{path:[p(100),p(200)],speed:'SLOW'},{path:[p(200),p(300)],speed:'TRAFFIC_JAM'}];
const matched=api.matchTraffic(path,speeds);
check(matched.coverage>.9,'Actual matching intervals cover selected road');
check(matched.segments.some(s=>s.speed==='SLOW')&&matched.segments.some(s=>s.speed==='TRAFFIC_JAM'),'Distinct congestion levels retained');
check(matched.segments.every(s=>s.path.every(point=>Math.abs(point.lat-14.6)<1e-9)),'Colors stay on exact selected road geometry');
const continuous=api.matchTraffic([p(0),p(300)],speeds);
check(continuous.segments.every(s=>s.speed)&&continuous.coverage>.999,'Real speed boundaries do not insert artificial blue patches');
check(continuous.segments.every((s,i)=>i===0||JSON.stringify(continuous.segments[i-1].path.at(-1))===JSON.stringify(s.path[0])),'Color segments join at identical endpoints');
check(api.matchTraffic(path,[{path:[p(0,20),p(300,20)],speed:'TRAFFIC_JAM'}]).coverage===0,'Parallel road congestion is not transferred');
check(api.matchTraffic(path,[{path:[p(300),p(0)],speed:'TRAFFIC_JAM'}]).coverage===0,'Opposite-direction traffic rejected');
check(api.matchTraffic(path,[{path:[p(150,-100),p(150,100)],speed:'TRAFFIC_JAM'}]).coverage===0,'Crossing-road traffic rejected');
check(api.matchTraffic(path,[{path,speed:'UNKNOWN'}]).coverage===0,'Missing speeds never inferred from trip delay');
check(api.anchors([p(0),p(100000)]).length<=23,'Provider waypoint limit respected');
check(api.anchors([p(0),p(10000)]).every(a=>a.via&&a.location.lat===14.6),'Read-only request follows selected road');
const map={},base=new Polyline({map,path,strokeWeight:8});
const engine={selectedRoutePolyline:base,currentRouteData:{routeId:'selected',score:70}};
const original=JSON.stringify([path,engine.currentRouteData]);
const tick=()=>new Promise(r=>setImmediate(r));
(async()=>{
 reply={routes:[{speedPaths:speeds}]};const traffic=api.attach(engine);traffic.refresh();await tick();await tick();
 check(calls===1&&request.extraComputations.includes('TRAFFIC_ON_POLYLINE'),'Requests actual Google segment speeds');
 const slow=traffic.lines.find(l=>l.options.strokeColor==='#f9ab00'),heavy=traffic.lines.find(l=>l.options.strokeColor==='#d93025');
 check(slow&&heavy,'Slow/heavy sections use selected road geometry');
 check(base.get('strokeOpacity')===0,'Blue scaffold is hidden when adjoining traffic segments are drawn');
 check(traffic.lines.every(l=>['#1565D8','#f9ab00','#d93025'].includes(l.options.strokeColor)),'Route uses blue/orange/red traffic colors');
 check(traffic.lines.every(l=>l.options.clickable===true),'Traffic segments support hover and tap');
 const event={latLng:p(150)};slow.events.mouseover(event);
 check(traffic.tooltip.content.children[0].textContent==='Slow traffic','Hover identifies the actual slow section');
 check(traffic.tooltip.opened.shouldFocus===false&&traffic.tooltip.position===event.latLng,'Tooltip stays at hovered section without stealing keyboard focus');
 slow.events.mouseout();check(traffic.tooltip.opened===null,'Unpinned tooltip closes on mouseout');
 heavy.events.click(event);heavy.events.mouseout();
 check(traffic.tooltip.content.children[0].textContent==='Heavy traffic'&&traffic.tooltip.opened,'Tap/click pins the heavy-traffic tooltip');
 traffic.tooltip.events.closeclick();check(!traffic.tooltipPinned,'Close button releases pinned tooltip');
 const normal=traffic.lines.find(l=>l.options.strokeColor==='#1565D8');normal.events.mouseover(event);
 check(traffic.tooltip.content.children[0].textContent==='Normal traffic','Verified blue section identifies normal traffic');
 traffic.setInteracting(true);heavy.events.mouseover(event);
 check(!traffic.tooltip.opened,'Tooltip stays closed during map dragging');traffic.setInteracting(false);
 traffic.setEnabled(false);check(traffic.lines.every(l=>l.map===null)&&!traffic.tooltip.opened,'Toggle hides congestion overlays and tooltips');
 check(base.get('strokeOpacity')===1,'Turning traffic off restores exactly one normal blue route');
 traffic.setEnabled(true);await tick();check(calls===1,'Toggle reuses current data without another request');
 base.setMap(null);check(traffic.lines.every(l=>l.map===null),'Old or hidden route cannot leave floating traffic lines');
 base.setMap(map);check(traffic.lines.every(l=>l.map===map),'Visible route restores its traffic overlay');
 check(JSON.stringify([path,engine.currentRouteData])===original,'Traffic never changes trip path, route ID, or score');
 traffic.reset();reply=new Promise(r=>resolveReply=r);traffic.refresh();await tick();
 const pendingLines=created.length;traffic.reset();resolveReply({routes:[{speedPaths:speeds}]});await tick();await tick();
 check(created.length===pendingLines&&traffic.lines.length===0,'Stale traffic cannot repaint cleared route');
 reply={routes:[]};traffic.cache.clear();traffic.refresh();await tick();await tick();
 check(traffic.lines.length===1&&traffic.lines[0].options.strokeColor==='#1565D8'&&notes.textContent.includes('unavailable'),'Provider failure keeps route blue and reports unavailable');
 traffic.lines[0].events.click(event);check(traffic.tooltip.content.children[0].textContent==='Traffic data unavailable','Unknown blue section never claims normal traffic');
 traffic.reset();check(!traffic.tooltip.opened&&traffic.segmentListeners.length===0,'Route reset removes tooltip and segment event listeners');
 check(base.get('strokeOpacity')===1,'Reset restores the original route appearance');
 console.log(`${checks} selected-route traffic checks passed.`);
})().catch(error=>{console.error(error);process.exitCode=1;});
