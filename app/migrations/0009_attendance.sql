PRAGMA foreign_keys=ON;

CREATE TABLE IF NOT EXISTS attendance(
  id INTEGER PRIMARY KEY,
  session_id TEXT NOT NULL REFERENCES sessions(id) ON DELETE CASCADE,
  on_date TEXT NOT NULL,
  subject_id INTEGER NOT NULL REFERENCES subjects(id) ON DELETE CASCADE,
  status TEXT NOT NULL CHECK(status IN('present','missed','late','cancelled')),
  marked_by TEXT NOT NULL DEFAULT 'auto',
  created_at INTEGER NOT NULL,
  UNIQUE(session_id, on_date, subject_id)
);
CREATE INDEX IF NOT EXISTS attendance_session ON attendance(session_id, on_date);
