PRAGMA foreign_keys=ON;

-- Give real users room to retry and upload a full semester.
UPDATE settings SET value = '50'   WHERE key = 'ai_budget_session_imports';
UPDATE settings SET value = '200'  WHERE key = 'ai_budget_session_reads';
UPDATE settings SET value = '2000' WHERE key = 'ai_daily_budget';
UPDATE settings SET value = '500'  WHERE key = 'max_photos_per_session';

-- Abandoned review screens should not consume the import budget or clutter
-- the app. Keep anything still being reviewed in the last hour.
UPDATE imports SET status = 'discarded'
WHERE status = 'reviewing' AND created_at < (strftime('%s','now') - 3600);
