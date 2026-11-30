-- The WhatsApp Developer API (v1), with QR linking and replies.
--
-- Until now the shop sent through the old api.php: a key and a number in the body, no way
-- to link a phone except in somebody else's panel, and nowhere for replies to arrive — the
-- whatsapp_inbound table has been sitting empty because no address existed to post to.
--
-- These settings are the new path. The old api.php settings are left exactly as they are,
-- and `wa_provider` decides which is used, so switching back is one dropdown.
INSERT IGNORE INTO `settings` (`group_key`,`setting_key`,`setting_value`,`is_encrypted`) VALUES
  ('whatsapp','wa_provider','legacy',0),
  ('whatsapp','wa_api_base','https://bulk.akdwk.in/api/v1/',0),
  ('whatsapp','wa_master_key','',1),
  ('whatsapp','wa_webhook_registered','0',0);

-- Replies arrive at /wa-hook/<secret>, so the secret has to exist before a number is
-- linked. One is made here for shops that never pressed "regenerate".
UPDATE `settings`
   SET `setting_value` = LOWER(CONCAT(HEX(RANDOM_BYTES(16))))
 WHERE `setting_key` = 'wa_webhook_secret' AND (`setting_value` IS NULL OR `setting_value` = '');

INSERT INTO `settings` (`group_key`,`setting_key`,`setting_value`,`is_encrypted`)
SELECT 'whatsapp','wa_webhook_secret', LOWER(CONCAT(HEX(RANDOM_BYTES(16)))), 0
 WHERE NOT EXISTS (SELECT 1 FROM `settings` WHERE `setting_key` = 'wa_webhook_secret');

-- Inbound is read newest-first and filtered by sender; both deserve an index now that
-- rows will actually arrive.
CREATE INDEX IF NOT EXISTS `idx_inbound_when` ON `whatsapp_inbound` (`created_at`);
CREATE INDEX IF NOT EXISTS `idx_inbound_from` ON `whatsapp_inbound` (`from_number`);
