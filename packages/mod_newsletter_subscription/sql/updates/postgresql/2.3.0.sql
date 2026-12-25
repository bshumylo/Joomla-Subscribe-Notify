-- Double opt-in and personal unsubscribe links. Existing subscribers stay confirmed.
ALTER TABLE "#__newsletter_subscribers" ADD COLUMN "confirmed" smallint NOT NULL DEFAULT 1;
ALTER TABLE "#__newsletter_subscribers" ADD COLUMN "token" varchar(64) NULL DEFAULT NULL;
ALTER TABLE "#__newsletter_subscribers" ADD COLUMN "requested_at" timestamp without time zone NULL DEFAULT NULL;
ALTER TABLE "#__newsletter_subscribers" ADD CONSTRAINT "#__newsletter_subscribers_idx_token" UNIQUE ("token");
