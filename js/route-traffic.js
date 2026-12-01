/* The selected route is drawn once as adjoining traffic segments. Geometry stays unchanged. */
(() => {
  'use strict';
  const colors={NORMAL:'#1565D8',SLOW:'#f9ab00',TRAFFIC_JAM:'#d93025'};
  const trafficLabels={
    NORMAL:['Normal traffic','Traffic is moving normally on this part of the route.'],
    SLOW:['Slow traffic','Vehicles are moving slowly on this part of the route.'],
    TRAFFIC_JAM:['Heavy traffic','Significant congestion on this part of the route.']
  };
  const coord=p=>({lat:typeof p.lat==='function'?p.lat():p.lat,lng:typeof p.lng==='function'?p.lng():p.lng});
  const valid=p=>Number.isFinite(p.lat)&&Number.isFinite(p.lng)&&Math.abs(p.lat)<=90&&Math.abs(p.lng)<=180;
  const points=path=>Array.from(path?.getArray?.()??path??[],coord).filter(valid);
  const lerp=(a,b,t)=>({lat:a.lat+(b.lat-a.lat)*t,lng:a.lng+(b.lng-a.lng)*t});
  const length=(a,b)=>Math.hypot((b.lng-a.lng)*111320*Math.cos((a.lat+b.lat)*Math.PI/360),(b.lat-a.lat)*111320);
  const stamp=path=>JSON.stringify(path);
  function anchors(path) {
    if(path.length<2)return [];
    const cumulative=[0];for(let i=1;i<path.length;i++)cumulative.push(cumulative[i-1]+length(path[i-1],path[i]));
    const total=cumulative.at(-1), count=Math.min(23,Math.floor(total/600));
    const result=[];let index=1;
    for(let i=1;i<=count;i++){
      const target=total*i/(count+1);
      while(index<path.length-1&&cumulative[index]<target)index++;
      const span=cumulative[index]-cumulative[index-1];
      result.push({location:lerp(path[index-1],path[index],span?(target-cumulative[index-1])/span:0),via:true});
    }
    return result;
  }
  // Match only same-direction road segments within 8 m. Nearby/crossing/other roads
  // and unsupported speeds remain blue; a whole-trip delay cannot color a segment.
  function matchTraffic(path,speedPaths) {
    if(path.length<2)return {segments:[],coverage:0};
    const reference=path[0], cos=Math.cos(reference.lat*Math.PI/180);
    const xy=p=>({x:(p.lng-reference.lng)*111320*cos,y:(p.lat-reference.lat)*111320});
    const grid=new Map();
    const add=(x,y,edge)=>{const key=x+','+y;if(!grid.has(key))grid.set(key,[]);grid.get(key).push(edge);};
    for(const reading of speedPaths??[]){
      if(!colors[reading.speed])continue;
      const line=points(reading.path);
      for(let i=1;i<line.length;i++){
        const a=xy(line[i-1]), b=xy(line[i]), dx=b.x-a.x, dy=b.y-a.y, size=Math.hypot(dx,dy);
        if(size<.1)continue;
        // Split long provider edges so the spatial index stays bounded.
        const divisions=Math.ceil(size/50);
        for(let j=0;j<divisions;j++){
          const c={x:a.x+dx*j/divisions,y:a.y+dy*j/divisions};
          const d={x:a.x+dx*(j+1)/divisions,y:a.y+dy*(j+1)/divisions};
          const edge={a:c,b:d,dx:d.x-c.x,dy:d.y-c.y,size:size/divisions,speed:reading.speed};
          for(let x=Math.floor(Math.min(c.x,d.x)/50)-1;x<=Math.floor(Math.max(c.x,d.x)/50)+1;x++)
            for(let y=Math.floor(Math.min(c.y,d.y)/50)-1;y<=Math.floor(Math.max(c.y,d.y)/50)+1;y++)add(x,y,edge);
        }
      }
    }
    const nearest=(p,dx,dy,size)=>{
      let best=null,bestDistance=8;
      for(const e of grid.get(Math.floor(p.x/50)+','+Math.floor(p.y/50))??[]){
        if((e.dx*dx+e.dy*dy)/(e.size*size)<.9)continue;
        const t=Math.max(0,Math.min(1,((p.x-e.a.x)*e.dx+(p.y-e.a.y)*e.dy)/(e.size*e.size)));
        const d=Math.hypot(p.x-e.a.x-t*e.dx,p.y-e.a.y-t*e.dy);
        if(d<bestDistance){best=e;bestDistance=d;}
      }
      return best?.speed??null;
    };
    const boundaries=(speedPaths??[]).filter(reading=>colors[reading.speed]).flatMap(reading=>{
      const line=points(reading.path);return line.length?[xy(line[0]),xy(line.at(-1))]:[];
    });
    const segments=[];let covered=0,total=0;
    for(let i=1;i<path.length;i++){
      const a=xy(path[i-1]),b=xy(path[i]),dx=b.x-a.x,dy=b.y-a.y,size=Math.hypot(dx,dy);
      if(size<.1)continue;
      const divisions=Math.ceil(size/15), cuts=Array.from({length:divisions+1},(_,j)=>j/divisions);
      // Preserve the real boundaries of speed intervals instead of inserting a
      // short unknown/blue patch whenever a sample straddles two speed readings.
      for(const boundary of boundaries){
        const t=((boundary.x-a.x)*dx+(boundary.y-a.y)*dy)/(size*size);
        if(t>0&&t<1&&Math.hypot(boundary.x-a.x-t*dx,boundary.y-a.y-t*dy)<8)cuts.push(t);
      }
      cuts.sort((a,b)=>a-b);
      for(let j=0;j<cuts.length-1;j++){
        const span=cuts[j+1]-cuts[j];if(span*size<.01)continue;
        const from=lerp(path[i-1],path[i],cuts[j]),to=lerp(path[i-1],path[i],cuts[j+1]);
        const samples=[.1,.5,.9].map(t=>nearest(xy(lerp(from,to,t)),dx,dy,size));
        const speed=samples[0]&&samples.every(s=>s===samples[0])?samples[0]:null;
        total+=size*span;if(speed)covered+=size*span;
        const previous=segments.at(-1);
        if(previous&&previous.speed===speed)previous.path.push(to);
        else segments.push({speed,path:[from,to]});
      }
    }
    return {segments,coverage:total?covered/total:0};
  }
  class SelectedRouteTraffic {
    constructor(engine){this.engine=engine;this.lines=[];this.segmentListeners=[];this.cache=new Map();this.sequence=0;this.enabled=true;}
    note(message){const el=document.getElementById('route-env-traffic-time');if(el)el.textContent=message;}
    setInteracting(active){this.interacting=active;if(active)this.closeTooltip();}
    closeTooltip(){this.tooltip?.close();this.tooltipPinned=false;}
    showTooltip(speed,event,pinned=false){
      const map=this.enabled?this.polyline?.getMap?.():null;
      if(!map||!event?.latLng||this.interacting)return;
      const [title,description]=trafficLabels[speed]??['Traffic data unavailable','No verified traffic reading is available for this section. Blue indicates the route only.'];
      const content=document.createElement('div');content.className='route-traffic-tooltip';
      const heading=document.createElement('strong');heading.textContent=title;heading.style.color=colors[speed]??colors.NORMAL;
      const detail=document.createElement('div');detail.textContent=description;
      const source=document.createElement('small');source.textContent=trafficLabels[speed]?'Google Maps · Current segment traffic':'Selected route';
      content.append(heading,detail,source);
      if(!this.tooltip){
        this.tooltip=new google.maps.InfoWindow({disableAutoPan:true,maxWidth:260});
        this.tooltip.addListener('closeclick',()=>{this.tooltipPinned=false;});
      }
      this.tooltipPinned=pinned;
      this.tooltip.setContent(content);this.tooltip.setPosition(event.latLng);
      this.tooltip.open({map,shouldFocus:false});
    }
    bindTooltip(line,speed){
      this.segmentListeners.push(
        line.addListener('mouseover',event=>{if(!this.tooltipPinned)this.showTooltip(speed,event);}),
        line.addListener('mouseout',()=>{if(!this.tooltipPinned)this.closeTooltip();}),
        line.addListener('click',event=>this.showTooltip(speed,event,true))
      );
    }
    restoreBase(){this.polyline?.setOptions?.({strokeOpacity:this.baseOpacity??1});}
    clear(){this.closeTooltip();this.restoreBase();for(const listener of this.segmentListeners)listener.remove();this.segmentListeners=[];for(const line of this.lines)line.setMap(null);this.lines=[];}
    reset(){this.sequence++;this.key=null;this.clear();this.pathListener?.remove();this.mapListener?.remove();this.polyline=null;}
    visible(){
      const map=this.enabled?this.polyline?.getMap?.():null;
      if(!map){this.closeTooltip();this.restoreBase();}
      else if(this.lines.length)this.polyline?.setOptions?.({strokeOpacity:0});
      for(const line of this.lines)line.setMap(map);
    }
    setEnabled(enabled){this.enabled=enabled;this.visible();if(enabled)this.refresh();else this.note('Route traffic colors hidden.');}
    refresh(){
      const polyline=this.engine.selectedRoutePolyline;
      if(!polyline)return;
      if(this.polyline!==polyline){
        this.reset();this.polyline=polyline;this.baseOpacity=polyline.get('strokeOpacity')??1;
        this.pathListener=polyline.addListener?.('path_changed',()=>{this.key=null;this.refresh();});
        this.mapListener=polyline.addListener?.('map_changed',()=>this.visible());
      }
      if(!this.enabled)return;
      const path=points(polyline.getPath());if(path.length<2)return;
      const key=stamp(path);if(this.key===key)return;
      this.key=key;this.clear();const sequence=++this.sequence;
      this.note('Loading traffic along the selected route…');
      void this.load(path,key,sequence,polyline);
    }
    async load(path,key,sequence,polyline){
      try{
        let data=this.cache.get(key);
        if(!data||data.expires<Date.now()){
          const {Route}=await google.maps.importLibrary('routes');
          if(!Route?.computeRoutes)throw Error('unavailable');
          let timeout;
          const response=await Promise.race([
            Route.computeRoutes({origin:path[0],destination:path.at(-1),intermediates:anchors(path),travelMode:'DRIVING',routingPreference:'TRAFFIC_AWARE',extraComputations:['TRAFFIC_ON_POLYLINE'],polylineQuality:'HIGH_QUALITY',fields:['speedPaths'],language:'en',region:'PH'}),
            new Promise((_,reject)=>{timeout=setTimeout(()=>reject(Error('timeout')),15000);})
          ]).finally(()=>clearTimeout(timeout));
          const speedPaths=response.routes?.[0]?.speedPaths;
          if(!speedPaths?.length)throw Error('unavailable');
          data={...matchTraffic(path,speedPaths),expires:Date.now()+120000};
          this.cache.set(key,data);if(this.cache.size>8)this.cache.delete(this.cache.keys().next().value);
        }
        if(sequence!==this.sequence||polyline!==this.engine.selectedRoutePolyline||!this.enabled)return;
        this.clear();
        for(const segment of data.segments){
          const line=new google.maps.Polyline({map:polyline.getMap(),path:segment.path,strokeColor:colors[segment.speed]??colors.NORMAL,strokeWeight:polyline.get('strokeWeight')||8,strokeOpacity:1,zIndex:segment.speed==='TRAFFIC_JAM'?42:segment.speed==='SLOW'?41:40,clickable:true});
          this.lines.push(line);this.bindTooltip(line,segment.speed);
        }
        this.visible();
        this.note(data.coverage>.9?'Selected route traffic · Google Maps · Updated '+new Date().toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit'}):data.coverage>0?'Traffic shown on matched route sections. Unavailable sections remain blue.':'Segment traffic unavailable for this selected route.');
      }catch{
        if(sequence!==this.sequence||!this.enabled)return;
        this.clear();
        const line=new google.maps.Polyline({map:polyline.getMap(),path,strokeColor:colors.NORMAL,strokeWeight:polyline.get('strokeWeight')||8,strokeOpacity:1,zIndex:40,clickable:true});
        this.lines.push(line);this.bindTooltip(line,null);
        this.visible();
        this.note('Route traffic unavailable. Check Routes API access; route remains blue.');
      }
    }
    refreshExpired(){this.key=null;this.refresh();}
  }
  window.TCSelectedRouteTraffic={attach(engine){return new SelectedRouteTraffic(engine);},matchTraffic,anchors,points};
})();
