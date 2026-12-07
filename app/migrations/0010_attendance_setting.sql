PRAGMA foreign_keys=ON;

ALTER TABLE sessions ADD COLUMN attendance_on INTEGER NOT NULL DEFAULT 0;

INSERT OR IGNORE INTO settings(key, value) VALUES ('attendance_default', '0');
