--
-- Disable secondary categories by default on updated installations.
--

UPDATE "#__extensions"
SET "params" = jsonb_set("params"::jsonb, '{secondary_categories_enabled}', '0', true)
WHERE "element" = 'com_content'
  AND "type" = 'component'
  AND "params"::jsonb->>'secondary_categories_enabled' IS NULL;

UPDATE "#__extensions"
SET "params" = jsonb_set("params"::jsonb, '{secondary_categories_enabled}', '0', true)
WHERE "element" = 'com_contact'
  AND "type" = 'component'
  AND "params"::jsonb->>'secondary_categories_enabled' IS NULL;

UPDATE "#__extensions"
SET "params" = jsonb_set("params"::jsonb, '{secondary_categories_enabled}', '0', true)
WHERE "element" = 'com_banners'
  AND "type" = 'component'
  AND "params"::jsonb->>'secondary_categories_enabled' IS NULL;

UPDATE "#__extensions"
SET "params" = jsonb_set("params"::jsonb, '{secondary_categories_enabled}', '0', true)
WHERE "element" = 'com_newsfeeds'
  AND "type" = 'component'
  AND "params"::jsonb->>'secondary_categories_enabled' IS NULL;
