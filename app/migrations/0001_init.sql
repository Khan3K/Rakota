PRAGMA foreign_keys=ON;

CREATE TABLE IF NOT EXISTS sessions(
  id TEXT PRIMARY KEY,
  csrf_token TEXT NOT NULL,
  created_at INTEGER NOT NULL,
  expires_at INTEGER NOT NULL,
  locale TEXT NOT NULL DEFAULT 'en',
  timezone TEXT NOT NULL DEFAULT 'Asia/Kuala_Lumpur',
  is_sample INTEGER NOT NULL DEFAULT 0,
  is_test INTEGER NOT NULL DEFAULT 0,
  consent_at INTEGER,
  reviewed_at INTEGER,
  exported_at INTEGER,
  semester_start TEXT,
  semester_end TEXT,
  grace_min INTEGER NOT NULL DEFAULT 10,
  folder_depth INTEGER NOT NULL DEFAULT 2,
  ip_hash TEXT,
  ua_class TEXT
);
CREATE INDEX IF NOT EXISTS sessions_expires ON sessions(expires_at);

CREATE TABLE IF NOT EXISTS timetable_versions(
  id INTEGER PRIMARY KEY,
  session_id TEXT NOT NULL REFERENCES sessions(id) ON DELETE CASCADE,
  effective_from TEXT NOT NULL,
  created_at INTEGER NOT NULL,
  source TEXT NOT NULL DEFAULT 'manual',
  active INTEGER NOT NULL DEFAULT 1,
  UNIQUE(session_id, effective_from)
);
CREATE INDEX IF NOT EXISTS tt_versions_session ON timetable_versions(session_id, effective_from);

CREATE TABLE IF NOT EXISTS subjects(
  id INTEGER PRIMARY KEY,
  session_id TEXT NOT NULL REFERENCES sessions(id) ON DELETE CASCADE,
  name TEXT NOT NULL,
  code TEXT,
  short_name TEXT,
  color_idx INTEGER NOT NULL DEFAULT 0,
  retired INTEGER NOT NULL DEFAULT 0,
  UNIQUE(session_id, name COLLATE NOCASE)
);

CREATE TABLE IF NOT EXISTS slots(
  id INTEGER PRIMARY KEY,
  version_id INTEGER NOT NULL REFERENCES timetable_versions(id) ON DELETE CASCADE,
  subject_id INTEGER NOT NULL REFERENCES subjects(id) ON DELETE CASCADE,
  weekday INTEGER NOT NULL CHECK(weekday BETWEEN 1 AND 7),
  start_min INTEGER NOT NULL CHECK(start_min BETWEEN 0 AND 1439),
  end_min INTEGER NOT NULL CHECK(end_min BETWEEN 1 AND 1440),
  type TEXT,
  room TEXT,
  section TEXT,
  CHECK(end_min > start_min)
);
CREATE INDEX IF NOT EXISTS slots_version ON slots(version_id, weekday);

CREATE TABLE IF NOT EXISTS overrides(
  id INTEGER PRIMARY KEY,
  session_id TEXT NOT NULL REFERENCES sessions(id) ON DELETE CASCADE,
  on_date TEXT NOT NULL,
  kind TEXT NOT NULL CHECK(kind IN('cancel','move','extra')),
  subject_id INTEGER NOT NULL REFERENCES subjects(id) ON DELETE CASCADE,
  start_min INTEGER,
  end_min INTEGER
);
CREATE INDEX IF NOT EXISTS overrides_session_date ON overrides(session_id, on_date);

CREATE TABLE IF NOT EXISTS photos(
  id INTEGER PRIMARY KEY,
  session_id TEXT NOT NULL REFERENCES sessions(id) ON DELETE CASCADE,
  sha1 TEXT NOT NULL,
  bytes INTEGER NOT NULL,
  w INTEGER,
  h INTEGER,
  file_path TEXT,
  thumb_path TEXT,
  taken_utc INTEGER,
  tz_offset_min INTEGER,
  time_trust TEXT NOT NULL DEFAULT 'none',
  source_kind TEXT NOT NULL DEFAULT 'unknown',
  bucket TEXT NOT NULL DEFAULT 'review',
  subject_id INTEGER REFERENCES subjects(id) ON DELETE SET NULL,
  method TEXT NOT NULL DEFAULT 'time',
  confidence REAL,
  near_edge INTEGER NOT NULL DEFAULT 0,
  reasons_json TEXT NOT NULL DEFAULT '[]',
  evidence TEXT,
  dup_group INTEGER,
  blur_score REAL,
  verify_state TEXT,
  set_aside INTEGER NOT NULL DEFAULT 0,
  created_at INTEGER NOT NULL,
  UNIQUE(session_id, sha1)
);
CREATE INDEX IF NOT EXISTS photos_session_bucket ON photos(session_id, bucket, subject_id, taken_utc);
CREATE INDEX IF NOT EXISTS photos_session_created ON photos(session_id, created_at);

