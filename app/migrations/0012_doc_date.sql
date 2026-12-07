PRAGMA foreign_keys=ON;

ALTER TABLE photos ADD COLUMN doc_date TEXT;
ALTER TABLE photos ADD COLUMN orig_name TEXT;
