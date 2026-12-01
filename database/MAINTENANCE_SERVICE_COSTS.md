# Maintenance reports, service records and cost integration

## Workflow

The driver records the observed fault category and description, either from My Vehicle or at trip completion when the condition is Needs Inspection / Defect Reported. Completion now requires the fault details and a valid driver CSRF token. The report retains its reporter, date, vehicle and source trip. Driver-posted cost fields are ignored. A report has an unknown quotation (NULL), shown as Pending Quotation rather than a false zero.

Authorized users with the existing vehicles.manage permission record the mechanic / service provider, confirmed diagnosis, required service, quotation and reference. During In Repair they can record the actual work, final repair cost and invoice / service reference. The provider is the source of findings and price; the logged-in fleet user is recorded separately as the recorder. Original driver statements cannot be overwritten through the service form. No mechanic role, payment action or external Finance request was invented.

Save & Start Inspection / Repair and Save & Complete Repair save the fields and transition atomically. Final completion requires the provider, diagnosis, service performed, recorded final cost and service reference. Explicit zero-cost warranty service is allowed with its reference; missing cost is never assumed zero. Finalized service costs cannot be silently edited. Revision checks reject stale changes.

## Connected sources

- Driver Portal: My Vehicle reports and post-trip faults use the same maintenance report service. Returning-to-depot reports retain the active source trip.
- Maintenance: immutable original report, editable provider findings / quotation, final service and cost fields, reporter / recorder attribution and audit events.
- Vehicle Directory / Dispatch: pending safety issues and active repairs keep the vehicle in Maintenance. Completing one work order does not release it while another blocking order exists. The last repair restores availability according to the existing driver designation and operational rules.
- Vehicle cost ledger: one final cost is added on the first valid completion, under a vehicle/order lock. Saving a quotation or an uncompleted final-cost draft does not book any expense. Repeat completion does not charge twice.
- Cost Overview, Cost by Vehicle and Cost Trends: each completed repair is a separate expense event on its completion date, not a fabricated delivery. This includes repairs without a source trip. Repair events link back to the work order and retain any source-trip ID. Normal delivery counts, distances and fuel-consumption metrics do not count repair events as trips. Trip allowance comparisons stay scoped to the recorded trip expenses; repair events have no automatically invented allowance.
- Trip Funding actual-cost comparison: completed repair costs linked to that trip are included in its cumulative recorded actual cost. This does not approve new funding, spend money or claim that an invoice was paid.
- Reporting / exports: the common operational-cost source uses completed final costs and completion dates, so category, vehicle and source-trip totals reconcile. Fuel Overview operating costs use the same final-cost rule.

Cost Analysis now opens Live records by default. Test previews remain an explicit option.

Legacy completed orders retain their previous recorded estimate and historical service date only when no final-cost/completion record exists. The interface and report notes label this limitation; no retrospective invoice, diagnosis or actual payment is fabricated. Existing statuses and cost values were not rewritten by migration.

## Migration and validation

`2026_11_04_maintenance_service_costs.sql` adds nullable service/report/cost fields and a revision number; the fresh-install schema is updated. `scripts/migrate-maintenance-service-costs.php` first creates and verifies a complete PostgreSQL archive. Applied backup: `storage/private/maintenance-service-costs-20261104-121641/before.dump`.

`tests/maintenance_test.php` uses connection-local copies of every table and isolated sequences. It checks that a PHP 1,000 quotation and PHP 1,250.75 final cost appear exactly once in the ledger, Cost Overview, Cost by Vehicle, Cost Trends, common reports and linked trip actuals. It checks completion dates, no-charge service, pending quote exclusion, closed-record protection, stale revisions and no extra trips. Modes `action-save`, `action-complete`, `csrf` and `unauthorized` exercise the existing work-order handler. Modes `driver-complete`, `driver-missing-fault` and `driver-csrf` exercise the actual trip-completion handler, fault propagation and ignored driver-supplied prices. No operational work orders, repairs or costs are created by these tests.
