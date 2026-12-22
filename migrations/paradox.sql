CREATE TABLE qcat_paradox_event (
    id INTEGER PRIMARY KEY CHECK (id=1),
    cutoff INTEGER,
    policy_hash TEXT,
    closed_at INTEGER,
    revision INTEGER NOT NULL DEFAULT 0
);
INSERT INTO qcat_paradox_event (id) VALUES (1);
CREATE TABLE qcat_paradox_entries (
    user_id INTEGER PRIMARY KEY REFERENCES users(id) ON DELETE RESTRICT,
    full_name TEXT,
    grade TEXT,
    class_name TEXT,
    accepted_policy TEXT NOT NULL,
    registered_at INTEGER NOT NULL
);
CREATE INDEX qcat_paradox_grade_class ON qcat_paradox_entries (grade, class_name);
CREATE TABLE qcat_paradox_limits (
    user_id INTEGER PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
    window_start INTEGER NOT NULL,
    attempts INTEGER NOT NULL
);
CREATE TABLE qcat_paradox_audit (
    id INTEGER PRIMARY KEY,
    admin_id INTEGER NOT NULL,
    action TEXT NOT NULL,
    occurred_at INTEGER NOT NULL,
    value INTEGER
);
