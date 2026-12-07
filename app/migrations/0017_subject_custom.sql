PRAGMA foreign_keys=ON;

-- Custom folders created by the student must not be removed when a timetable
-- is replaced. Timetable-created subjects use custom = 0.
ALTER TABLE subjects ADD COLUMN custom INTEGER NOT NULL DEFAULT 0;
