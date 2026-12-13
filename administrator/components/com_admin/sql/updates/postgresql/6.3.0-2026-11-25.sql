--
-- Table structure for table "#__autosave_drafts"
--

CREATE TABLE IF NOT EXISTS "#__autosave_drafts" (
  "id" bigserial NOT NULL,
  "draft_id" char(32) NOT NULL,
  "owner_id" integer NOT NULL,
  "context" varchar(255) NOT NULL,
  "target_id" varchar(255) DEFAULT NULL,
  "scope" text NOT NULL,
  "excluded_fields" text NOT NULL,
  "baseline_revision" varchar(64) DEFAULT NULL,
  "client_revision" bigint NOT NULL DEFAULT 0,
  "saved" smallint NOT NULL DEFAULT 0,
  "payload" text DEFAULT NULL,
  "changed_fields" text DEFAULT NULL,
  "payload_digest" char(64) DEFAULT NULL,
  "created" timestamp without time zone NOT NULL,
  "modified" timestamp without time zone NOT NULL,
  "expires" timestamp without time zone NOT NULL,
  PRIMARY KEY ("id"),
  CONSTRAINT "#__autosave_drafts_idx_draft_id" UNIQUE ("draft_id")
);
CREATE INDEX IF NOT EXISTS "#__autosave_drafts_idx_owner_id" ON "#__autosave_drafts" ("owner_id","context","target_id");
CREATE INDEX IF NOT EXISTS "#__autosave_drafts_idx_item" ON "#__autosave_drafts" ("context","target_id");
CREATE INDEX IF NOT EXISTS "#__autosave_drafts_idx_expires" ON "#__autosave_drafts" ("expires");

INSERT INTO "#__extensions" ("package_id", "name", "type", "element", "folder", "client_id", "enabled", "access", "protected", "locked", "manifest_cache", "params", "custom_data", "ordering", "state")
SELECT 0, 'plg_system_autosave', 'plugin', 'autosave', 'system', 0, 1, 1, 0, 1, '', '{}', '', 27, 0
WHERE NOT EXISTS (SELECT * FROM "#__extensions" e WHERE e."type" = 'plugin' AND e."element" = 'autosave' AND e."folder" = 'system' AND e."client_id" = 0);

INSERT INTO "#__extensions" ("package_id", "name", "type", "element", "folder", "client_id", "enabled", "access", "protected", "locked", "manifest_cache", "params", "custom_data", "ordering", "state")
SELECT 0, 'plg_task_autosave', 'plugin', 'autosave', 'task', 0, 1, 1, 0, 1, '', '{}', '', 10, 0
WHERE NOT EXISTS (SELECT * FROM "#__extensions" e WHERE e."type" = 'plugin' AND e."element" = 'autosave' AND e."folder" = 'task' AND e."client_id" = 0);

INSERT INTO "#__extensions" ("package_id", "name", "type", "element", "folder", "client_id", "enabled", "access", "protected", "locked", "manifest_cache", "params", "custom_data", "ordering", "state")
SELECT 0, 'plg_privacy_autosave', 'plugin', 'autosave', 'privacy', 0, 1, 1, 0, 1, '', '{}', '', 7, 0
WHERE NOT EXISTS (SELECT * FROM "#__extensions" e WHERE e."type" = 'plugin' AND e."element" = 'autosave' AND e."folder" = 'privacy' AND e."client_id" = 0);

-- add post-installation message for autosave
INSERT INTO "#__postinstall_messages" ("extension_id", "title_key", "description_key", "action_key", "language_extension", "language_client_id", "type", "action_file", "action", "condition_file", "condition_method", "version_introduced", "enabled")
SELECT "extension_id", 'PLG_SYSTEM_AUTOSAVE_POSTINSTALL_TITLE', 'PLG_SYSTEM_AUTOSAVE_POSTINSTALL_BODY', '', 'plg_system_autosave', 1, 'message', '', '', '', '', '6.3.0', 1 FROM "#__extensions" WHERE "name" = 'files_joomla'
AND NOT EXISTS (SELECT * FROM "#__postinstall_messages" m WHERE m."title_key" = 'PLG_SYSTEM_AUTOSAVE_POSTINSTALL_TITLE');
