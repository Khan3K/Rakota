PRAGMA foreign_keys=ON;

CREATE TABLE IF NOT EXISTS dropbox_accounts(
  id INTEGER PRIMARY KEY,
  workspace_id TEXT NOT NULL,
  account_id TEXT NOT NULL,
  email TEXT,
  display_name TEXT,
  access_token TEXT NOT NULL,
  refresh_token TEXT,
  expires_at INTEGER NOT NULL,
  created_at INTEGER NOT NULL,
  UNIQUE(workspace_id, account_id)
);
CREATE INDEX IF NOT EXISTS dropbox_workspace ON dropbox_accounts(workspace_id);

CREATE TABLE IF NOT EXISTS oauth_states(
  state TEXT PRIMARY KEY,
  verifier TEXT NOT NULL,
  workspace_id TEXT NOT NULL,
  created_at INTEGER NOT NULL
);
