/*
 * @package       SW JProjects
 * @version    2.6.2
 * @author     Sergey Tolkachyov
 * @copyright  Copyright (c) 2018 - 2025 Sergey Tolkachyov. All rights reserved.
 * @license    GNU/GPL license: https://www.gnu.org/copyleft/gpl.html
 * @link          https://web-tolk.ru
 */

CREATE TABLE IF NOT EXISTS `#__swjprojects_versions`
(
    `id`             int(11)                                                NOT NULL AUTO_INCREMENT,
    `major`          int(10)                                                NOT NULL DEFAULT 0,
    `minor`          int(10)                                                NOT NULL DEFAULT 0,
    `patch`          int(10)                                                NOT NULL DEFAULT 0,
    `hotfix`         int(10)                                                NOT NULL DEFAULT 0,
    `tag`            varchar(100)                                           NOT NULL DEFAULT '',
    `stability`      int(10)                                                NOT NULL DEFAULT 0,
    `alias`          varchar(400) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
    `stage`          int(10)                                                NOT NULL DEFAULT 0,
    `state`          tinyint(3)                                             NOT NULL DEFAULT 0,
    `project_id`     int(11)                                                NOT NULL DEFAULT 0,
    `access`         int(11)                                                NOT NULL DEFAULT 0,
    `date`           datetime                                               NULL,
    `joomla_version` varchar(100)                                           NOT NULL DEFAULT '',
    `params`         text                                                   NULL,
    `downloads`      int(10)                                                NOT NULL DEFAULT 0,
    PRIMARY KEY `id` (`id`),
    KEY `idx_version` (`major`, `minor`, `patch`, `stability`, `stage`),
    KEY `idx_alias` (`alias`(191)),
    KEY `idx_state` (`state`),
    KEY `idx_project_id` (`project_id`),
    KEY `idx_date` (`date`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci
    AUTO_INCREMENT = 0;

CREATE TABLE IF NOT EXISTS `#__swjprojects_projects`
(
    `id`                    int(11)                                                NOT NULL AUTO_INCREMENT,
    `element`               varchar(100)                                           NOT NULL DEFAULT '',
    `alias`                 varchar(400) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
    `state`                 tinyint(3)                                             NOT NULL DEFAULT 0,
    `catid`                 int(11)                                                NOT NULL DEFAULT 0,
    `access`                int(11)                                                NOT NULL DEFAULT 0,
    `additional_categories` text                                                   NULL,
    `show_noauth`           tinyint(1)                                             NOT NULL DEFAULT -1,
    `maintainer_id`         int(11)                                                NOT NULL DEFAULT 0,
    `download_type`         varchar(100)                                           NOT NULL DEFAULT 'free',
    `joomla`                text                                                   NULL,
    `urls`                  text                                                   NULL,
    `relations`             text                                                   NULL,
    `params`                text                                                   NULL,
    `ordering`              int(11)                                                NOT NULL DEFAULT 0,
    `hits`                  int(10)                                                NOT NULL DEFAULT 0,
    `visible`               INT(1)                                                 NOT NULL DEFAULT 1 COMMENT 'Is project visible or not in frontend',
    `update_server`         INT(1)                                                 NOT NULL DEFAULT 0 COMMENT 'Enable update server flag',
    PRIMARY KEY `id` (`id`),
    KEY `idx_element` (`element`(100)),
    KEY `idx_download` (`download_type`(100)),
    KEY `idx_alias` (`alias`(191)),
    KEY `idx_state` (`state`),
    KEY `idx_catid` (`catid`),
    KEY `idx_maintainer_id` (`maintainer_id`),
    KEY `idx_ordering` (`ordering`),
    KEY `idx_hits` (`hits`),
    KEY `idx_visible` (`visible`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci
    AUTO_INCREMENT = 0;

CREATE TABLE IF NOT EXISTS `#__swjprojects_keys`
(
    `id`          int(11)             NOT NULL AUTO_INCREMENT,
    `key`         varchar(100) BINARY NOT NULL DEFAULT '',
    `note`        varchar(255)        NOT NULL DEFAULT '',
    `email`       varchar(100)        NOT NULL DEFAULT '',
    `order`       varchar(100)        NOT NULL DEFAULT '',
    `user`        int(10) unsigned    NOT NULL DEFAULT 0,
    `projects`    varchar(100)        NOT NULL DEFAULT '',
    `date_start`  datetime            NULL,
    `date_end`    datetime            NULL,
    `limit`       tinyint(3)          NOT NULL DEFAULT 0,
    `limit_count` int(11)             NOT NULL DEFAULT 0,
    `state`       tinyint(3)          NOT NULL DEFAULT 0,
    `plugins`     mediumtext,
    `domain`      text                         DEFAULT NULl,
    PRIMARY KEY `id` (`id`),
    UNIQUE KEY `uniq_swjprojects_key` (`key`),
    KEY `idx_email` (`email`(100)),
    KEY `idx_order` (`order`(100)),
    KEY `idx_user` (`user`),
    KEY `idx_projects` (`projects`),
    KEY `idx_state` (`state`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci
    AUTO_INCREMENT = 0;

CREATE TABLE IF NOT EXISTS `#__swjprojects_documentation`
(
    `id`         int(11)                                                NOT NULL AUTO_INCREMENT,
    `alias`      varchar(400) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
    `state`      tinyint(3)                                             NOT NULL DEFAULT 0,
    `project_id` int(11)                                                NOT NULL DEFAULT 0,
    `access`     int(11)                                                NOT NULL DEFAULT 0,
    `params`     text                                                   NULL,
    `ordering`   int(11)                                                NOT NULL DEFAULT 0,
    PRIMARY KEY `id` (`id`),
    KEY `idx_alias` (`alias`(191)),
    KEY `idx_state` (`state`),
    KEY `idx_project` (`project_id`),
    KEY `idx_ordering` (`ordering`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci
    AUTO_INCREMENT = 0;

CREATE TABLE IF NOT EXISTS `#__swjprojects_maintainers`
(
    `id`               int(11)                                                NOT NULL AUTO_INCREMENT,
    `asset_id`         int(10) unsigned                                       NOT NULL DEFAULT 0,
    `alias`            varchar(400) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
    `state`            tinyint(3)                                             NOT NULL DEFAULT 0,
    `image`            varchar(255)                                           NOT NULL DEFAULT '',
    `website`          varchar(255)                                           NOT NULL DEFAULT '',
    `links`            text                                                   NULL,
    `params`           text                                                   NULL,
    `ordering`         int(11)                                                NOT NULL DEFAULT 0,
    `created`          datetime                                               NULL,
    `created_by`       int(10) unsigned                                       NOT NULL DEFAULT 0,
    `modified`         datetime                                               NULL,
    `modified_by`      int(10) unsigned                                       NOT NULL DEFAULT 0,
    `checked_out`      int(10) unsigned                                       NULL,
    `checked_out_time` datetime                                               NULL,
    PRIMARY KEY `id` (`id`),
    KEY `idx_alias` (`alias`(191)),
    KEY `idx_state` (`state`),
    KEY `idx_ordering` (`ordering`),
    KEY `idx_created_by` (`created_by`),
    KEY `idx_checked_out` (`checked_out`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci
    AUTO_INCREMENT = 0;

CREATE TABLE IF NOT EXISTS `#__swjprojects_categories`
(
    `id`        int(11)                                                NOT NULL AUTO_INCREMENT,
    `parent_id` int(11)                                                NOT NULL DEFAULT 0,
    `lft`       int(11)                                                NOT NULL DEFAULT 0,
    `rgt`       int(11)                                                NOT NULL DEFAULT 0,
    `level`     int(10)                                                NOT NULL DEFAULT 0,
    `path`      varchar(400)                                           NOT NULL DEFAULT '',
    `alias`     varchar(400) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
    `state`     tinyint(3)                                             NOT NULL DEFAULT 0,
    `access`    int(11)                                                NOT NULL DEFAULT 0,
    `params`    text                                                   NULL,
    PRIMARY KEY `id` (`id`),
    KEY `idx_left_right` (`lft`, `rgt`),
    KEY `idx_path` (`path`(100)),
    KEY `idx_alias` (`alias`(191)),
    KEY `idx_state` (`state`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci
    AUTO_INCREMENT = 0;

CREATE TABLE IF NOT EXISTS `#__swjprojects_translate_versions`
(
    `id`        int(11)    NOT NULL DEFAULT 0,
    `language`  char(7)    NOT NULL DEFAULT '',
    `changelog` mediumtext NULL,
    `metadata`  text       NULL,
    PRIMARY KEY (`id`, `language`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__swjprojects_translate_projects`
(
    `id`        int(11)      NOT NULL DEFAULT 0,
    `language`  char(7)      NOT NULL DEFAULT '',
    `title`     varchar(255) NOT NULL DEFAULT '',
    `introtext` text         NULL,
    `fulltext`  mediumtext   NULL,
    `gallery`   mediumtext   NULL,
    `payment`   mediumtext   NULL,
    `metadata`  TEXT         NULL,
    PRIMARY KEY (`id`, `language`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__swjprojects_translate_documentation`
(
    `id`        int(11)      NOT NULL DEFAULT 0,
    `language`  char(7)      NOT NULL DEFAULT '',
    `title`     varchar(255) NOT NULL DEFAULT '',
    `introtext` text         NULL,
    `fulltext`  mediumtext   NULL,
    `metadata`  text         NULL,
    PRIMARY KEY (`id`, `language`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__swjprojects_translate_maintainers`
(
    `id`          int(11)      NOT NULL DEFAULT 0,
    `language`    char(7)      NOT NULL DEFAULT '',
    `title`       varchar(255) NOT NULL DEFAULT '',
    `description` mediumtext   NULL,
    `metadata`    text         NULL,
    PRIMARY KEY (`id`, `language`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__swjprojects_translate_categories`
(
    `id`          int(11)      NOT NULL DEFAULT 0,
    `language`    char(7)      NOT NULL DEFAULT '',
    `title`       varchar(255) NOT NULL DEFAULT '',
    `description` mediumtext   NULL,
    `metadata`    text         NULL,
    PRIMARY KEY (`id`, `language`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__swjprojects_projects_categories`
(
    `project_id`  int(11) NOT NULL DEFAULT 0,
    `category_id` int(11) NOT NULL DEFAULT 0,
    PRIMARY KEY (`project_id`, `category_id`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

INSERT INTO `#__action_logs_extensions` (`extension`) VALUES ('com_swjprojects');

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
