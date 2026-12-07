PRAGMA foreign_keys=ON;

ALTER TABLE imports ADD COLUMN warnings_json TEXT;
ALTER TABLE imports ADD COLUMN semester_start TEXT;
ALTER TABLE imports ADD COLUMN semester_end TEXT;
