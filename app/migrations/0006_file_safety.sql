PRAGMA foreign_keys=ON;

CREATE TABLE IF NOT EXISTS blocked_files(
  id INTEGER PRIMARY KEY,
  session_id TEXT,
  workspace_id TEXT,
  filename TEXT NOT NULL,
  reason TEXT NOT NULL,
  bytes INTEGER,
  created_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS blocked_workspace ON blocked_files(workspace_id, created_at);

CREATE TABLE IF NOT EXISTS course_map(
  id INTEGER PRIMARY KEY,
  workspace_id TEXT NOT NULL,
  code TEXT NOT NULL,
  subject_id INTEGER NOT NULL,
  updated_at INTEGER NOT NULL,
  UNIQUE(workspace_id, code)
);
CREATE INDEX IF NOT EXISTS course_map_workspace ON course_map(workspace_id);

CREATE TABLE IF NOT EXISTS file_notes(
  photo_id INTEGER PRIMARY KEY,
  extracted_text TEXT,
  inner_files_json TEXT,
  sort_method TEXT,
  created_at INTEGER NOT NULL
);
