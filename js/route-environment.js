/* Optional, read-only context. Never owns route selection, persistence, GPS or navigation. */
(() => {
  'use strict';
  const point = value => {
    if (!value) return null;
    const lat = typeof value.lat === 'function' ? value.lat() : value.lat;
    const lng = typeof value.lng === 'function' ? value.lng() : value.lng;
    return Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180 ? {lat,lng} : null;
  };
  const distance = (a,b) => {
    const rad = n => n * Math.PI / 180;
    const dLat=rad(b.lat-a.lat), dLng=rad(b.lng-a.lng);
    const h=Math.sin(dLat/2)**2+Math.cos(rad(a.lat))*Math.cos(rad(b.lat))*Math.sin(dLng/2)**2;
    return 6371*2*Math.atan2(Math.sqrt(h),Math.sqrt(Math.max(0,1-h)));
  };
  function sampleRoute(path,spacing=2,maxCount=32) {
    if(path.length<2)return path.slice();
    const cumulative=[0];for(let i=1;i<path.length;i++)cumulative.push(cumulative[i-1]+distance(path[i-1],path[i]));
    const total=cumulative.at(-1),step=Math.max(spacing,total/Math.max(1,maxCount-1));
    if(!total)return [path[0]];
    const samples=[path[0]];let index=1;
    for(let km=step;km<total-.05;km+=step){
      while(index<path.length-1&&cumulative[index]<km)index++;
      const span=cumulative[index]-cumulative[index-1],t=span?(km-cumulative[index-1])/span:0;
      samples.push({lat:path[index-1].lat+(path[index].lat-path[index-1].lat)*t,lng:path[index-1].lng+(path[index].lng-path[index-1].lng)*t});
    }
    if(distance(samples.at(-1),path.at(-1))>.05)samples.push(path.at(-1));
    return samples;
  }
  function distanceToRoute(location,path) {
    if(!path.length)return Infinity;
    if(path.length===1)return distance(location,path[0]);
    const cos=Math.cos(location.lat*Math.PI/180),xy=p=>({x:(p.lng-location.lng)*111.32*cos,y:(p.lat-location.lat)*111.32});
    let closest=Infinity;
    for(let i=1;i<path.length;i++){
      const a=xy(path[i-1]),b=xy(path[i]),dx=b.x-a.x,dy=b.y-a.y,size=dx*dx+dy*dy;
      const t=size?Math.max(0,Math.min(1,-(a.x*dx+a.y*dy)/size)):0;
      closest=Math.min(closest,Math.hypot(a.x+t*dx,a.y+t*dy));
    }
    return closest;
  }
  // Keep every provider result in memory, but draw only spaced dots in this view.
  function visibleStations(places,bounds,zoom=12,limit=80) {
    const candidates=Array.from(places).filter(place=>{const p=point(place.location);return p&&(!bounds||bounds.contains(p));});
    if(candidates.length<=limit)return candidates;
    candidates.sort((a,b)=>String(a.id??a.displayName??'').localeCompare(String(b.id??b.displayName??'')));
    const size=256*2**Math.min(22,Math.max(0,zoom));
    let selected=[];
    for(let cell=24;cell<4096;cell*=1.5){
      const grid=new Set();selected=[];
      for(const place of candidates){
        const p=point(place.location),sin=Math.sin(Math.max(-85,Math.min(85,p.lat))*Math.PI/180);
        const x=(p.lng+180)/360*size,y=(.5-Math.log((1+sin)/(1-sin))/(4*Math.PI))*size;
        const key=Math.floor(x/cell)+','+Math.floor(y/cell);
        if(!grid.has(key)){grid.add(key);selected.push(place);}
      }
      if(selected.length<=limit)return selected;
    }
    return selected.slice(0,limit);
  }
  function traffic(legs,enabled) {
    if (!enabled) return {label:'Traffic awareness off',detail:'Enable Traffic Awareness for traffic-aware estimates.',level:'unknown'};
    if (!legs?.length || legs.some(leg => !Number.isFinite(leg.duration_in_traffic?.value) || !Number.isFinite(leg.duration?.value))) {
      return {label:'Estimate unavailable',detail:'No whole-route traffic estimate is available.',level:'unknown'};
    }
    const base=legs.reduce((sum,leg)=>sum+leg.duration.value,0);
    const seconds=legs.reduce((sum,leg)=>sum+leg.duration_in_traffic.value,0);
    const delay=Math.max(0,seconds-base), ratio=base>0?seconds/base:1;
    const level=delay>=900 || ratio>=1.5?'heavy':delay>=300 || ratio>=1.2?'moderate':'light';
    return {label:{heavy:'High estimated delay',moderate:'Moderate estimated delay',light:'Low estimated delay'}[level],detail:delay>0?`+${Math.ceil(delay/60)} min compared with base travel time`:'No additional delay reported at calculation',level};
  }
  class RouteEnvironment {
    constructor(engine) {
      this.engine=engine; this.markers=[]; this.stationCache=new Map(); this.weatherCache=new Map();
      this.sequence=0; this.stationSequence=0; this.gasEnabled=true; this.signature=null;this.stationPlaces=new Map();this.stationMarkers=new Map();this.stationIdleWaiters=[];
    }
    text(id,value) { const element=document.getElementById(id); if(element) element.textContent=value; }
    attach() {
      const engine=this.engine;
      // Only the selected itinerary is colored. Do not paint unrelated map roads.
      if(engine.trafficLayer) {
        engine.trafficEnabled=true; engine.trafficLayer.setMap(null);
        document.getElementById('map-btn-traffic')?.classList.add('active');
      }
      this.routeTraffic=window.TCSelectedRouteTraffic?.attach(engine);
      document.getElementById('map-btn-traffic')?.addEventListener('click',()=>this.syncTrafficLegend());
      document.getElementById('route-traffic-aware-toggle')?.addEventListener('change',()=>this.renderTraffic());
      const gas=document.getElementById('map-btn-gas');
      gas?.addEventListener('click',()=>{
        this.gasEnabled=!this.gasEnabled;
        gas.classList.toggle('active',this.gasEnabled); gas.setAttribute('aria-pressed',String(this.gasEnabled));
        this.stationSequence++; this.clearStations();
        if(this.gasEnabled) void this.loadStations(this.stationCenters());
        else this.text('route-gas-status','Gas stations hidden');
      });
      this.syncTrafficLegend();
      this.dragListener=engine.map.addListener('dragstart',()=>{
        this.isDragging=true;clearTimeout(this.idleTimer);clearTimeout(this.markerTimer);this.markerTimer=null;
        this.info?.close();this.routeTraffic?.setInteracting(true);
      });
      this.idleListener=engine.map.addListener('idle',()=>{
        this.isDragging=false;this.routeTraffic?.setInteracting(false);this.releaseStationWaiters();this.renderStations();
        if(!this.gasEnabled) return;
        clearTimeout(this.idleTimer);
        this.idleTimer=setTimeout(()=>{
          if(this.stationLoading)return;
          if((engine.map.getZoom?.()??0)>=11) void this.loadStations(this.stationCenters(true));
          else if(!this.stationPath().length) { this.stationSequence++; this.clearStations(); this.text('route-gas-status','Zoom in to find gas stations'); }
        },650);
      });
      this.timer=setInterval(()=>{
        if(document.hidden || !this.signature) return;
        this.signature=null; this.refresh();
      },300000);
      window.addEventListener('pagehide',event=>{
        if(event.persisted) return;
        clearInterval(this.timer); clearTimeout(this.idleTimer); this.sequence++; this.stationSequence++;
        this.weatherAbort?.abort(); this.clearStations(); this.idleListener?.remove();this.dragListener?.remove();this.stationPathListener?.remove();this.routeTraffic?.reset();
      });
    }
    syncTrafficLegend() {
      const active=this.engine.trafficEnabled;
      document.getElementById('route-traffic-legend')?.classList.toggle('d-none',!active);
      document.getElementById('map-btn-traffic')?.setAttribute('aria-pressed',String(active));
      this.routeTraffic?.setEnabled(active);
    }
    route() {
      const result=this.engine.currentDirectionsResult;
      const index=this.engine.currentEvaluationData?.selectedIndex ?? this.engine.appliedRoute?.evaluation?.selectedIndex ?? 0;
      return result?.routes?.[index] ?? result?.routes?.[0] ?? null;
    }
    renderTraffic() {
      const result=traffic(this.route()?.legs,this.engine.trafficAware);
      this.text('route-env-traffic',result.label); this.text('route-env-delay',result.detail);
      const element=document.getElementById('route-env-traffic');
      if(element) element.dataset.level=result.level;
      if(!this.route())this.text('route-env-traffic-time','Generate a route to see traffic along its selected road.');
    }
    refresh() {
      this.renderTraffic();
      this.routeTraffic?.refreshExpired();
      if(this.stationPolyline!==this.engine.selectedRoutePolyline){
        this.stationPathListener?.remove();this.stationPolyline=this.engine.selectedRoutePolyline;
        this.stationPathListener=this.stationPolyline?.addListener?.('path_changed',()=>{
          if(this.gasEnabled)void this.loadStations(this.stationCenters());
        });
      }
      const route=this.route(), legs=route?.legs;
      if(!legs?.length) return;
      const origin=point(legs[0].start_location), destination=point(legs[legs.length-1].end_location);
      if(!origin || !destination) return;
      const signature=JSON.stringify([this.engine.currentRouteData?.routeId,origin,destination]);
      if(this.signature===signature) return;
      this.signature=signature; const sequence=++this.sequence;
      this.weatherAbort?.abort(); this.weatherAbort=new AbortController();
      this.text('route-env-weather-origin','Loading…'); this.text('route-env-weather-destination','Loading…');
      this.text('route-env-weather-note','Current conditions · Google Weather · Not a departure forecast');
      void this.loadWeather(origin,'origin',sequence,this.weatherAbort.signal);
      void this.loadWeather(destination,'destination',sequence,this.weatherAbort.signal);
      if(this.gasEnabled) void this.loadStations(this.stationCenters());
    }
    reset() {
      this.signature=null; this.sequence++; this.stationSequence++; this.weatherAbort?.abort(); this.clearStations();
      this.stationPathListener?.remove();this.stationPolyline=null;this.stationRouteKey=null;this.lastStationSearch=null;
      this.text('route-env-traffic','Generate a route'); this.text('route-env-delay','Traffic estimate unavailable');
      const trafficElement=document.getElementById('route-env-traffic');
      if(trafficElement) trafficElement.dataset.level='unknown';
      this.routeTraffic?.reset();
      this.text('route-env-traffic-time','Traffic colors apply to the selected route only.');
      this.text('route-env-weather-origin','—'); this.text('route-env-weather-destination','—');
      this.text('route-env-weather-note','Current conditions appear after route generation.');
      this.text('route-gas-status',this.gasEnabled?'Gas stations appear near the route or visible map area.':'Gas stations hidden');
    }
    async loadWeather(location,kind,sequence,signal) {
      const id=`route-env-weather-${kind}`, key=`${location.lat.toFixed(3)},${location.lng.toFixed(3)}`;
      const cached=this.weatherCache.get(key);
      try {
        let data=cached?.expires>Date.now()?cached.data:null;
        if(!data) {
          const params=new URLSearchParams({lat:location.lat,lng:location.lng});
          const response=await fetch(`${window.TC_BASE_URL}/actions/route-weather.php?${params}`,{credentials:'same-origin',signal});
          const body=await response.json();
          if(!response.ok || !body.ok) throw Error(body.error || 'Weather unavailable');
          data=body.weather;
          if(!Number.isFinite(data.temperature_c) || !data.description || !Number.isFinite(Date.parse(data.observed_at))) throw Error('Weather unavailable');
          this.weatherCache.set(key,{data,expires:Date.now()+300000});
          if(this.weatherCache.size>30) this.weatherCache.delete(this.weatherCache.keys().next().value);
        }
        if(sequence!==this.sequence || signal.aborted) return;
        const time=new Date(data.observed_at).toLocaleTimeString('en-PH',{timeZone:'Asia/Manila',hour:'2-digit',minute:'2-digit'});
        this.text(id,`${data.temperature_c}°C · ${data.description} · ${time}`);
      } catch(error) {
        if(sequence!==this.sequence || signal.aborted) return;
        this.text(id,'Unavailable');
        this.text('route-env-weather-note',error.message.includes('access unavailable')?'Weather access unavailable. Check API/key configuration.':'Weather temporarily unavailable. Route planning remains available.');
      }
    }
    stationPath() {
      const selected=this.engine.selectedRoutePolyline?.getPath?.();
      const route=this.route();
      const raw=selected?.getArray?.()??selected??this.engine.getRouteRoadPath?.(route)??route?.overview_path??[];
      return Array.from(raw,point).filter(Boolean);
    }
    stationCenters(visibleOnly=false) {
      const path=this.stationPath();
      if(path.length<2){const center=point(this.engine.map.getCenter?.());return center?[center]:[];}
      const bounds=visibleOnly?this.engine.map.getBounds?.():null;
      // Whole-route coverage initially, then fill in the portion the user pans/zooms to.
      const spacing=bounds?((this.engine.map.getZoom?.()??0)>=13?0.25:1):2;
      const centers=sampleRoute(path,spacing,bounds?Infinity:32);
      return bounds?centers.filter(center=>bounds.contains(center)).slice(0,32):centers;
    }
    releaseStationWaiters(){for(const resolve of this.stationIdleWaiters)resolve();this.stationIdleWaiters=[];}
    clearStations() { clearTimeout(this.markerTimer);this.markerTimer=null;for(const marker of this.stationMarkers.values())marker.setMap(null);this.stationMarkers.clear();this.markers=[];this.stationPlaces.clear();this.lastStationSearch=null;this.releaseStationWaiters(); this.info?.close(); }
    scheduleStationRender(){if(this.isDragging||this.markerTimer)return;this.markerTimer=setTimeout(()=>{this.markerTimer=null;this.renderStations();},100);}
    renderStations(){
      if(this.isDragging)return;
      clearTimeout(this.markerTimer);this.markerTimer=null;
      const map=this.engine.map;
      const chosen=this.gasEnabled?visibleStations(this.stationPlaces.values(),map.getBounds?.(),map.getZoom?.()??12):[];
      const selected=new Set(chosen.map(place=>place.id||JSON.stringify(point(place.location))));
      for(const [key,marker] of this.stationMarkers){
        if(!selected.has(key)&&marker.stationVisible){marker.setMap(null);marker.stationVisible=false;}
      }
      this.markers=chosen.map(place=>{
        const key=place.id||JSON.stringify(point(place.location));let marker=this.stationMarkers.get(key);
        if(!marker){marker=this.createStationMarker(place);this.stationMarkers.set(key,marker);}
        else if(!marker.stationVisible)marker.setMap(map);
        marker.stationVisible=true;return marker;
      });
      // Detached markers can be recreated cheaply; keep the pool bounded while panning.
      if(this.stationMarkers.size>160)for(const [key,marker] of this.stationMarkers){if(!marker.stationVisible)this.stationMarkers.delete(key);if(this.stationMarkers.size<=160)break;}
    }
    async loadStations(centers) {
      if(!centers.length || !this.gasEnabled) return;
      const path=this.stationPath(),onRoute=path.length>1;
      const routeKey=JSON.stringify(onRoute?path:centers);
      const searchKey=routeKey+JSON.stringify(centers);
      if(this.lastStationSearch?.key===searchKey&&this.lastStationSearch.expires>Date.now())return;
      if(this.stationRouteKey!==routeKey){this.clearStations();this.stationRouteKey=routeKey;}
      const sequence=++this.stationSequence;
      this.stationLoading=sequence;
      this.text('route-gas-status',onRoute?'Finding gas stations along the route…':'Loading nearby gas stations…');
      try {
        const library=await google.maps.importLibrary('places');
        const search=async center=>{
          const key=`${center.lat.toFixed(3)},${center.lng.toFixed(3)}`;
          const cached=this.stationCache.get(key);
          if(cached?.expires>Date.now()) return cached.places;
          const request=library.Place.searchNearby({fields:['id','displayName','location','formattedAddress','googleMapsURI'],locationRestriction:{center,radius:onRoute?1600:2500},includedPrimaryTypes:['gas_station'],maxResultCount:20,rankPreference:library.SearchNearbyRankPreference.DISTANCE});
          let timeout;
          try {
            const result=await Promise.race([request,new Promise((_,reject)=>{timeout=setTimeout(()=>reject(Error('Station search timed out')),10000);})]);
            this.stationCache.set(key,{places:result.places||[],expires:Date.now()+300000});
            if(this.stationCache.size>100) this.stationCache.delete(this.stationCache.keys().next().value);
            return result.places||[];
          } finally {clearTimeout(timeout);}
        };
        let cursor=0,failed=false;
        const worker=async()=>{
          while(cursor<centers.length){
            if(sequence!==this.stationSequence||!this.gasEnabled)return;
            const center=centers[cursor++];
            try{
              const places=await search(center);
              if(this.isDragging)await new Promise(resolve=>this.stationIdleWaiters.push(resolve));
              if(sequence!==this.stationSequence||!this.gasEnabled)return;
              for(const place of places){
                const location=point(place.location),key=place.id||JSON.stringify(location);
                if(!location||this.stationPlaces.has(key)||(onRoute&&distanceToRoute(location,path)>1))continue;
                this.stationPlaces.set(key,place);this.scheduleStationRender();
              }
              this.text('route-gas-status',`${this.stationPlaces.size} gas stations ${onRoute?'near route':'nearby'} · Searching…`);
            }catch{failed=true;}
          }
        };
        await Promise.all(Array.from({length:Math.min(4,centers.length)},worker));
        if(sequence!==this.stationSequence || !this.gasEnabled) return;
        if(!failed)this.lastStationSearch={key:searchKey,expires:Date.now()+300000};
        this.renderStations();
        const count=this.stationPlaces.size;
        this.text('route-gas-status',`${count?`${count} gas stations ${onRoute?'near route':'nearby'}`:failed?'Gas stations unavailable':'No gas stations found nearby'}${failed && count?' · Some searches unavailable':''} · Google Places`);
      } catch (_) { if(sequence===this.stationSequence) this.text('route-gas-status','Gas stations unavailable · Route planning remains available'); }
      finally {if(this.stationLoading===sequence)this.stationLoading=null;}
    }
    createStationMarker(place) {
      const marker=new google.maps.Marker({map:this.engine.map,position:place.location,title:place.displayName||'Gas station',optimized:true,zIndex:50,icon:{path:google.maps.SymbolPath.CIRCLE,scale:6,fillColor:'#facc15',fillOpacity:1,strokeColor:'#854d0e',strokeWeight:1.5}});
      marker.addListener('click',()=>{
        const content=document.createElement('div'); content.className='route-gas-popup';
        const title=document.createElement('strong'); title.textContent=place.displayName||'Gas station'; content.appendChild(title);
        const address=document.createElement('p'); address.textContent=place.formattedAddress||'Address unavailable'; content.appendChild(address);
        const path=this.stationPath();
        if(path.length>1) {const proximity=document.createElement('p');proximity.textContent=`${distanceToRoute(point(place.location),path).toFixed(1)} km from route (straight-line)`;content.appendChild(proximity);}
        if(place.googleMapsURI && /^https:\/\/(?:www\.)?google\.com\/maps(?:\/|\?)/.test(place.googleMapsURI)) {
          const link=document.createElement('a');link.href=place.googleMapsURI;link.target='_blank';link.rel='noopener noreferrer';link.textContent='View on Google Maps';content.appendChild(link);
        }
        this.info ||= new google.maps.InfoWindow(); this.info.setContent(content); this.info.open({map:this.engine.map,anchor:marker});
      });
      return marker;
    }
  }
  window.TCRouteEnvironment={
    attach(engine) {
      if(!document.getElementById('route-environment-results') || engine.environment) return;
      try { engine.environment=new RouteEnvironment(engine); engine.environment.attach(); } catch (_) { /* Optional context must never block the planner. */ }
    },
    refresh(engine) { try { engine.environment?.refresh(); } catch (_) {} },
    reset(engine) { try { engine.environment?.reset(); } catch (_) {} },
    point,distance,traffic,sampleRoute,distanceToRoute,visibleStations
  };
})();