CREATE TABLE IF NOT EXISTS photo_events(
  id INTEGER PRIMARY KEY,
  session_id TEXT NOT NULL REFERENCES sessions(id) ON DELETE CASCADE,
  photo_id INTEGER NOT NULL,
  at INTEGER NOT NULL,
  actor TEXT NOT NULL,
  before_json TEXT NOT NULL,
  after_json TEXT NOT NULL,
  undone INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS photo_events_session ON photo_events(session_id, id);

CREATE TABLE IF NOT EXISTS ai_jobs(
  id INTEGER PRIMARY KEY,
  session_id TEXT NOT NULL REFERENCES sessions(id) ON DELETE CASCADE,
  kind TEXT NOT NULL,
  ref_id INTEGER NOT NULL,
  status TEXT NOT NULL DEFAULT 'queued',
  attempts INTEGER NOT NULL DEFAULT 0,
  locked_until INTEGER,
  result_json TEXT,
  error_code TEXT,
  created_at INTEGER NOT NULL,
  updated_at INTEGER NOT NULL,
  UNIQUE(kind, ref_id)
);
CREATE INDEX IF NOT EXISTS ai_jobs_session_status ON ai_jobs(session_id, status, id);

CREATE TABLE IF NOT EXISTS ai_calls(
  id INTEGER PRIMARY KEY,
  ts INTEGER NOT NULL,
  kind TEXT,
  ok INTEGER,
  latency_ms INTEGER,
  tokens_in INTEGER,
  tokens_out INTEGER,
  model TEXT,
  prompt_version TEXT,
  error_code TEXT,
  cache_hit INTEGER DEFAULT 0
);

CREATE TABLE IF NOT EXISTS imports(
  id INTEGER PRIMARY KEY,
  session_id TEXT NOT NULL REFERENCES sessions(id) ON DELETE CASCADE,
  source_type TEXT,
  status TEXT,
  rows_extracted INTEGER DEFAULT 0,
  rows_unchanged INTEGER DEFAULT 0,
  rows_edited INTEGER DEFAULT 0,
  rows_deleted INTEGER DEFAULT 0,
  rows_added INTEGER DEFAULT 0,
  latency_ms INTEGER,
  model TEXT,
  prompt_version TEXT,
  raw_text TEXT,
  created_at INTEGER
);

CREATE TABLE IF NOT EXISTS import_rows(
  id INTEGER PRIMARY KEY,
  import_id INTEGER NOT NULL REFERENCES imports(id) ON DELETE CASCADE,
  row_json TEXT NOT NULL,
  flags_json TEXT,
  selected INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS exports(
  id INTEGER PRIMARY KEY,
  token TEXT NOT NULL UNIQUE,
  session_id TEXT NOT NULL REFERENCES sessions(id) ON DELETE CASCADE,
  path TEXT NOT NULL,
  filename TEXT NOT NULL,
  mime TEXT NOT NULL,
  bytes INTEGER NOT NULL,
  created_at INTEGER NOT NULL
);

CREATE TABLE IF NOT EXISTS feedback(
  id INTEGER PRIMARY KEY,
  session_id TEXT,
  rating INTEGER,
  comment TEXT,
  weekly_use INTEGER,
  baseline_minutes INTEGER,
  created_at INTEGER
);

CREATE TABLE IF NOT EXISTS settings(
  key TEXT PRIMARY KEY,
  value TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS admin_audit(
  id INTEGER PRIMARY KEY,
  ts INTEGER,
  action TEXT,
  target TEXT
);

CREATE TABLE IF NOT EXISTS login_attempts(
  id INTEGER PRIMARY KEY,
  ip_hash TEXT,
  ts INTEGER,
  ok INTEGER
);
CREATE INDEX IF NOT EXISTS login_attempts_ip ON login_attempts(ip_hash, ts);

CREATE TABLE IF NOT EXISTS events(
  id INTEGER PRIMARY KEY,
  ts INTEGER,
  session_id TEXT,
  name TEXT,
  n INTEGER DEFAULT 1
);

CREATE TABLE IF NOT EXISTS benchmark_runs(
  id INTEGER PRIMARY KEY,
  ts INTEGER,
  label TEXT,
  n INTEGER,
  correct INTEGER,
  wrong INTEGER,
  review INTEGER,
  ms INTEGER
);

CREATE TABLE IF NOT EXISTS benchmark_items(
  run_id INTEGER REFERENCES benchmark_runs(id) ON DELETE CASCADE,
  item_key TEXT,
  truth TEXT,
  predicted TEXT,
  method TEXT
);

INSERT OR IGNORE INTO settings(key,value) VALUES
 ('ai_enabled','1'),
 ('default_grace_min','10'),
 ('max_photos_per_session','500'),
 ('retention_hours','2'),
 ('seconds_saved_per_photo','6'),
 ('ai_budget_session_reads','200'),
 ('ai_budget_session_imports','50'),
 ('maintenance_banner','');
