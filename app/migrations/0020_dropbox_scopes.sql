PRAGMA foreign_keys=ON;

-- Dropbox tokens granted before files.content.write existed cannot sync out.
-- Store the scopes returned by Dropbox and remember when a reconnect is needed.
ALTER TABLE dropbox_accounts ADD COLUMN scope TEXT;
ALTER TABLE dropbox_accounts ADD COLUMN needs_reconnect INTEGER NOT NULL DEFAULT 0;
ALTER TABLE dropbox_accounts ADD COLUMN reconnect_reason TEXT;
ALTER TABLE dropbox_accounts ADD COLUMN updated_at INTEGER;
