ALTER TABLE `#__swjprojects_projects` ADD COLUMN `show_noauth` TINYINT NOT NULL DEFAULT 0 /** CAN FAIL **/;
SELECT `show_noauth` FROM `#__swjprojects_projects` LIMIT 0;
