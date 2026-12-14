-- Joomla MySQL drivers used both sentinel values for an unset calendar.
UPDATE `#__swjprojects_keys` SET `date_start` = NULL
WHERE CAST(`date_start` AS CHAR) IN ('0000-00-00 00:00:00', '1000-01-01 00:00:00');

UPDATE `#__swjprojects_keys` SET `date_end` = NULL
WHERE CAST(`date_end` AS CHAR) IN ('0000-00-00 00:00:00', '1000-01-01 00:00:00');
