--
--  Database users
-- ---------------
-- The table users (id, username, email) comes from drago-ex/project-permission, whose migrations run first; the
-- sign-in adds its own columns. Password hashes other than bcrypt (e.g. Argon2, or a future PASSWORD_DEFAULT) are
-- longer than 60 characters. The email is NULL in the base; every account of this package has one (the sign-up and
-- create-user require it), so it is made NOT NULL here.
-- verified_at is set once the email address is confirmed (or right away without verification).
ALTER TABLE users
    MODIFY email VARCHAR(254) NOT NULL,
    ADD password VARCHAR(255) NOT NULL,
    ADD token VARCHAR(32) NOT NULL,
    ADD verified_at DATETIME NULL;
