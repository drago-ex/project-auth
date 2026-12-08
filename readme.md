# Drago Project Auth

Users of Drago Project: sign-in, sign-up, password recovery and email verification, with rate limits, account
emails, user roles and a command to create users.

[![PHP version](https://badge.fury.io/ph/drago-ex%2Fproject-auth.svg)](https://badge.fury.io/ph/drago-ex%2Fproject-auth)
[![Tests](https://github.com/drago-ex/project-auth/actions/workflows/tests.yml/badge.svg)](https://github.com/drago-ex/project-auth/actions/workflows/tests.yml)
[![Coding Style](https://github.com/drago-ex/project-auth/actions/workflows/coding-style.yml/badge.svg)](https://github.com/drago-ex/project-auth/actions/workflows/coding-style.yml)

## Requirements

- PHP >= 8.3, < 9
- MySQL or MariaDB
- [Drago Project](https://github.com/drago-ex/project)
- [Project Permission](https://github.com/drago-ex/project-permission)

## Installation

```bash
composer require drago-ex/project-auth
```

[Project Tools](https://github.com/drago-ex/project-tools) copies the files of the package into the project,
where you adapt them. The sign-in pages have their own entry point `assets/sign-in.js`; its npm dependencies
([compostrap](https://github.com/compostrap/compostrap), Bootstrap Icons) are installed by `npm install` of the
project, then build the assets again (`npm run vite:build`). The pages are the sign-in pages of compostrap: a new
password shows its strength while it is typed and the recovery code is typed into six slots.

## Database

The connection is `local/db.neon` of the project; [Docker Database](https://github.com/drago-ex/project-docker-db)
adds the database and this file. The table `users` and the roles of users (`user_roles`) come from
[Project Permission](https://github.com/drago-ex/project-permission), whose migrations run first; the migrations of
this package make the email of `users` required and add the password and the confirmation and create the table `user_tokens`:

```bash
php vendor/bin/migration db:migrate --packages
```

Then create the administrator, without whom nobody can sign in to the administration (see [Users](#users)):

```bash
php vendor/bin/create-user <username> <email> <password> --admin
```

`bin/project-setup` of Drago Project does both steps for you: it runs the migrations and, in a terminal, asks for
the administrator.

## Configuration

`app/Presentation/Sign/conf.neon`:
- `authMailFrom`: sender of the account emails, an address of your domain
- `authRequireEmailVerification`: a new account confirms its email address by a link (default `true`)
- `mail`: the SMTP connection

After signing in, the user goes to the administration (`:Backend:Admin:`), or to the front page (`:Front:Home:`)
when the ACL does not allow the administration to them; change it by the constants `SignedInDestination` and
`FallbackDestination` of `Sign/SignPresenter.php`.

## Users

Create a user from the console; the email and the password are checked, `--admin` gives the role `admin`:

```bash
php vendor/bin/create-user <username> <email> <password> [--admin]
```

The roles of users are stored by name in `user_roles` of
[Project Permission](https://github.com/drago-ex/project-permission) (`admin` or a custom role), where the
administration sets them; a user may have more roles. A user without a role is `user`, roles the ACL does not know
are left out on sign-in. A role can be given in code:

```php
$userRoleRepository->addRole($userId, Drago\Permission\Role::Admin); // App\Model\User\UserRoleRepository
```

Require a signed-in user in a presenter; a visitor goes to the sign-in and back to the requested page:

```php
use App\Presentation\Accessory\RequireLogged;
use Nette\Application\UI\Presenter;

final class SecurePresenter extends Presenter
{
	use RequireLogged;
}
```

## Security

- Passwords are hashed by `Nette\Security\Passwords`; the rules are in `Sign/PasswordPolicy` (at least 12 characters).
- Sign-in, sign-up and password recovery do not reveal whether an email has an account.
- Changing or recovering the password signs the user out of all other sessions.
- Recovery codes and confirmation links are stored hashed, expire and work only once.

Attempts are limited in the application cache (clearing `temp/cache` resets them):

| Action | Limit |
|---|---|
| Sign-in | 10 failed attempts per email and 30 per IP address in 15 minutes |
| Registration | 10 attempts per IP address in an hour |
| Password recovery | 5 requests per email and 20 per IP address in an hour, 10 wrong codes in 15 minutes |
| New confirmation link | 3 requests per email and 10 per IP address in an hour |

Behind a reverse proxy set `http: proxy:`, otherwise the per-IP limits apply to the proxy address.

## Emails

The email templates are in `Sign/Email/` with the shared layout `@email.latte`. The logo in its header is
`Sign/Email/logo.png`, embedded into every email (replace it with your own); codes and email addresses in the texts
are light badges in the colors of compostrap. To catch emails locally, add
[Mailpit](https://mailpit.axllent.org) to `docker-compose.override.yaml`:

```yaml
  mailpit:
    image: axllent/mailpit:v1.27
    restart: always
    ports:
      - '8025:8025'
```

and point the mailer to it in `Sign/conf.neon`:

```neon
mail:
	smtp: true
	host: mailpit
	port: 1025
```

Emails are shown at http://localhost:8025.

## Permissions

The rules are in `Sign/acl.neon`: the resource `Sign`, for everyone. The same file describes the privileges
(`permissionLabels`) for the permissions page of [Project Permission](https://github.com/drago-ex/project-permission).

The package also replaces `Backend/Admin/acl.neon` of [Project Backend](https://github.com/drago-ex/project-backend)
and `Backend/Permission/acl.neon` of [Project Permission](https://github.com/drago-ex/project-permission) once with
the files without the rule for guests, so the administration and the roles and permissions are for the
administrator and the roles given them, and a guest is sent to the sign-in page.
