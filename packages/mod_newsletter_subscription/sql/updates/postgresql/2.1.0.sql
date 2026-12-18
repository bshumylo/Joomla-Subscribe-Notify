-- 2.0.0 created this table from the install script; create it here if that script never ran.
CREATE TABLE IF NOT EXISTS "#__newsletter_subscribers" (
  "id" serial NOT NULL,
  "email" varchar(190) NOT NULL,
  "created" timestamp without time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY ("id"),
  CONSTRAINT "#__newsletter_subscribers_idx_email" UNIQUE ("email")
);
