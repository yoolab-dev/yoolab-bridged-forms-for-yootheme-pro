-- Kept on uninstall: they link each design (a module) to its plugin form.
CREATE TABLE IF NOT EXISTS "#__bfforms_definitions" (
    "id" integer NOT NULL,
    PRIMARY KEY ("id")
);

CREATE TABLE IF NOT EXISTS "#__bfforms_owners" (
    "provider" varchar(32) NOT NULL,
    "form_id" integer NOT NULL,
    "owner" varchar(64) NOT NULL,
    PRIMARY KEY ("provider", "form_id")
);
