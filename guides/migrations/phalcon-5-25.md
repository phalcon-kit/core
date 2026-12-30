# Phalcon 5.25 Migration

## Applies To

Applications on Phalcon 5.23 moving to Phalcon 5.25 with `phalcon-kit/core`
4.2.1 or later. It covers the changes in Phalcon 5.24.0, 5.24.1, 5.24.2, and
5.25.0 that reach a PhalconKit application. The
[Phalcon releases](https://github.com/phalcon/cphalcon/releases) list the rest.

## Before You Start

- Complete the [shared preparation](README.md#shared-preparation).
- Update Core and the extension together. Core 4.2.0 installs on Phalcon 5.25,
  but skips some composite uniqueness checks and can roll back your own
  transaction when a related value is rejected.
- Search your code for the items below. An application that does not use one of
  them needs no change for it.

## Changes To Apply

### Update The Extension On Every Runtime

Install Phalcon 5.25 for CLI, PHP-FPM, and workers, set `phalcon/ide-stubs` to
`^5.25.0` if you use it, then run:

```shell
composer update phalcon-kit/core phalcon/ide-stubs --with-dependencies
```

Restart PHP-FPM and long-lived workers.

### Check Custom Uniqueness Validators

A validator that checks several fields together is now skipped when **any** of
its fields is empty; before, only the first field decided. With
`'allowEmpty' => true`, `0` and `'0'` count as empty, so a check on
`['email', 'deleted']` no longer runs when `deleted` is `0`.

`addUniquenessValidation()` and generated models handle this: they skip a
composite key only when a field is `null`, as a unique index does. If you add
`Uniqueness` with several fields yourself, list the empty values:

```php
$validator->add(['email', 'deleted'], new Uniqueness([
    'message' => 'not-unique',
    'allowEmpty' => [null],
]));
```

### Remove Rollbacks Before Exceptions In Save Overrides

`save()` now rolls back its own transaction when an exception leaves it. If you
override `preSaveRelatedRecords()` or `postSaveRelatedRecords()`, do not roll
back before throwing: the second rollback would undo a transaction the caller
opened. Keep the rollback before `return false`. If you catch the parent's
exception and return `false`, roll back first.

A save inside your own transaction does not undo its writes when it fails, as
before. Roll back your transaction when `save()` throws or returns `false`.

### Replace Removed Volt Tags

`{% cache %}` and `{% endcache %}` are now syntax errors, and `{% call %}`
throws instead of being dropped. Cache fragments with the `cache` service in
your controller or a service class.

With `VOLT_AUTOESCAPE=true`, `{{ value|e }}` and the other escape filters now
escape once instead of twice. Check pages that rely on the previous output.

### Replace Callbacks That Cannot Be Called

An unknown function, a private method, or an object without `__invoke()` now
throws `TypeError`. Before, Phalcon gave a warning and returned `null`. This
applies to service definitions, filters, helpers, router converters, and
similar callbacks. An ACL rule whose callback cannot be called now denies the
access instead of ignoring the callback.

### Check Helper And Validator Results

| API | Behavior on 5.25 |
| --- | --- |
| `Helper::order()` | Returns every item. It no longer drops items with an equal value; remove duplicates yourself |
| `Helper::increment()`, `Helper::decrement()` | Only a last part made of digits is the number: `file_2a` becomes `file_2a_1`, and `decrement('file')` stays `file` |
| `Identical` validator | A missing field fails unless `allowEmpty` is set; an expected `0` works |
| `Resultset::getCache()` | Returns `null` for a resultset read from the cache; use the `modelsCache` service |

### Check Class Overrides

| If you override | Declare or do |
| --- | --- |
| `Dialect::checkColumnType()` | Return type `int` |
| `Query::getCache()` | Return type: nullable native `CacheInterface` from the `Phalcon\Cache` namespace |
| `create_sid()` in a session adapter | Return type `string` |
| `AbstractLinkProvider::getKey()` | Return type `int` |
| `Worker::handleSignal()` | `handleSignal(int $signal, ?array $info = null): void` |
| A paginator adapter constructor | Call `parent::__construct()` |

All except the paginator constructor cause a fatal error when the class loads.

### Review Session ID Settings

Session adapters now create their own IDs: 32 hexadecimal characters.
`SESSION_SID_LENGTH` and `SESSION_SID_BITS_PER_CHARACTER` have no effect with
the stream, noop, memcached, and redis adapters. Existing sessions stay valid.
Update a proxy, database column, or test that expects another length. Remove
both settings from your environment: PHP 8.4 and later also report a deprecation
when they differ from the PHP defaults.

### Review PHQL Literal Settings

The PHQL parser now gives `Model::setup()` priority over `php.ini`. Core follows
`phalcon.orm.enable_literals`, so an application that disables literals there
stays protected. A direct `Model::setup(['phqlLiterals' => false])` call does not
last: each Core model that initializes applies the ini value again. To disable
literals, set the ini value before the process starts. A statement that was
parsed while literals were allowed stays in the PHQL cache of that process until
`Phalcon\Mvc\Model\Query::clean()` runs.

### Set The Stream Cache Folder

`CACHE_DRIVER=stream` works with `CACHE_STREAM_DIR`. If your application config
sets `cache.drivers.stream.cacheDir`, rename the key to `storageDir`. See
[Stream cache folders](../configuration.md#stream-cache-folders) for the folder
layout options.

### Check The Stream Annotations Folder

Core now adds the missing `/` after `ANNOTATIONS_STREAM_DIR` and creates the
folder. With `ANNOTATIONS_DRIVER=file`, earlier versions wrote the files next to
that folder, for example `storage/cache/annotationsapp_models_user.php`. Delete
those files. To read PHP attributes instead of docblocks, set
`ANNOTATIONS_READER=Phalcon\Annotations\AttributesReader`.

### Check Mail And Migration Packages

Core 4.2.1 requires PHPMailer 7, because every 6.x release has open security
advisories. The mailer classes keep their names and behavior, and Core now ships
them in place of `phalcon/incubator-mailer`.

- If your application requires `phpmailer/phpmailer` itself, allow `^7.5.2`.
- If you extend `PHPMailer`, declare `lang()` and `setLanguage()` as static.
- If you use `phalcon/migrations`, move to version 5 with the steps in
  [Migration Runner Versions](../database-migrations.md#migration-runner-versions).

## Verify

- `php -r 'echo phpversion("phalcon");'` reports 5.25 in each runtime, and
  `composer check-platform-reqs` passes.
- Save a duplicate of a composite unique key whose second field is `0`: the
  response is a validation error, not a database error.
- Delete the compiled Volt templates and load a page for each template.
- Sign in, reload, and sign out with your configured session driver.
- Send one test email with your configured mail driver.
- Run your test suite and restart each worker once.

## Rollback

Reinstall Phalcon 5.23, restore the previous `composer.json` and
`composer.lock`, and run `composer install`. Clear the models cache: Phalcon 5.23
reports a notice for each resultset that 5.25 stored. If you use the stream
annotations adapter, clear its folder too: Phalcon 5.23 cannot read the files
that 5.24 and later write. After you
change `CACHE_STREAM_DIR_DEPTH` or `CACHE_STREAM_DIR_CHUNK_LENGTH`, clear the
stream cache folder.

## Related Guides

- [Runtime Requirements](../phalcon-runtime-upgrades.md)
- [Configuration](../configuration.md)
- [Core 4.2 Migration](core-4-2.md)
- [Troubleshooting](../troubleshooting.md)
