PRAGMA foreign_keys=ON;

ALTER TABLE sessions ADD COLUMN name TEXT;
ALTER TABLE sessions ADD COLUMN workspace_id TEXT;
ALTER TABLE sessions ADD COLUMN is_semester INTEGER NOT NULL DEFAULT 0;
ALTER TABLE sessions ADD COLUMN last_opened_at INTEGER;

CREATE INDEX IF NOT EXISTS sessions_workspace ON sessions(workspace_id, is_semester, last_opened_at);
