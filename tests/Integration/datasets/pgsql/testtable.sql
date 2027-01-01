DROP TABLE IF EXISTS "#__testtable";
CREATE TABLE IF NOT EXISTS "#__testtable" (
   "id" serial NOT NULL,
   "title" varchar(100) NOT NULL DEFAULT '',
   "asset_id" bigint NOT NULL DEFAULT 0,
   "hits" bigint NOT NULL DEFAULT 0,
   "checked_out" integer,
   "checked_out_time" timestamp without time zone,
   "published" smallint NOT NULL DEFAULT 0,
   "publish_up" timestamp without time zone,
   "publish_down" timestamp without time zone,
   "ordering" bigint NOT NULL DEFAULT 0,
   "params" text NOT NULL,
   PRIMARY KEY ("id")
);

DROP TABLE IF EXISTS "#__testtable_composite";
CREATE TABLE IF NOT EXISTS "#__testtable_composite" (
   "type_id" integer NOT NULL,
   "item_id" integer NOT NULL,
   "title" varchar(100) NOT NULL DEFAULT '',
   "asset_id" bigint NOT NULL DEFAULT 0,
   "hits" bigint NOT NULL DEFAULT 0,
   "checked_out" integer,
   "checked_out_time" timestamp without time zone,
   "published" smallint NOT NULL DEFAULT 0,
   "ordering" bigint NOT NULL DEFAULT 0,
   PRIMARY KEY ("type_id", "item_id")
);

DROP TABLE IF EXISTS "#__testtable_alias";
CREATE TABLE IF NOT EXISTS "#__testtable_alias" (
   "id" serial NOT NULL,
   "title" varchar(100) NOT NULL DEFAULT '',
   "views" bigint NOT NULL DEFAULT 0,
   "locked_by" integer,
   "locked_time" timestamp without time zone,
   "state" smallint NOT NULL DEFAULT 0,
   "sort" bigint NOT NULL DEFAULT 0,
   PRIMARY KEY ("id")
);
