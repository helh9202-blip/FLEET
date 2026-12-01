# Driver staffing requests

Run `php scripts/migrate-driver-requests.php` for an existing database. Fresh installations include these tables in `fleetcore.sql`.

Fleet Admin and Dispatcher can open **Driver > Request Driver** and **Driver Requests**. Requests record the count, needed date, assignment, vehicle type, license/experience/skills and documents required from HR 1. No documents are uploaded by Fleet in this workflow.

- **Draft**: partial details can be saved and edited.
- **Pending HR Submission**: validated requirements are locked and ready to print or save as PDF through the browser print dialog.
- **Manually Submitted**: a staff member records actual manual handoff details; actor and timestamp are stored. This is not HR receipt or approval.

Every successful change appends a request event. Revision checks prevent stale edits and repeated state transitions. Database writes and events share a transaction. The action requires login, `drivers.view`, an Admin/Dispatcher role and a session CSRF token.

No HR API, email delivery, recruitment decision, driver creation or vehicle/trip assignment is performed. A future integration must introduce its own confirmed delivery and HR response states, and a reviewed driver import workflow.

**Print / Save PDF** opens an authenticated A4 document view with company branding, the saved reference and requirements, selected document checkboxes, the actual requester name, and blank signature / HR receipt lines. The browser print dialog handles printing or saving a PDF. Drafts remain labeled, page numbers are automatic, and long requirements can continue onto additional pages without being truncated. The document omits the dashboard and request activity history.

Run `php tests/driver_requests_test.php` for isolated validation, authorization, transitions, event history and form checks using temporary tables.
Run `php tests/driver_request_document_test.php` for printable document content and escaping checks without saving requests.
