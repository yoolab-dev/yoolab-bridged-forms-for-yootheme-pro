-- How often each form was sent in the last minutes (rate limit).
CREATE TABLE IF NOT EXISTS `#__bfforms_limits` (
    `bucket` varchar(64) NOT NULL COMMENT 'Hash of what is counted; no address in clear',
    `hits` int NOT NULL,
    `expires` bigint NOT NULL COMMENT 'End of the window, Unix time',
    PRIMARY KEY (`bucket`),
    KEY `idx_expires` (`expires`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
