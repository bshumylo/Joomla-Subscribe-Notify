CREATE TABLE IF NOT EXISTS "#__newsletter_subscribers" (
  "id" serial NOT NULL,
  "email" varchar(190) NOT NULL,
  "created" timestamp without time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
  "consent_at" timestamp without time zone NULL DEFAULT NULL,
  PRIMARY KEY ("id"),
  CONSTRAINT "#__newsletter_subscribers_idx_email" UNIQUE ("email")
);
