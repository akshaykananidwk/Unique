-- The v1 device gets its own setting.
--
-- wa_session_id belongs to the old api.php, where it holds a plain phone number. The v1
-- code read the same setting, so a shop that had ever used the old API handed a phone
-- number to device_status.php and got back "No device with this session_id on your
-- account" — on a screen that then offered to fix the webhook, which failed for the same
-- reason and blamed the internet.
--
-- wa_device_id is the v1 device and nothing else. A value already there that looks like a
-- v1 id (they start "user_") is moved across; a phone number is left where it belongs.
INSERT IGNORE INTO `settings` (`group_key`,`setting_key`,`setting_value`,`is_encrypted`)
VALUES ('whatsapp','wa_device_id','',0);

UPDATE `settings` d
  JOIN `settings` s ON s.`setting_key` = 'wa_session_id'
   SET d.`setting_value` = s.`setting_value`
 WHERE d.`setting_key` = 'wa_device_id'
   AND (d.`setting_value` IS NULL OR d.`setting_value` = '')
   AND s.`setting_value` LIKE 'user\\_%';

-- A device that was never really linked has nothing registered either.
UPDATE `settings` SET `setting_value` = '0'
 WHERE `setting_key` = 'wa_webhook_registered'
   AND NOT EXISTS (SELECT 1 FROM (SELECT `setting_value` v FROM `settings`
                                   WHERE `setting_key` = 'wa_device_id') x WHERE x.v <> '');
