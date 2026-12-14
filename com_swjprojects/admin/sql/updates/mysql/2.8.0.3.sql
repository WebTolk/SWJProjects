CREATE TABLE IF NOT EXISTS `#__swjprojects_project_relations`
(
    `project_id` int(11) NOT NULL,
    `group_key` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (`project_id`),
    KEY `idx_group_key` (`group_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__swjprojects_relation_state`
(
    `id` tinyint NOT NULL,
    `legacy` tinyint NOT NULL DEFAULT 0,
    `backup` longtext NULL,
    `fingerprint` char(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `#__swjprojects_relation_state` (`id`, `legacy`)
SELECT 1, EXISTS(
    SELECT 1 FROM `#__swjprojects_projects`
    WHERE `relations` IS NOT NULL AND TRIM(`relations`) NOT IN ('', '{}', '[]')
);
