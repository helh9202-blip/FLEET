BEGIN;
ALTER TABLE maintenance_orders
 ADD COLUMN IF NOT EXISTS reported_issue_type varchar(200),
 ADD COLUMN IF NOT EXISTS reported_issue text,
 ADD COLUMN IF NOT EXISTS reported_by integer REFERENCES users(id) ON DELETE SET NULL,
 ADD COLUMN IF NOT EXISTS reported_at timestamptz,
 ADD COLUMN IF NOT EXISTS diagnosis text,
 ADD COLUMN IF NOT EXISTS service_provider varchar(200),
 ADD COLUMN IF NOT EXISTS quotation_reference varchar(200),
 ADD COLUMN IF NOT EXISTS service_performed text,
 ADD COLUMN IF NOT EXISTS invoice_reference varchar(200),
 ADD COLUMN IF NOT EXISTS actual_cost numeric(12,2) CHECK(actual_cost>=0),
 ADD COLUMN IF NOT EXISTS completed_at timestamptz,
 ADD COLUMN IF NOT EXISTS recorded_by integer REFERENCES users(id) ON DELETE SET NULL,
 ADD COLUMN IF NOT EXISTS revision integer NOT NULL DEFAULT 1;
-- Unknown quotations are NULL, never an invented zero. Historical records stay intact.
ALTER TABLE maintenance_orders ALTER COLUMN estimated_cost DROP NOT NULL;
COMMIT;
