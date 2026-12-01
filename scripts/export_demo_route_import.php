<?php
// Export existing verified local demo geometry for manual PostgreSQL import.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/includes/bootstrap.php';
$pdo=db();
$q=$pdo->prepare('SELECT h.log_id,h.trip_id,h.reservation_id,h.origin,h.destination,h.selected_mode,h.route_data_json
    FROM route_history h JOIN trips t ON t.id=h.trip_id AND t.route_history_id=h.log_id
    JOIN reservations r ON r.id=t.reservation_id AND r.id=h.reservation_id
    WHERE h.log_id LIKE ? AND t.id LIKE ? AND r.id LIKE ? ORDER BY h.log_id');
$q->execute(['LOG-DEMO-%','TRP-DEMO-%','RES-DEMO-%']);$rows=$q->fetchAll();
if(count($rows)!==30)throw new RuntimeException('Expected the existing 30 demo route records.');
$values=[];
foreach($rows as $row){
    $payload=json_decode($row['route_data_json'],true,512,JSON_THROW_ON_ERROR);
    $index=$payload['selectedCandidate']['index']??-1;
    if(empty($payload['demo']) || empty($payload['sampleSelectedRoute']) || ($payload['geometrySource']??'')!=='OSRM / OpenStreetMap'
        || count($payload['directions']['routes'][$index]['overview_path']??[])<100)throw new RuntimeException('Missing verified road geometry for '.$row['trip_id']);
    $values[]='('.implode(',',array_map(fn($value)=>$pdo->quote((string)$value),array_values($row))).')';
}
$sql=<<<'SQL'
-- TourSphere: import 30 existing DEMO selected road routes into PostgreSQL.
-- Generated from saved local route data; this file does not request new directions.
-- No drivers, vehicles, real trips, fares, or analytics totals are changed.
-- Requires the matching RES-DEMO / TRP-DEMO / LOG-DEMO records already on the server.
-- Stops and rolls back if identities/terminals differ or a real applied route would be replaced.
BEGIN;
CREATE TEMP TABLE toursphere_demo_route_import (
 log_id text, trip_id text, reservation_id text, origin text, destination text,
 selected_mode text, route_data_json text
) ON COMMIT DROP;
INSERT INTO toursphere_demo_route_import VALUES
SQL;
$sql.="\n".implode(",\n",$values).";\nANALYZE toursphere_demo_route_import;\n";
$sql.=<<<'SQL'
DO $import_check$
DECLARE matched integer; real_applied integer;
BEGIN
 SELECT count(*) INTO matched
 FROM toursphere_demo_route_import i
 JOIN route_history h ON h.log_id=i.log_id AND h.trip_id=i.trip_id AND h.reservation_id=i.reservation_id
 JOIN trips t ON t.id=i.trip_id AND t.route_history_id=h.log_id AND t.reservation_id=i.reservation_id
 JOIN reservations r ON r.id=i.reservation_id
 WHERE h.origin=i.origin AND h.destination=i.destination
   AND t.origin=i.origin AND t.destination=i.destination
   AND r.origin=i.origin AND r.destination=i.destination
   AND COALESCE(NULLIF(h.route_data_json,'')::json->>'demo','false')='true'
   AND (NULLIF(h.route_data_json,'')::json->'directions' IS NULL
        OR COALESCE(NULLIF(h.route_data_json,'')::json->>'sampleSelectedRoute','false')='true');
 IF matched<>30 THEN
   RAISE EXCEPTION 'Demo route import cancelled: expected 30 matching demo records, found %. Check trip IDs, terminal names and existing selected routes. No changes committed.',matched;
 END IF;
 IF to_regclass('route_planner_states') IS NOT NULL THEN
   EXECUTE 'SELECT count(*) FROM route_planner_states s JOIN toursphere_demo_route_import i ON i.trip_id=s.trip_id
            WHERE s.state_data->''applied''->>''routeId'' IS NOT NULL' INTO real_applied;
   IF real_applied>0 THEN RAISE EXCEPTION 'Demo route import cancelled: a target trip already has a Driver-applied planner route. No changes committed.'; END IF;
 END IF;
END $import_check$;
UPDATE route_history h
 SET selected_mode=i.selected_mode,route_data_json=i.route_data_json
 FROM toursphere_demo_route_import i
 WHERE h.log_id=i.log_id AND h.trip_id=i.trip_id AND h.reservation_id=i.reservation_id;
COMMIT;
-- All 30 imported demo records must now have sampleSelectedRoute=true and saved geometry.
SELECT count(*) AS imported_demo_routes
FROM route_history h
JOIN trips t ON t.id=h.trip_id AND t.route_history_id=h.log_id
WHERE h.log_id LIKE 'LOG-DEMO-%' AND t.id LIKE 'TRP-DEMO-%'
 AND NULLIF(h.route_data_json,'')::json->>'sampleSelectedRoute'='true'
 AND NULLIF(h.route_data_json,'')::json->>'geometrySource'='OSRM / OpenStreetMap';
SQL;
$dir=ROOT_PATH.'/database/imports';if(!is_dir($dir))mkdir($dir,0755,true);
$output=$dir.'/toursphere-demo-selected-routes.sql';
if(file_put_contents($output,$sql."\n")===false)throw new RuntimeException('Could not save import file.');
echo 'Exported '.count($rows).' demo routes to '.$output.' ('.filesize($output)." bytes).\n";
