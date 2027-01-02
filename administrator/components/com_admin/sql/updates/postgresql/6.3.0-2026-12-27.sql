INSERT INTO "#__action_log_config" (
  "type_title",
  "type_alias",
  "id_holder",
  "title_holder",
  "table_name",
  "text_prefix"
)
SELECT * FROM (
  SELECT
    'extension' AS "type_title",
    'com_installer.manage' AS "type_alias",
    'extension_id' AS "id_holder",
    'name' AS "title_holder",
    '#__extensions' AS "table_name",
    'PLG_ACTIONLOG_JOOMLA' AS "text_prefix"
) AS "tmp"
WHERE NOT EXISTS (
  SELECT 1 FROM "#__action_log_config" WHERE "type_alias" = 'com_installer.manage'
);

INSERT INTO "#__action_log_config" (
  "type_title",
  "type_alias",
  "id_holder",
  "title_holder",
  "table_name",
  "text_prefix"
)
SELECT * FROM (
  SELECT
    'updatesite' AS "type_title",
    'com_installer.updatesites' AS "type_alias",
    'update_site_id' AS "id_holder",
    'name' AS "title_holder",
    '#__update_sites' AS "table_name",
    'PLG_ACTIONLOG_JOOMLA' AS "text_prefix"
) AS "tmp"
WHERE NOT EXISTS (
  SELECT 1 FROM "#__action_log_config" WHERE "type_alias" = 'com_installer.updatesites'
);