PRAGMA foreign_keys=ON;

ALTER TABLE photos ADD COLUMN dropbox_synced INTEGER NOT NULL DEFAULT 0;
