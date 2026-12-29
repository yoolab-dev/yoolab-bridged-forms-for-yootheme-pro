-- How often each form was sent in the last minutes (rate limit).
CREATE TABLE IF NOT EXISTS "#__bfforms_limits" (
    "bucket" varchar(64) NOT NULL,
    "hits" integer NOT NULL,
    "expires" bigint NOT NULL,
    PRIMARY KEY ("bucket")
);

CREATE INDEX IF NOT EXISTS "#__bfforms_limits_idx_expires" ON "#__bfforms_limits" ("expires");
