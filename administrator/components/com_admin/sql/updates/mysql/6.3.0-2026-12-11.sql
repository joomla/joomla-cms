ALTER TABLE `#__users` ADD COLUMN `resetToken` varchar(255) NOT NULL DEFAULT '' COMMENT 'Hashed password reset token' AFTER `authProvider` /** CAN FAIL **/;
ALTER TABLE `#__users` ADD COLUMN `resetTokenTime` datetime COMMENT 'Date the password reset token was created' AFTER `resetToken` /** CAN FAIL **/;

-- Move pending password reset tokens (password hashes) out of the activation column.
-- Registration activation tokens are 32 character MD5 hashes and are not affected.
UPDATE `#__users`
   SET `resetToken` = `activation`, `resetTokenTime` = UTC_TIMESTAMP(), `activation` = ''
 WHERE `activation` LIKE '$2y$%' OR `activation` LIKE '$argon2%';
