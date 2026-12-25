CREATE TABLE IF NOT EXISTS "#__newsletter_subscribers" (
  "id" serial NOT NULL,
  "email" varchar(190) NOT NULL,
  "created" timestamp without time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
  "consent_at" timestamp without time zone NULL DEFAULT NULL,
  "confirmed" smallint NOT NULL DEFAULT 1,
  "token" varchar(64) NULL DEFAULT NULL,
  "requested_at" timestamp without time zone NULL DEFAULT NULL,
  CONSTRAINT "#__newsletter_subscribers_idx_token" UNIQUE ("token"),
  PRIMARY KEY ("id"),
  CONSTRAINT "#__newsletter_subscribers_idx_email" UNIQUE ("email")
);
