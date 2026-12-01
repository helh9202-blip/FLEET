<?php
require_once __DIR__.'/trip_performance.php';

/** Driver-owned read model: provisional answers, evidence and remarks are never selected. */
function driver_performance_analytics(PDO $pdo,int $userId):array {
 $q=$pdo->prepare("SELECT t.id,t.reservation_id,t.origin,t.destination,t.actual_arrival,
  e.status evaluation_status,e.finalized_at,
  CASE WHEN e.status='Finalized' AND e.finalized_at IS NOT NULL AND e.overall_score BETWEEN 0 AND 100 THEN e.overall_score END final_score,
  CASE WHEN e.status='Finalized' AND e.finalized_at IS NOT NULL AND e.overall_score BETWEEN 0 AND 100 THEN e.scores END final_scores,
  CASE WHEN e.status='Finalized' AND e.finalized_at IS NOT NULL AND e.overall_score BETWEEN 0 AND 100 THEN e.weights END saved_weights,
  (t.current_step='Verified Completed' AND EXISTS(SELECT 1 FROM reservation_events ev WHERE ev.reservation_id=r.id AND ev.status='Verified Completed')) verified,
  (COALESCE(r.cargo_type,'')||' '||COALESCE(r.notes,'')||' '||COALESCE(t.completion_notes,'')) ~* 'DEVELOPMENT (TEST|SIMULATION)' simulation
  FROM trips t JOIN reservations r ON r.id=t.reservation_id JOIN drivers d ON d.id=t.driver_id
  LEFT JOIN trip_performance_evaluations e ON e.trip_id=t.id AND e.driver_id=t.driver_id
  WHERE d.user_id=? AND r.request_kind='Cargo' AND t.status='Completed' AND r.status='Completed'
  ORDER BY t.actual_arrival DESC NULLS LAST,t.id DESC");
 $q->execute([$userId]);$trips=$q->fetchAll();$finalized=[];
 foreach($trips as &$trip){
  $trip['simulation']=filter_var($trip['simulation'],FILTER_VALIDATE_BOOLEAN);
  $trip['verified']=filter_var($trip['verified'],FILTER_VALIDATE_BOOLEAN);
  $trip['final_score']=$trip['final_score']===null?null:(float)$trip['final_score'];
  $trip['result_status']=$trip['final_score']!==null?'Finalized':($trip['evaluation_status']==='Submitted'?'Under Review':'Awaiting Evaluation');
  if($trip['final_score']!==null && $trip['verified'] && !$trip['simulation'])$finalized[]=$trip;
 }
 unset($trip);
 usort($finalized,static fn($a,$b)=>strcmp($a['finalized_at'],$b['finalized_at'])?:strcmp($a['id'],$b['id']));
 return ['trips'=>$trips,'finalized'=>$finalized,'latest'=>$finalized?end($finalized):null];
}
