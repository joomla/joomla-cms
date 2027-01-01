DROP TABLE IF EXISTS `#__testtable`;
CREATE TABLE IF NOT EXISTS `#__testtable` (
   `id` int unsigned NOT NULL AUTO_INCREMENT,
   `title` varchar(100) NOT NULL DEFAULT '',
   `asset_id` int NOT NULL DEFAULT 0,
   `hits` int NOT NULL DEFAULT 0,
   `checked_out` int unsigned,
   `checked_out_time` datetime,
   `published` tinyint NOT NULL DEFAULT 0,
   `publish_up` datetime,
   `publish_down` datetime,
   `ordering` int NOT NULL DEFAULT 0,
   `params` text NOT NULL,
   PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `#__testtable_composite`;
CREATE TABLE IF NOT EXISTS `#__testtable_composite` (
   `type_id` int unsigned NOT NULL,
   `item_id` int unsigned NOT NULL,
   `title` varchar(100) NOT NULL DEFAULT '',
   `asset_id` int NOT NULL DEFAULT 0,
   `hits` int NOT NULL DEFAULT 0,
   `checked_out` int unsigned,
   `checked_out_time` datetime,
   `published` tinyint NOT NULL DEFAULT 0,
   `ordering` int NOT NULL DEFAULT 0,
   PRIMARY KEY (`type_id`, `item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `#__testtable_alias`;
CREATE TABLE IF NOT EXISTS `#__testtable_alias` (
   `id` int unsigned NOT NULL AUTO_INCREMENT,
   `title` varchar(100) NOT NULL DEFAULT '',
   `views` int NOT NULL DEFAULT 0,
   `locked_by` int unsigned,
   `locked_time` datetime,
   `state` tinyint NOT NULL DEFAULT 0,
   `sort` int NOT NULL DEFAULT 0,
   PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
