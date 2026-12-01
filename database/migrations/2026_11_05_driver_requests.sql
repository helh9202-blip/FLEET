BEGIN;
CREATE TABLE IF NOT EXISTS driver_requests (
 id BIGSERIAL PRIMARY KEY,
 requested_by INTEGER NOT NULL REFERENCES users(id),
 status VARCHAR(32) NOT NULL DEFAULT 'Draft' CHECK(status IN ('Draft','Pending HR Submission','Manually Submitted')),
 requirements JSONB NOT NULL DEFAULT '{}',
 revision INTEGER NOT NULL DEFAULT 1,
 created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
 submitted_at TIMESTAMPTZ,
 handoff_at TIMESTAMPTZ,
 handoff_by INTEGER REFERENCES users(id),
 handoff_reference VARCHAR(250),
 CHECK(status <> 'Manually Submitted' OR (handoff_at IS NOT NULL AND handoff_by IS NOT NULL AND length(trim(handoff_reference))>0))
);
CREATE TABLE IF NOT EXISTS driver_request_events (
 id BIGSERIAL PRIMARY KEY,
 request_id BIGINT NOT NULL REFERENCES driver_requests(id),
 actor_id INTEGER NOT NULL REFERENCES users(id),
 status VARCHAR(32) NOT NULL,
 note TEXT NOT NULL,
 created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);
COMMIT;
