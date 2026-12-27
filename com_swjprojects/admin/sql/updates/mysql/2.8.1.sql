ALTER TABLE `#__swjprojects_keys` ADD UNIQUE KEY `uniq_swjprojects_key` (`key`);
ALTER TABLE `#__swjprojects_keys` DROP INDEX `idx_key` /** CAN FAIL **/;
