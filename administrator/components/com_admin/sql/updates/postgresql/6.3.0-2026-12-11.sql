ALTER TABLE "#__users" ADD COLUMN "resetToken" varchar(255) DEFAULT '' NOT NULL /** CAN FAIL **/;
ALTER TABLE "#__users" ADD COLUMN "resetTokenTime" timestamp without time zone /** CAN FAIL **/;

COMMENT ON COLUMN "#__users"."resetToken" IS 'Hashed password reset token';
COMMENT ON COLUMN "#__users"."resetTokenTime" IS 'Date the password reset token was created';

-- Move pending password reset tokens (password hashes) out of the activation column.
-- Registration activation tokens are 32 character MD5 hashes and are not affected.
UPDATE "#__users"
   SET "resetToken" = "activation", "resetTokenTime" = (CURRENT_TIMESTAMP AT TIME ZONE 'UTC'), "activation" = ''
 WHERE "activation" LIKE '$2y$%' OR "activation" LIKE '$argon2%';
