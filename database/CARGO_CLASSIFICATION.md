# Explicit cargo descriptions

Existing databases: run `php scripts/migrate-cargo-classification.php`. Fresh schema installations include the same columns and constraints in `fleetcore.sql`.

New Logistics 1 mock requests require a cargo category, a specific item description (existing `cargo_type` field), and a quantity unit. Weight and volume remain shipment totals. Categories and units are validated in the form, request handler, and database. Historical records retain their descriptions; missing categories are not inferred and historical quantities fall back to “units”.

Shared cargo labels are used in requester cards and details, Reservations/review/assignment, Dispatch Board, Trip Schedule, driver Dashboard/My Trips/Route Info, trip details, funding summaries and the evaluation record heading. Reservation report exports include category, item description, quantity and unit. Vehicle payload and volume eligibility remain enforced. Existing funding fingerprints and saved performance scores are preserved.

The requester continues to submit through the normal authenticated form, creating a Pending Approval reservation and history event. There is no live Logistics 1 connection. Request submission does not create a dispatched trip or bypass vehicle clearance, assignment, funding, or dispatch review.

Checks: `php tests/logistics_requests_test.php render`, `php tests/logistics_requests_test.php assign`, `php tests/logistics_requests_test.php dispatch`, `php tests/reports_test.php`, `php tests/driver_dashboard_test.php`, and `php tests/trip_performance_records_test.php fleet_admin`. Tests use isolated temporary records.
