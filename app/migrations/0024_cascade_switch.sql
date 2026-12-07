PRAGMA foreign_keys=ON;
INSERT INTO settings(key, value) VALUES('sort_cascade_enabled','1') ON CONFLICT(key) DO NOTHING;
INSERT INTO settings(key, value) VALUES('ai_daily_vision_cap','30') ON CONFLICT(key) DO NOTHING;
