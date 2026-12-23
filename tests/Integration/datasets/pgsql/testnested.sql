DROP TABLE IF EXISTS "#__testnested";
CREATE TABLE "#__testnested" (
  "id" bigint NOT NULL,
  "parent_id" bigint DEFAULT 0 NOT NULL,
  "lft" bigint DEFAULT 0 NOT NULL,
  "rgt" bigint DEFAULT 0 NOT NULL,
  "level" integer DEFAULT 0 NOT NULL,
  "alias" varchar(100) DEFAULT '' NOT NULL,
  "path" varchar(400) DEFAULT '' NOT NULL,
  "published" smallint DEFAULT 1 NOT NULL,
  PRIMARY KEY ("id")
);
