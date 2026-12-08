-- Site folders (unpacked websites / Claude artifacts) can be synced from a folder on the computer.
-- updated_at: when its files last changed (a sync); NULL = never changed since upload.
ALTER TABLE attachments ADD COLUMN updated_at DATETIME NULL;
