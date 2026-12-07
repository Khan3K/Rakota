PRAGMA foreign_keys=ON;

-- Recycle Bin: files are hidden instead of destroyed, so a wrong tap is recoverable.
ALTER TABLE photos ADD COLUMN trashed_at INTEGER;
CREATE INDEX IF NOT EXISTS photos_session_trashed ON photos(session_id, set_aside, trashed_at);
