BEGIN;
LOCK TABLE maintenance_orders IN SHARE ROW EXCLUSIVE MODE;
CREATE UNIQUE INDEX IF NOT EXISTS maintenance_one_open_order_per_vehicle
 ON maintenance_orders(vehicle_id) WHERE status IN ('Scheduled','In Repair');
COMMIT;
