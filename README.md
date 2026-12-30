# Composer Audit Alert

[![CI](https://github.com/sunnysideup/composer-audit-alert/actions/workflows/ci.yml/badge.svg)](https://github.com/sunnysideup/composer-audit-alert/actions/workflows/ci.yml)

Checks the Composer packages installed on your site for known vulnerabilities and tells you on Slack.

It works with any PHP project that uses Composer, including Craft CMS and Silverstripe, and does not depend on any other package.

## Requirements

- PHP 8.1+ with the curl extension
- Composer 2.7+ on the server
- a [Slack incoming webhook](https://api.slack.com/messaging/webhooks)

## Installation

```shell
composer require sunnysideup/composer-audit-alert
```

Do not use `--dev`: it has to be there in production.

Add this to the project's `.env` file (real environment variables work too, and win):

```dotenv
AUDIT_ALERT_SLACK_WEBHOOK="https://hooks.slack.com/services/XXX/YYY/ZZZ"
AUDIT_ALERT_SITE_NAME="example.co.nz"
```

Add `/.composer-audit-alert/` to `.gitignore`, then send a test message:

```shell
vendor/bin/composer-audit-alert --test
```

To run the real check and see the result in your terminal, without using Slack:

```shell
vendor/bin/composer-audit-alert --dry-run
```

Finally, add a cron job. This one runs every six hours:

```cron
17 */6 * * * php /container/application/vendor/bin/composer-audit-alert
```

## When you get a message

- the list of known vulnerabilities changes
- a check fails, for example because Packagist cannot be reached
- everything is fine again
- every 7 days while something is still not fixed

If there is nothing wrong from the start, you hear nothing.

## Optional settings

| Variable | Default | What it does |
|---|---|---|
| `AUDIT_ALERT_HEARTBEAT_URL` | none | Called after each completed check (e.g. healthchecks.io), so that you find out if the checks stop |
| `AUDIT_ALERT_REMIND_DAYS` | `7` | Days between reminders |
| `AUDIT_ALERT_STATE_DIR` | `.composer-audit-alert` in the project | Must be writable by the cron user and outside the web root |
| `AUDIT_ALERT_COMPOSER` | `composer` | Full path to Composer or to a `composer.phar` |

To check another project, use `--path=/path/to/project`. It then uses that project's `.env`.

## Good to know

- Only published advisories are found. Development packages are not checked.
- It runs as the site's own user, so someone who has hacked the site can turn it off.

## Contributing

We welcome any contributions. See [CONTRIBUTING.md](CONTRIBUTING.md) for more details. Run the tests with `composer test`.

## Paid assistance

You can pay us to create an improved / adapted version of this module for your own projects.
Please contact us if you like to find out more: [www.sunnysideup.co.nz](https://www.sunnysideup.co.nz).

## Author

Sunny Side Up Ltd.
