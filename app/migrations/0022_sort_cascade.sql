PRAGMA foreign_keys=ON;

CREATE TABLE IF NOT EXISTS sort_decisions(
  id INTEGER PRIMARY KEY,
  session_id TEXT NOT NULL,
  photo_id INTEGER NOT NULL,
  layer TEXT NOT NULL,
  bucket TEXT NOT NULL,
  subject_id INTEGER,
  confidence REAL,
  reason TEXT,
  created_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS sort_decisions_session ON sort_decisions(session_id, created_at);
CREATE INDEX IF NOT EXISTS sort_decisions_photo ON sort_decisions(photo_id, created_at);

CREATE TABLE IF NOT EXISTS learned_rules(
  id INTEGER PRIMARY KEY,
  session_id TEXT NOT NULL,
  kind TEXT NOT NULL,
  pattern TEXT NOT NULL,
  subject_id INTEGER NOT NULL,
  weight INTEGER NOT NULL DEFAULT 1,
  updated_at INTEGER NOT NULL,
  UNIQUE(session_id, kind, pattern, subject_id)
);
CREATE INDEX IF NOT EXISTS learned_rules_session ON learned_rules(session_id, kind, weight);

CREATE TABLE IF NOT EXISTS sort_corrections(
  id INTEGER PRIMARY KEY,
  session_id TEXT NOT NULL,
  photo_id INTEGER NOT NULL,
  file_name TEXT,
  predicted_bucket TEXT,
  predicted_subject_id INTEGER,
  correct_bucket TEXT NOT NULL,
  correct_subject_id INTEGER,
  layer TEXT,
  created_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS sort_corrections_session ON sort_corrections(session_id, created_at);
