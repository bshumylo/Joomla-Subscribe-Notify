-- Time the subscriber ticked the personal-data consent box (NULL for subscribers added before 2.2.0).
ALTER TABLE "#__newsletter_subscribers" ADD COLUMN "consent_at" timestamp without time zone NULL DEFAULT NULL;
