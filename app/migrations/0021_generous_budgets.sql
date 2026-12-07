PRAGMA foreign_keys=ON;

-- Normal use must never be blocked by per-session import/read counters.
UPDATE settings SET value = '0'     WHERE key = 'ai_budget_session_imports';
UPDATE settings SET value = '0'     WHERE key = 'ai_budget_session_reads';
UPDATE settings SET value = '10000' WHERE key = 'ai_daily_budget';
UPDATE settings SET value = '1000'  WHERE key = 'max_photos_per_session';
