PRAGMA foreign_keys=ON;

ALTER TABLE photos ADD COLUMN name_base TEXT;
ALTER TABLE photos ADD COLUMN extension TEXT;
ALTER TABLE photos ADD COLUMN category TEXT;
ALTER TABLE photos ADD COLUMN week_source TEXT;
ALTER TABLE photos ADD COLUMN date_source TEXT;
ALTER TABLE photos ADD COLUMN subject_source TEXT;
ALTER TABLE photos ADD COLUMN source_provider TEXT;
ALTER TABLE photos ADD COLUMN source_path TEXT;
ALTER TABLE photos ADD COLUMN pages_total INTEGER;
ALTER TABLE photos ADD COLUMN pages_read INTEGER;
ALTER TABLE photos ADD COLUMN text_chars INTEGER;
ALTER TABLE photos ADD COLUMN ai_model TEXT;
ALTER TABLE photos ADD COLUMN ai_status TEXT;
ALTER TABLE photos ADD COLUMN meta_json TEXT;

CREATE TABLE IF NOT EXISTS asset_subjects (
  asset_id INTEGER NOT NULL,
  subject_id INTEGER NOT NULL,
  role TEXT NOT NULL DEFAULT 'primary',
  confidence REAL,
  created_at INTEGER NOT NULL,
  PRIMARY KEY (asset_id, subject_id)
);
CREATE INDEX IF NOT EXISTS asset_subjects_subject ON asset_subjects(subject_id);

CREATE TABLE IF NOT EXISTS asset_locations (
  id INTEGER PRIMARY KEY,
  asset_id INTEGER NOT NULL,
  provider TEXT NOT NULL,
  path TEXT,
  url TEXT,
  last_seen INTEGER NOT NULL,
  UNIQUE(asset_id, provider, path)
);
CREATE INDEX IF NOT EXISTS asset_locations_asset ON asset_locations(asset_id);
