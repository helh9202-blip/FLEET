BEGIN;
ALTER TABLE fuel_authorizations ADD COLUMN IF NOT EXISTS late_receipt_at timestamp;
ALTER TABLE fuel_authorizations ADD COLUMN IF NOT EXISTS late_receipt_reason text;
DO $$ BEGIN
 IF NOT EXISTS(SELECT 1 FROM pg_constraint WHERE conname='fuel_late_receipt_approval' AND conrelid='fuel_authorizations'::regclass) THEN
  ALTER TABLE fuel_authorizations ADD CONSTRAINT fuel_late_receipt_approval CHECK(
   (late_receipt_at IS NULL AND late_receipt_reason IS NULL) OR
   (late_receipt_at IS NOT NULL AND late_receipt_reason IS NOT NULL AND length(btrim(late_receipt_reason)) BETWEEN 1 AND 2000)
  );
 END IF;
END $$;
COMMIT;
