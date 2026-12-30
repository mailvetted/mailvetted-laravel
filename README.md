# Mailvetted for Laravel

[![Packagist](https://img.shields.io/packagist/v/mailvetted/laravel)](https://packagist.org/packages/mailvetted/laravel)
[![Tests](https://github.com/mailvetted/mailvetted-laravel/actions/workflows/test.yml/badge.svg)](https://github.com/mailvetted/mailvetted-laravel/actions/workflows/test.yml)

A Laravel validation rule that checks an email address **really exists** before you accept it: fake addresses,
typos (`jane@gmial.com`) and disposable inboxes are stopped at the signup form, with a helpful message.

```php
$request->validate([
    'email' => 'required|email|mailvetted',
]);
```

> *Did you mean jane@gmail.com?*

Laravel 12 and 13, PHP 8.2+.

## Install

```bash
composer require mailvetted/laravel
```

Add your API key to `.env` ([create one](https://mailvetted.com/account#api); a test key `ev_test_...` is free
and returns sample results):

```
MAILVETTED_API_KEY=ev_live_...
```

## What it rejects

Always: addresses that don't exist. By default also disposable inboxes. Turn the rest on where you want them:

```php
'email' => 'required|email|mailvetted:role,catch_all'   // also reject info@... and catch-all domains
'email' => 'required|email|mailvetted:!disposable'      // allow disposable inboxes
'email' => 'required|email|mailvetted:strict'           // reject everything that isn't a confirmed mailbox
```

Or as an object:

```php
use Mailvetted\Laravel\Rules\Deliverable;

'email' => ['required', 'email', new Deliverable(role: true, catchAll: true)],
```

| Option | Default | Rejects |
|---|---|---|
| `disposable` | on | throwaway inboxes (mailinator and thousands more) |
| `role` | off | shared addresses: info@, sales@, support@ |
| `catch_all` | off | domains that accept every address, so the mailbox can't be confirmed |
| `risky` | off | full mailboxes and other risk signals |
| `unknown` | off | the receiving server didn't answer |

## Your signup never breaks

If the API can't answer (timeout, no credits, network), the address is **accepted** and a warning is logged, so
a problem on our side never blocks your users. Set `fail_open` to `false` in the config to change that.

Results are cached for a day (by a hash of the address), so a re-submitted form doesn't use another credit.
`unknown` is never cached and doesn't use credits.

## Messages

English and Turkish are included and follow the app locale. To change them:

```bash
php artisan vendor:publish --tag=mailvetted-lang
```

## Config

```bash
php artisan vendor:publish --tag=mailvetted-config
```

`config/mailvetted.php`: `timeout` (seconds, default 10), `fail_open`, `reject` defaults, `cache_ttl`.

## The full API

The `Mailvetted` facade is the complete [PHP client](https://github.com/mailvetted/mailvetted-php):

```php
use Mailvetted\Laravel\Facades\Mailvetted;

Mailvetted::verify('jane@example.com');           // one address
Mailvetted::verifyMany($emails);                  // a whole list, in batches of 500
Mailvetted::find(['full_name' => 'Jane Doe', 'domain' => 'example.com']);
Mailvetted::account();                            // credit balance
```

## Testing your app

With a test key the part before `@` picks the sample result, so you can test every branch without credits:
`deliverable@`, `undeliverable@`, `risky@`, `catchall@`, `disposable@`, `role@`, `unknown@`.

## Links

[API docs](https://mailvetted.com/docs/api?utm_source=github&utm_medium=laravel) ·
[Pricing](https://mailvetted.com/pricing?utm_source=github&utm_medium=laravel)

## License

MIT
