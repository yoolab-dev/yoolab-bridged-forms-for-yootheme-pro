-- Kept on uninstall: they link each design (a module) to its plugin form.
CREATE TABLE IF NOT EXISTS `#__bfforms_definitions` (
    `id` int NOT NULL COMMENT 'Module holding the design',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__bfforms_owners` (
    `provider` varchar(32) NOT NULL,
    `form_id` int NOT NULL,
    `owner` varchar(64) NOT NULL COMMENT 'Form key of the layout allowed to write the form',
    PRIMARY KEY (`provider`, `form_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

-- How often each form was sent in the last minutes (rate limit).
CREATE TABLE IF NOT EXISTS `#__bfforms_limits` (
    `bucket` varchar(64) NOT NULL COMMENT 'Hash of what is counted; no address in clear',
    `hits` int NOT NULL,
    `expires` bigint NOT NULL COMMENT 'End of the window, Unix time',
    PRIMARY KEY (`bucket`),
    KEY `idx_expires` (`expires`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
