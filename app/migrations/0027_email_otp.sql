-- 6-digit confirmation code alongside the clickable link. The link token is
-- reused until it expires so an older email still works after a resend.
ALTER TABLE users ADD COLUMN verify_code TEXT;
ALTER TABLE users ADD COLUMN verify_code_expires INTEGER;
