-- Brute-force protection for the 6-digit email confirmation code.
ALTER TABLE users ADD COLUMN verify_attempts INTEGER NOT NULL DEFAULT 0;
