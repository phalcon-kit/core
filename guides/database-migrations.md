# Database Migrations

Use `phalcon/migrations` for version history and execution. Core's optional
`PhalconKit\Migrations\SqlMigration` base adds two protected helpers:
`executeSqlFile($path)` and `executeSqlFiles($orderedPaths)`. Each file contains
one complete SQL statement. There is no SQL parser, separate history table,
or second migration runner to configure.

The App skeleton already declares `phalcon/migrations` as a development
dependency. Other applications can install it with:

```shell
composer require --dev phalcon/migrations:^5.0
```

Keep migration tooling available in the environment that runs deployments;
`composer install --no-dev` does not install development-only tools. These
helpers accept trusted local files belonging to the application, never paths
or SQL supplied by an HTTP request.

## Fresh Core Installation

Core ships a baseline for its built-in models. It is opt-in; installing or
updating the Composer package does not run migrations. For a new App project
with an empty migration tree and a fresh database:

```shell
mkdir -p resources/migrations
cp -R vendor/phalcon-kit/core/resources/migrations/4.0.0 resources/migrations/
./scripts/migration-list.sh
./scripts/migration-run.sh
```

Set `DATABASE_DBNAME` and the database credentials in the application's `.env`
first. Create the database with an account that has the necessary privileges;
the migration runner uses an existing database. `devtools.php` must load the
application Composer autoloader before returning its database configuration,
as the App skeleton does.

Copy the whole version directory, including `core.php` and `sql/`. Run the whole
baseline; do not select individual table names with `--table`. Its `core.php`
wrapper represents one coordinated schema installation, not a table named
`core`. The runner records `4.0.0` only after the migration completes.

The baseline creates 29 Core tables plus the runner's `phalcon_migrations`
bookkeeping table with `--log-in-db`. It creates no accounts or seed data. All tables use InnoDB, foreign keys stay
in the selected database, and checks remain enabled throughout installation.

Text defaults to `utf8mb4_unicode_ci`, which offers more accurate Unicode
comparisons than `general_ci` while remaining available in MySQL and MariaDB.
See the [MySQL collation documentation](https://dev.mysql.com/doc/refman/8.4/en/charset-unicode-sets.html).
Credentials/session tokens use case-sensitive `utf8mb4_bin`; UUIDs keep their
36-character public representation with ASCII storage. OAuth tokens use `TEXT`,
and stored table/column identifiers allow 64 characters. Other limits and
nullability retain the existing model contracts.

An existing table, nonempty migration log, active transaction, or disabled
foreign-key checks causes the baseline to stop before creating Core tables.
The runner may create its bookkeeping table while preparing an attempted run.
An already recorded baseline is skipped by the runner.

MySQL DDL commits implicitly. If installation fails partway through, investigate
and recreate the disposable fresh database before retrying; this is not an
atomic rollback. The baseline's `down()` refuses to delete application tables.

## Application-Owned SQL Migrations

For example, after adopting Core's baseline, create:

```text
resources/migrations/4.0.1/
  products.php
  sql/create-products.sql
```

`products.php`:

```php
<?php

declare(strict_types=1);

use PhalconKit\Migrations\SqlMigration;

class ProductsMigration_401 extends SqlMigration
{
    public function morph(): void
    {
        $this->executeSqlFile(__DIR__ . '/sql/create-products.sql');
    }

    public function down(): void
    {
        throw new RuntimeException('Restore a reviewed backup before removing products.');
    }
}
```

`sql/create-products.sql`:

```sql
CREATE TABLE `products` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

For multiple statements, put each in its own file and pass the paths in
execution order:

```php
$this->executeSqlFiles([
    __DIR__ . '/sql/create-products.sql',
    __DIR__ . '/sql/create-product-tags.sql',
]);
```

The helper reads and checks **all files before executing the first statement**.
SQL is sent unchanged to the configured connection. Semicolons inside strings
or stored-program bodies are preserved; client-only `DELIMITER` commands do not
belong in files passed to the database driver. Do not put several statements in
one file or rely on driver-specific multi-statement settings.

A missing, unreadable, or empty file raises `PhalconKit\Exception\RuntimeException`.
An execution failure stops subsequent statements; database exceptions propagate.
The helper does not start a transaction, disable foreign keys, automatically
undo earlier statements, or change migration history. Use the normal Phalcon
`up()`/`down()` hooks for data transformations or explicitly reviewed reversals.
Applied migration versions and their SQL files are immutable application history.

## Maintain Your Application Schema

Applied migration files and version records are immutable application history.
Add a new migration for each schema change, review its data impact, and test it
against a representative disposable database. Do not run a fresh-install baseline
on a populated application schema. A package update does not alter your tables.

## Migration Runner Versions

Core supports `phalcon/migrations` 5 and still runs on 3.0.1. Use version 5: the
older versions need a `nette/php-generator` release with open security
advisories. To move an application from 3.x:

1. Return an array from `devtools.php`. Both versions accept it; version 5 stops
   with "Cannot load database configuration" when it receives an object:

   ```php
   return (new Devtools($config->toArray()))->toArray();
   ```

2. Require `phalcon/migrations:^5.0`, and remove the
   `phalcon-migrations-php85.patch` entry from your Composer patches. Version 5
   does not need it. Run `composer patches-relock`.
3. If you copied Core's `4.0.0/core.php` baseline, copy the file again from Core
   4.3.0 or later. The previous copy works only on 3.x. Databases that already
   recorded `4.0.0` do not run it again.
4. Check migrations that call `$this->getConnection()`. Version 5 returns its own
   adapter: `fetchOne()` and `fetchAll()` take bound values as second argument
   instead of a fetch mode, `execute()` returns nothing, and `listTables()` needs
   the schema name.
5. Check what your migrations need from `database.options`. Version 5 opens its
   own connection from the host, port, database, user, password, and charset, and
   ignores the options: SQL mode, collation, other session settings, and TLS.
   - If a migration depends on a session setting, set it at the start of that
     migration: `$this->getConnection()->execute("SET SESSION sql_mode = 'STRICT_TRANS_TABLES'")`.
   - If your database connection needs TLS options, stay on 3.0.1 for now.
6. Run `./scripts/migration-list.sh`. Every applied version must still show `Y`.

Core keeps `patches/phalcon-migrations-php85.patch` for applications that stay on
3.0.1.

The SQL helper itself is optional: applications may keep their existing
Phalcon migration classes and use the new base only for migrations that benefit
from SQL files. Core does not install a migration runner as a production runtime
dependency.
