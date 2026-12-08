-- HTML pages and zipped HTML sites attached to tasks.
--   site_entry:  for a .zip that holds a website, the page to open (e.g. index.html); its files are
--                unpacked next to the zip in {stored_name}.site/
--   view_token:  random key in the URL the in-app viewer loads the page and its pictures/videos from
--   share_token: random key of the public share link (no sign-in, no LeanPM bar); NULL = not shared
ALTER TABLE attachments ADD COLUMN site_entry VARCHAR(255) NULL;
ALTER TABLE attachments ADD COLUMN view_token CHAR(32) NULL;
ALTER TABLE attachments ADD COLUMN share_token CHAR(32) NULL;
CREATE UNIQUE INDEX attachments_view_token ON attachments (view_token);
CREATE UNIQUE INDEX attachments_share_token ON attachments (share_token);
