ALTER TABLE `#__swjprojects_categories` ADD COLUMN `access` INT NOT NULL DEFAULT 0 /** CAN FAIL **/;
ALTER TABLE `#__swjprojects_projects` ADD COLUMN `access` INT NOT NULL DEFAULT 0 /** CAN FAIL **/;
ALTER TABLE `#__swjprojects_versions` ADD COLUMN `access` INT NOT NULL DEFAULT 0 /** CAN FAIL **/;
ALTER TABLE `#__swjprojects_documentation` ADD COLUMN `access` INT NOT NULL DEFAULT 0 /** CAN FAIL **/;

-- Joomla may resume after an earlier ADD. Verify every required column before advancing the schema version.
SELECT c.access, p.access, v.access, d.access
FROM `#__swjprojects_categories` AS c, `#__swjprojects_projects` AS p,
     `#__swjprojects_versions` AS v, `#__swjprojects_documentation` AS d
LIMIT 0;
