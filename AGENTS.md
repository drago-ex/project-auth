# Agent Guide

`drago-ex/project-auth` (type drago-tools-resource, PHP >=8.3 <9, `migration-priority` 10): users, sign-in,
sign-up, password recovery, email verification, user roles and `bin/create-user`. The workspace rules are in
`../AGENTS.md`; dependencies are in `composer.json`.

## Layout
- `migrations/`: `001_users.sql` (`ALTER TABLE users` of project-permission, whose migrations run first (priority 5):
  makes the base `email` NOT NULL, adds `password`, `token`, `verified_at`), `002_user_tokens.sql`. The base `users(id, username
  VARCHAR(255), email NULL UNIQUE)` and `user_roles` belong to project-permission, so another sign-in (project-keycloak) uses the same
  roles; the sign-up keeps the name at 50 characters (`UserEntity::ColumnUsernameSize`).
- `resources/app/Model/User`: `UserAuthenticator`, `UserRepository`, `UserTokenRepository`, entities.
- `resources/app/Presentation/Sign`: `SignPresenter`, factories, `PasswordPolicy`, `SignInLimiter`,
  `Recovery/`, `Verification/`, `Email/`, `conf.neon`, `acl.neon`, `Translate/cs.neon`.
- `resources/app/Presentation/Accessory`: `RequireLogged`. The sign-in layout imports the brand of drago-ui
  (`Accessory/Widget/@brand.latte`, required for it), which project-settings replaces with the name of the website.
- `resources/backend/acl.neon`: the administrator-only `Backend:Admin`, installed by `replace` (`replace-once`,
  priority 100) over the open `Admin/acl.neon` of project-backend (a `copy` would be skipped, the file exists);
  `resources/backend/permission-acl.neon` the same for `Backend:Permission` over the open `Permission/acl.neon` of
  project-permission (its `permissionLabels` kept equal), because with a sign-in a guest must not give roles.
  The administration closes when the sign-in comes; project-backend stays open so it works alone.
- `resources/assets/sign-in.js` + `.scss`: an own Vite entry; `package.json` (with `name`) brings its npm
  dependencies through `npm-loader.js` of drago-ex/project.
- The sign pages are the compostrap module `auth` (`@layout.latte`: `auth-page`, `auth-top` with the brand, the theme toggle and the language
  dropdown [`Sign/@auth-lang.latte`: `Accessory/Widget/@nav-lang.latte` of drago-ui with the text button of the auth frame, the names in their own language], `auth-card auth-card-split` with the visual, `main.auth-body` = the snippet `content`,
  `auth-footer`); the links under a form are plain `a.ajax` in `auth-links`. The signals of the recovery that change
  something (`resendRecovery` sends an e-mail, `changeRecoveryEmail` drops the code) accept only POST
  (`#[Requires(methods: 'POST', ajax: true)]`, Nette best-practices/post-links): they are
  `button.btn.btn-link.p-0.border-0` with `form="postForm"` (the helper form at the top of `@layout.latte`) and
  `data-btn-submit`, so they look like the links next to them and `SubmitDisableHandler` of drago-ui stops a second click. A new password (sign-up, recovery) is written in the template with
  the strength meter (`strength-bar` + `strength-text`), not by the `password-toggle` define of drago-ex/form; the names of the levels and
  `PasswordPolicy::MinLength` are data attributes of the body (`data-strength-*`), which `sign-in.js` passes to `Strength.init()` (a presenter has
  no translate method and Latte no JSON filter here). The recovery code is the `otp-input` (`div.otp.otp-sm.otp-fill`, the height of the button, around the `token` input with
  `maxlength` 6); `OtpInput.update()` runs after every snippet update, because the steps are redrawn. The meter only helps, the rules stay in
  `PasswordPolicy`.
- `bin/create-user`, `tests/`.

## How it works
- `tests/bootstrap.php` autoloads `resources/app`. Files of project-front and project-backend come into this
  repository only by `drago-install --dev` and must not be committed.
- Rate limits: `Drago\Utils\RateLimiter` of drago-ex/utils (cache; registered as a service in `Sign/conf.neon`, which
  project-account uses too), limits defined in `SignInLimiter` and `Recovery\RecoveryLimiter`.
- Password recovery: `Recovery\SessionService` keeps the hashed code and the attempts;
  `RecoveryFactory::changePassword()` must keep the check that the code was verified. A password change
  generates a new user token, which ends the other sessions.
- After sign-in the user goes to `SignPresenter::SignedInDestination` (`:Backend:Admin:`) when the ACL allows it
  (`Drago\Permission\PrivilegeResolver::isAllowed()` with the action of the page as the privilege, `default`; unknown resource denied; allowed without an authorizator), otherwise
  to `FallbackDestination` (`:Front:Home:`), so a role without the dashboard gets no 403.
- No `class_exists()` checks for optional packages such as project-account; the package stays independent.
- Every account email goes through `Sign\Email\EmailSender` with `Email/@email.latte`; a failed send is logged and
  the action continues, so the answer never tells whether an address is registered.
- The layout `@email.latte` has the Netis logo `Email/logo.png` in its header (a PNG of `www/favicon.svg`: email
  clients do not show SVG), embedded by `setHtmlBody($html, __DIR__)` of `EmailSender`, so no client downloads it.
  Codes (block `code`, the recovery code) and email addresses (`{include email-badge, text: …}`) are light badges in
  the colors of `badge badge-subtle theme-primary` of compostrap, written out (no CSS variables in email clients);
  a code is not a button (user's wish: the blue box looked clickable). The button is the primary color of compostrap.
  A text with an address in a badge splits its translation at `%s` (`|translate`), because a parameter of `|translate` would
  escape the badge.
- Sign-up with a registered address and verification on: `VerificationService::alreadyRegistered()` emails the
  owner (at most 3 per address and hour) and the form answers like a success; without verification the form says
  the address is used. The resend-confirmation link is shown only after the right password of an unconfirmed
  account (`SignTemplate::$notConfirmed`); `Sign:verification` stays reachable directly.
- `RequireLogged` redirects to the sign-in with a `backlink` stored only for a plain GET page without a signal, so
  a link with a signal (e.g. delete) sent to a signed-out admin is never replayed after sign-in. drago-ex/permission's
  `Authorization` trait does the same.
- Roles: `user_roles` of project-permission stores role NAMES (the base roles live in the ACL neon of
  drago-ex/permission, custom ones in project-permission). `UserRoleRepository` of project-permission
  (`App\Model\User`) reads them and `addRole()` inserts with IGNORE. `UserAuthenticator::getRoles()` (sign-in and
  `wakeupIdentity()`) drops roles the authorizator does not know and falls back to `Role::User`, because an empty
  list would deny even `Account`; sign-up writes no row.
- `bin/create-user` gives `admin` with `--admin` (anywhere among the arguments), otherwise no role.
  `bin/project-setup` of drago-ex/project calls it after asking for the administrator.

## Commands
```bash
composer phpstan
composer tester
```
