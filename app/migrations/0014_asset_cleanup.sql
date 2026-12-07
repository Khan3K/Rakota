PRAGMA foreign_keys=ON;

CREATE TRIGGER IF NOT EXISTS photos_asset_subjects_cleanup
AFTER DELETE ON photos
BEGIN
  DELETE FROM asset_subjects WHERE asset_id = OLD.id;
END;

CREATE TRIGGER IF NOT EXISTS photos_asset_locations_cleanup
AFTER DELETE ON photos
BEGIN
  DELETE FROM asset_locations WHERE asset_id = OLD.id;
END;
