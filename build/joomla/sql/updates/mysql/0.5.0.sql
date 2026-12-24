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
