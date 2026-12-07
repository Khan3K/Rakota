-- Email confirmation for new accounts. Existing accounts are grandfathered
-- as already verified so nobody is locked out by the upgrade.
ALTER TABLE users ADD COLUMN email_verified_at INTEGER;
ALTER TABLE users ADD COLUMN verify_token TEXT;
ALTER TABLE users ADD COLUMN verify_expires INTEGER;
ALTER TABLE users ADD COLUMN verify_sent_at INTEGER;
UPDATE users SET email_verified_at = created_at WHERE email_verified_at IS NULL;
