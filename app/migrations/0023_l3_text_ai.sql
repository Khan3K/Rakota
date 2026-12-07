PRAGMA foreign_keys=ON;
CREATE TABLE IF NOT EXISTS text_sort_cache(
  text_hash TEXT PRIMARY KEY,
  result_json TEXT NOT NULL,
  created_at INTEGER NOT NULL
);
INSERT INTO settings(key, value) VALUES('ai_daily_vision_cap','30')
ON CONFLICT(key) DO NOTHING;
