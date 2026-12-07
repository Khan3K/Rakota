PRAGMA foreign_keys=ON;

ALTER TABLE photos ADD COLUMN phash TEXT;
ALTER TABLE photos ADD COLUMN title TEXT;
ALTER TABLE sessions ADD COLUMN clock_shift_dismissed INTEGER NOT NULL DEFAULT 0;
ALTER TABLE ai_calls ADD COLUMN session_id TEXT;

CREATE TABLE IF NOT EXISTS photo_text(
  session_id TEXT NOT NULL,
  photo_id INTEGER NOT NULL,
  body TEXT NOT NULL,
  PRIMARY KEY(session_id, photo_id)
);
CREATE INDEX IF NOT EXISTS photo_text_session ON photo_text(session_id);

CREATE VIRTUAL TABLE IF NOT EXISTS photo_text_fts USING fts5(session_id UNINDEXED, photo_id UNINDEXED, body);
