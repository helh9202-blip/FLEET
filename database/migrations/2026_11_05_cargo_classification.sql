BEGIN;
ALTER TABLE reservations ADD COLUMN IF NOT EXISTS cargo_category VARCHAR(40), ADD COLUMN IF NOT EXISTS cargo_unit VARCHAR(20);
ALTER TABLE reservations ADD CONSTRAINT reservations_cargo_category_valid CHECK(cargo_category IS NULL OR cargo_category IN ('Furniture','Construction Materials','Appliances & Electronics','Food & Beverages','General Goods','Other'));
ALTER TABLE reservations ADD CONSTRAINT reservations_cargo_unit_valid CHECK(cargo_unit IS NULL OR cargo_unit IN ('Pieces','Boxes','Sacks','Pallets','Crates','Bundles','Loads','Units'));
COMMIT;
