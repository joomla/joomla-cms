--
-- Disable secondary categories by default on updated installations.
--

UPDATE `#__extensions`
SET `params` = JSON_SET(`params`, '$.secondary_categories_enabled', '0')
WHERE `element` = 'com_content'
  AND `type` = 'component'
  AND JSON_EXTRACT(`params`, '$.secondary_categories_enabled') IS NULL;

UPDATE `#__extensions`
SET `params` = JSON_SET(`params`, '$.secondary_categories_enabled', '0')
WHERE `element` = 'com_contact'
  AND `type` = 'component'
  AND JSON_EXTRACT(`params`, '$.secondary_categories_enabled') IS NULL;

UPDATE `#__extensions`
SET `params` = JSON_SET(`params`, '$.secondary_categories_enabled', '0')
WHERE `element` = 'com_banners'
  AND `type` = 'component'
  AND JSON_EXTRACT(`params`, '$.secondary_categories_enabled') IS NULL;

UPDATE `#__extensions`
SET `params` = JSON_SET(`params`, '$.secondary_categories_enabled', '0')
WHERE `element` = 'com_newsfeeds'
  AND `type` = 'component'
  AND JSON_EXTRACT(`params`, '$.secondary_categories_enabled') IS NULL;
