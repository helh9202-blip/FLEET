<?php
/** Shared accounting source: a completed repair is one expense, never its quotation. */
function maintenance_cost_amount_sql(string $alias='m'):string {
 if(!preg_match('/^[a-z_]+$/D',$alias))throw new InvalidArgumentException('Invalid source alias.');
 return "COALESCE(NULLIF(to_jsonb($alias)->>'actual_cost','')::numeric,$alias.estimated_cost)";
}
function maintenance_cost_date_sql(string $alias='m'):string {
 if(!preg_match('/^[a-z_]+$/D',$alias))throw new InvalidArgumentException('Invalid source alias.');
 return "COALESCE(NULLIF(to_jsonb($alias)->>'completed_at','')::timestamptz,$alias.scheduled_date::timestamptz)";
}
/** Separate repair events prevent invented trips and recognize costs on completion. */
function maintenance_cost_events(PDO $pdo,string $from='2000-01-01',?string $to=null):array {
 $amount=maintenance_cost_amount_sql();$date=maintenance_cost_date_sql();
 $q=$pdo->prepare("SELECT m.id,m.vehicle_id,m.source_trip_id,$date::date date,m.service_type origin,COALESCE(NULLIF(to_jsonb(m)->>'service_provider',''),'Maintenance') destination,v.plate_number||' '||v.brand||' '||v.model vehicle,$amount amount,(NULLIF(to_jsonb(m)->>'actual_cost','') IS NOT NULL) has_final_cost FROM maintenance_orders m JOIN vehicles v ON v.id=m.vehicle_id WHERE m.status='Completed' AND $amount IS NOT NULL AND $date<=clock_timestamp() AND $date::date>=?::date AND $date::date<=?::date AND (to_jsonb(v)->>'service_category'='Cargo' OR COALESCE((to_jsonb(v)->>'payload_capacity_kg')::numeric,0)>0)");$q->execute([$from,$to??date('Y-m-d')]);
 $rows=[];foreach($q as $r){$r['cost_basis']=in_array($r['has_final_cost'],[true,1,'1','t'],true)?'Final recorded cost':'Legacy estimate';if($r['cost_basis']==='Legacy estimate')$r['origin']='Legacy estimate: '.$r['origin'];unset($r['has_final_cost']);$amount=(int)round((float)$r['amount']*100);unset($r['amount']);$rows[]=$r+['event_type'=>'maintenance','status'=>'Maintenance','maintenance'=>$amount,'fuel'=>null,'toll'=>null,'other'=>null,'estimate'=>null,'funding'=>null,'funding_status'=>'Unfunded','revenue'=>0,'distance'=>null,'consumption'=>null,'cost_recorded'=>true,'expense_complete'=>false,'expenses_pending'=>false];}return $rows;
}
