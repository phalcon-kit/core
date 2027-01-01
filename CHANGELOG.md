# Changelog

All notable changes to Phalcon Kit Core are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html)
for tagged public releases.

Add upcoming work under the current unreleased version section. When cutting a
release, replace the unreleased marker with the release date and keep compare
links in release notes or GitHub releases in sync.

Historical entries before 2026-05-20 were reconstructed from Git tags, commit
history, the old changelog, and committed file changes. Older Zemit-era entries
are summarized where the commit history is too granular to be useful as
release notes.

## Unreleased

### Changed

- Suggest and test with `openai-php/client` `^1.1`. Core's `openAi` service
  works unchanged. Version 1.0 adds methods to `ClientContract`, so update your
  own implementations or fakes of it, and it includes cache-write counters in
  Responses usage.
- Correct the package versions in the OpenAI guide and skill, which still named
  0.21.
- Run static analysis in CI with Psalm 7.62.0.

## 4.3.2 - 2026-12-31

### Changed

- Use PCRE instead of `mb_ereg_replace()`, which PHP 8.6 deprecates, in the
  `removeNonPrintable` and `sanitizeUTF8` helpers and in exports. Core's own
  patterns give the same results. Custom patterns now use PCRE syntax. Byte
  ranges such as `\xA0-\xFF` in a character class keep their meaning, but check
  patterns that use `\h`, `\v`, `\uHHHH`, `(?m)`, `&&`, nested character classes,
  or that can match empty text.
- Run the unit tests on PHP 8.6 in CI, next to PHP 8.5.

## 4.3.1 - 2026-12-31

### Changed

- Run static analysis in CI with Psalm 7.61.0. Taint analysis stays in its own
  step: Psalm 7 enables it by default, and a taint run that writes a SARIF
  report in GitHub Actions exits with 0 even when it finds errors.
- Declare the `filter` extension that Core already uses, and suggest `openssl`
  for the crypt service.
- Report missing requirements with PhalconKit exceptions instead of unrelated
  PHP errors: `ModuleRoute` without a module or a hostname, `Router` without a
  config or a default DI container, `fire()` and eager loading without a default
  DI container, and `subCount()` when the database returns no result.
- Reject eager-loading queries that do not return full models.

### Fixed

- Return the page unchanged when `View::getContent()` cannot minify it because
  it is not valid UTF-8. It returned an empty page before.
- Match controller, action, and locale URLs for a `ModuleRoute` with an empty
  module name. Their patterns started with `//`, so only `/` matched.
- Apply string paths such as `Blog::Show::detail` in `ModuleRoute`. They failed
  with a `TypeError` before.
- Keep the current values when `Config::merge()` rejects invalid data in append
  mode. They were cleared before.
- Keep the text `0` in the `removeNonPrintable` and `sanitizeUTF8` helpers, which
  exports use. It became an empty string before.

## 4.3.0 - 2026-12-31

### Changed

- Move the `dev-master` branch alias to `4.3.x-dev`.
- Require Phalcon `^5.25.0` with matching IDE stubs. Pin CI to the
  checksum-verified 5.25.0 release, and cover the 5.24.0 to 5.25.0 changes with
  compatibility regressions.
- Follow the `phalcon.orm.enable_literals` ini value in `Model::setup()`. The
  PHQL parser gives the runtime setting priority since Phalcon 5.24, so the
  previous fixed `true` would have re-enabled literals disabled in `php.ini`.
- Move the development migration runner to `phalcon/migrations` 5.
  `SqlMigration` and the Core baseline run on both 3.x and 5.x. Version 5
  ignores `database.options`; see the migration guide before you switch.
- Raise the optional `google/recaptcha` (`^2.5`), `league/oauth2-client`
  (`^2.10.1`), `league/oauth2-facebook` (`^2.3.0`), and `spatie/array-to-xml`
  (`^3.4.11`) packages, and update the pinned GitHub Actions.

### Security

- Require PHPMailer `^7.5.2`. Every 6.x release has open advisories, and
  `phalcon/incubator-mailer` 3.0.0 allows only 6.x, so Core now ships its two
  classes under their original names and replaces the package.
- Require `vlucas/phpdotenv` `^5.8.1`. Suggest patched versions of the optional
  `guzzlehttp/guzzle` (`^8.8.1`) and `openai-php/client` (`^0.22`) packages;
  update them in your application if you use them. `openai-php/client`
  0.22 throws `RateLimitException` and `ServerException` for streamed requests
  too; before, they raised `ErrorException` and `TransporterException`.

### Added

- Add `CACHE_STREAM_DIR_CHUNK_LENGTH` and `CACHE_STREAM_DIR_DEPTH` for the
  folder layout of the stream cache driver (Phalcon 5.25).
- Add `ANNOTATIONS_READER` to select the attributes reader, which the
  `#[Source]` table attribute needs. The docblock reader stays the default.
- Create `models/AbstractModel.ts` and `services/AbstractService.ts` with
  `ts-scaffold run` when they are missing, so the generated TypeScript compiles
  without another package. Applications own both files: `--force` never
  overwrites them. The generated code needs the `class-transformer` and
  `reflect-metadata` npm packages.

### Fixed

- Run composite uniqueness checks when a field is `0` or an empty string.
  Phalcon 5.25 skips a combined validator when any field is empty, which
  disabled checks such as `['email', 'deleted']` for active records. The check
  is now skipped only when a field is `null`, as in a unique index.
- Keep the caller's transaction open when a related value is rejected during a
  save. Phalcon 5.24 rolls back after an exception, and Core rolled back once
  more before throwing.
- Accept valid reCAPTCHA tokens when the expected hostname, APK package name, or
  action is not configured. The provider passed an empty string, which
  `google/recaptcha` treats as a mismatch.
- Default `database.drivers.mysql.charset` to `utf8mb4`, like the connection's
  `SET NAMES` command. `phalcon/migrations` 5 ignores that command, so a
  migration that wrote a four-byte character such as an emoji failed.
- Attach the data passed to the mailer's `attachmentData()` when its name is
  `'0'`, and reject an empty name. The data was read as a file path.
- Pass `storageDir` to the stream cache driver. The previous `cacheDir` key made
  `CACHE_DRIVER=stream` fail with "The 'storageDir' must be specified".
- Write stream annotation files inside `ANNOTATIONS_STREAM_DIR` and create the
  folder. Without a trailing slash, the files were written next to it.
- Report a scalar assigned to a belongs-to relation with
  `InvalidArgumentException` instead of a `TypeError`.
- Add tables generated by a later `ts-scaffold` run to the existing `index.ts`
  files, which were written once and never updated. Lines added by the
  application are kept, and `--force` rewrites the files. Only files that export
  a symbol with their own name are listed.
- Export and import generated TypeScript interfaces with `export type` and
  `import type`, as `isolatedModules` and `verbatimModuleSyntax` require. The
  next run corrects existing `index.ts` files. To correct the imports, delete the
  unedited files in `models/abstracts/` and run the task again.
- Accept `ts-scaffold generate-exports --directory` without a trailing slash,
  and use the documented `./sdk/` default when the option is omitted.
- Avoid a deprecation notice in CSV exports with `league/csv` 9.30 and later.
- Avoid an "undefined property eventsManager" notice on Phalcon 5.24+ when
  behaviors are attached to a controller whose container has no events manager.

### Documentation

- Add a Phalcon 5.25 migration guide and stream cache setup, and replace the
  Volt `stat` workaround that Phalcon 5.24 made unnecessary.

## 4.2.0 - 2026-11-04

### Changed

- Return 403 (`router.forbidden`) for a request the permissions deny when a
  user is signed in, and 401 (`router.unauthorized`) only when no user is
  signed in. The choice depended on the number of ACL roles, and every HTTP
  request has at least two, so every denial returned 401 and clients prompted
  signed-in users to authenticate again. See the Core 4.2 migration guide.
- Move the `dev-master` branch alias to `4.2.x-dev`.

### Added

- Add `scaffold run --no-model-interfaces` to skip only the concrete model
  interfaces (`Models/Interfaces/*Interface.php`). Combined with `--force` and
  `--no-models`, regeneration rewrites the abstracts, abstract interfaces, and
  enums without overwriting the app-owned model contracts; `--no-interfaces`
  skips both kinds of interface.

- Add `ts-scaffold --namespace=<namespace>` so TypeScript generation reads
  relationships from the application's models (`App` reads `App\Models`);
  without it, only Core's `PhalconKit\Models` were found and application
  tables were generated without relations.

### Fixed

- Write `ts-scaffold` output into `--directory` (default `./sdk/`); the
  option was documented but ignored.
- List the scaffold task's real actions (`run`, `get-definitions <name>`) in
  its usage text instead of nonexistent `models`/`abstracts`/`controllers`/
  `enums` actions.

### Documentation

- Document which scaffold outputs are generated (always rewritten by
  `--force`) and which are app-owned (created once).
- Add a Core 4.2 migration guide covering the 403 status, scaffold
  regeneration, and `ts-scaffold` options.
- Point the App 4 migration guide at Core `^4.2`.

## 4.1.4 - 2026-11-04

### Fixed

- Roll back the transaction a model save opened when the save throws instead
  of returning false, for example a database error while saving a
  many-to-many target. The exception still reaches the caller, but the
  connection is no longer left inside an uncommitted transaction, where later
  writes in the same request or worker were silently lost. A transaction the
  caller opened before saving stays open.
- Eager-load the relations from every array argument of `findWith()`,
  `findFirstWith()`, `load()`, and the `Loader` helpers. With more than one
  relation array (for example `findWith(['Robots'], ['Parts'], $parameters)`)
  none of them was loaded.

### Documentation

- Document many-to-many writes: submitted IDs link existing records without
  duplicating links, submitted fields update the shared target (allow only its
  key to link without editing), and a replacement list removes links but never
  the targets. Document that a nested save commits or rolls back the parent
  and its related records together. Database tests cover each case.
- Document the `findWith()` argument rule: the last of two or more arguments
  is the find parameters.
- Correct the post-save helper docblocks: direct related saves report
  exceptions as messages, through saves let them propagate after the rollback.

## 4.1.3 - 2026-11-04

### Fixed

- Give the debug and OAuth client providers their own override variables,
  `PROVIDER_DEBUG` and `PROVIDER_OAUTH_2_CLIENT`. They read `PROVIDER_CONSOLE`
  and `PROVIDER_OAUTH_2_FACEBOOK`, so replacing the console or Facebook
  provider also replaced the debug or OAuth client provider. An application
  that set `PROVIDER_CONSOLE` or `PROVIDER_OAUTH_2_FACEBOOK` to replace the
  debug or OAuth client provider must now set the new variable.
- Read `VENDOR_PATH` (default `ROOT_PATH . 'vendor/'`) for the `VENDOR_PATH`
  constant, instead of `ROOT_PATH` with a relative `vendor/` default, when the
  bootstrap has not defined it. The App skeleton defines it in `bootstrap.php`.
- Default `module.dir.cache` to `Private/cache/` (read from `MODULE_DIR_CACHE`)
  and `module.dir.logs` to `Private/logs/`; both defaulted to
  `Private/migrations/`. Core does not read these paths.
- Correct the CLI usage text: `--format` accepts `json`, `serialize`, `dump`,
  and `raw` (not `xml` or `serialized`); the task list names `help` and
  `ts-scaffold` instead of a nonexistent `test` task; and the `cron`,
  `data-life-cycle`, `ts-scaffold`, and `user` usages list their real actions
  instead of placeholder `task:`/`action:` lines.

### Documentation

- Generate reference guides for every environment variable Core reads (with
  its config path and default), the DI services and their providers, and the
  built-in CLI commands, from `src/Bootstrap/Config.php` and the task usage
  text. Run `composer reference` after changing either; a unit test fails when
  the committed pages are stale.
- Add a "How A Request Runs" guide that follows the bootstrap, providers,
  modules, and dispatch listeners, and group the guide index into getting
  started, how PhalconKit works, REST, building, operating, and reference.
- Correct the relationship guide: with the default keep-missing policy a
  submitted empty list changes nothing, like an omitted relation; only with
  `keepMissingRelated` false does it delete every child. Document the legacy
  `false`/`true` list sentinel and that removal requires the child model's
  `delete` permission. Rewrite the `assignRelated()` and keep-missing
  docblocks to match, with a test for each case.

## 4.1.2 - 2026-11-04

### Changed

- Print only the message of a `CliException` (such as `Error: 404 - Not Found`
  for an unknown or denied task, or an unknown output format) on stderr,
  without the file, line, and stack trace. Other exceptions still print in
  full.

### Fixed

- Forward `cli help <task>` to `<task> help` for any task in the module
  namespace, including application tasks `HelpTask` does not declare, instead
  of failing usage parsing with status 1. A task with no handler class reports
  `Error: 404 - Not Found`. Applications can extend `HelpTask` and replace
  only `$cliDoc` to list their tasks.

### Documentation

- Show how an application lists its tasks in `cli help`, and which CLI errors
  print a stack trace.
- Link `BadMethodCallException` to the PHP manual in generated API docs.

## 4.1.1 - 2026-11-04

### Changed

- Run PHPStan with a 2G memory limit in CI; the `highest` dependency job
  intermittently crashed at 1G.
- Update the pinned setup-php (2.40.0), CodeQL SARIF upload (4.39.1), OpenSSF
  Scorecard (2.5.0), and zizmor (0.8.0) CI actions.

### Fixed

- Print the task usage and exit with status 0 for `cli <task> help`,
  `cli help <task>`, and a bare `cli <task>` that keeps the default
  `mainAction()`, instead of failing usage parsing with status 1. `HelpTask`
  now forwards every task in its usage, and lists `ts-scaffold` instead of the
  nonexistent `test` task. Add `Task::shouldParseUsage()`.
- Report a denied or unknown CLI task as an `Error: <code>` message on stderr
  (for example `Error: 404 - Not Found`) instead of printing the generic usage:
  `ErrorTask` no longer parses the forwarded command against its own usage.
- Fall back to a local `HelperFactory` in the `Helper` facade when the default
  DI has no `helper` service, as documented, instead of throwing.

### Documentation

- Document CLI help commands and the denied/unknown task errors.
- Update the App 4 migration guide for Core `^4.1`, the `bin/phalcon-kit`
  exit-status line, and a failing-command check.

## 4.1.0 - 2026-11-03

### Security

- Stop long-running runtimes from serving one request with the previous
  request's identity. The shared identity manager cached the decoded JWT claim
  and the user, and the model security behavior cached the ACL roles, for the
  life of the process; a reused bootstrap (RoadRunner-style worker) or a Swoole
  WebSocket worker could authorize a later request as an earlier user.
  Every built-in WebSocket callback now resets that state first, and
  `Bootstrap::run()` resets it on every run after the first when a bootstrap is
  reused. The first run keeps state an entrypoint sets before it (such as
  `Security::setRoles()` in a CLI script), so PHP-FPM and one-shot CLI
  behavior is unchanged. Custom loops that dispatch without `run()` must call
  `$bootstrap->resetRequestState()` at the start of each request. Custom
  identity services that implement `ManagerInterface` without extending
  `Identity\Manager` must also implement `RequestScopedInterface` to be
  reset.

### Added

- Add `PhalconKit\Di\RequestScopedInterface` and `RequestState::reset()`.
  Already-built services implementing the interface are reset before
  each request; the identity manager implements it through
  `resetRequestState()`. Add `Bootstrap::resetRequestState()`,
  `Ws\Task::resetRequestState()`, and `Blameable::resetParentId()`.
- Add `Bootstrap::getExitCode()`.

### Changed

- Release these changes as a minor version: they add public API and change
  observable behavior (CLI exit status, request-state reset in reused
  bootstraps, and positional task arguments). Applications on `^4.0` receive
  them through a normal `composer update`. The `dev-master` branch alias is now
  `4.1.x-dev`.

### Fixed

- Exit the `phalcon-kit` CLI with status 1 when a command throws or the output
  format is unknown, instead of 0. Custom CLI entrypoints should end with
  `exit($bootstrap->getExitCode());`. A failed console run also closes its
  output buffer and still returns output written before the exception.
- Remove long task options parsed by Docopt (`--force`, `--table=<table>`,
  `--table <table>`) from positional action arguments in every CLI task, not
  only `user`. Named positionals such as `cache has <key>` are unchanged, and
  `--` plus every later token is still passed through.
- Reset Blameable's parent-audit link between requests so a worker never links
  a new audit row to a parent audit from an earlier request.
- Pass relationship `params` from `addUserRelationship()`; a trailing space in
  the option key made Phalcon ignore them.
- Show global CLI options before `<module>` in the bootstrap usage, where they
  are parsed, and correct the documented default limit (10) and maximum limit
  (100) in the `Limit` query trait.

## 4.0.4 - 2026-11-03

### Fixed

- Stop audit `create` rows from carrying another record's values as `before`.
  Blameable now keeps pre-update snapshots per model instance instead of in
  state shared by the whole model class, and create audits never have a
  `before`.
- Skip update audit rows when the record's snapshot shows no audited column
  changed, including when audit detail rows are disabled. Updates without a
  snapshot are still audited.
- Stop Blameable from cancelling updates of audited models that have no
  snapshot: `beforeUpdate` returned `false`, which Phalcon treats as a cancel.
- Accept `--password-stdin` and other task options alongside the global CLI
  options (`--format`, `--quiet`, `--verbose`, `--debug`). Task-level parsing
  now reads the module, task, action, and positional tokens from the
  dispatcher instead of the raw process argv, so global options no longer make
  any Core or application task print its usage and exit.
- Read ACL role inheritance from `permissions.roles.<role>.inherit`, the key
  the identity service and configuration use. Previously the ACL builder read
  a top-level `permissions.<role>.inherit` key, so configured inheritance was
  never applied to the native ACL. Unknown parent roles and self-references
  are skipped.

### Changed

- **Security:** The native ACL now grants inherited permissions for roles that
  configure `inherit`. Review role inheritance before upgrading if code checks
  the ACL directly with a single role.
- Reject invalid REST `limit` and `offset` request values with HTTP 400
  instead of coercing them with `absint`: negative values (including `-1`),
  non-numeric text, decimals, booleans, and arrays. Empty values still use the
  defaults. The `-1` "no limit" sentinel remains available to server code
  through `setLimit(-1)`/`setMaxLimit(-1)` and `defaultLimit()`. Limit and
  maximum-limit errors now ask clients to paginate with `limit` and `offset`.

### Added

- Add `Blameable::disableAuditFor()`, `enableAuditFor()`, and
  `isAuditEnabledFor()` to skip auditing for one record. Document that
  `enableAudit()`/`disableAudit()`, `enable()`/`disable()`, and the detail
  toggles apply to every record of the model class.
- Document in the Core 4 guides that audit is opt-in, with the per-model
  `initializeOptions()` snippet that enables it.

## 4.0.3 - 2026-10-23

### Added

- Allow applications to inject shared `openAiHttpClient` and
  `openAiStreamHandler` DI services while retaining the default Guzzle transport.
- Add optional, bounded Responses usage capture for JSON and streamed requests,
  including cache-write counters omitted by the SDK's typed usage objects.
  Preserve SDK response contracts and leave pricing and model policy to the
  application.
- Document OpenAI configuration, transport replacement, usage capture, failure
  behavior, and offline integration testing in the application guide and skill
  reference.

## 4.0.2 - 2026-10-16

### Changed

- Refresh supported Composer dependencies, including reCAPTCHA 2.1, AWS SDK
  3.401.2, Flysystem 3.36.0 and its local adapter 3.35.3, Dotenv 5.7.0, and
  Lorem Ipsum 3.0.1. Keep suggestions and development requirements aligned.
- Update the pinned CodeQL SARIF action to 4.39.0.
- Require Phalcon `^5.23.0` with matching IDE stubs. Pin CI to the
  checksum-verified 5.23.0 release and align runtime requirements, setup guides,
  and the application development environment example.
- Cover routing, HTTP/events, DI and filters, model/SQL/metadata behavior, and
  view/Volt integration with native Phalcon 5.22.1/5.23.0 compatibility
  regressions in CI.
- Update the PHPUnit configuration schema and dependency-order setting for
  PHPUnit 13.4 while retaining PHPUnit 12.5 compatibility and strict failure checks.
- Document the events-manager workaround for Phalcon 5.23.0's overlapping
  static/regex route callback issue on manually constructed routers and the
  Volt inheritance-cache limitation with source checks disabled. Standard Core
  providers retain the supported event-aware routing and Volt source checks.

### Fixed

- Preserve the non-empty reCAPTCHA secret `"0"` when constructing the configured
  verifier. Document the reCAPTCHA 2.x custom-transport migration and verify
  configured validation through a typed transport.
- Invoke application relationship setters when assigning `null` through Core's
  model wrapper, matching Phalcon 5.23.0 while preserving Core's dirty tracking
  and keeping cleared relationship caches consistent. Skip cleared belongs-to references
  during related-record saves so setter-updated foreign keys can persist.
- Use Phalcon's native absolute-view-path detection so Core's slug fallback
  respects Windows drive paths with either slash style.
- Default the configured Volt compiler prefix to an empty string. The previous
  `null` default was rejected when rendering through the shared Volt service.

### Security

- Require `league/flysystem ^3.36.0` to reject malformed UTF-8 paths and resolve
  CVE-2026-102601.

## 4.0.1 - 2026-09-29

### Documentation

- Rebuild the application guides around installation, complete REST requests and
  responses, filters, relationships, writes, authentication, CLI commands, and
  WebSocket application patterns. Organize package, REST, Core, and App upgrade
  instructions under a separate, standardized migration-guide directory.
- Document verified expose-field defaults, controller/model grants, session
  cookies, JWT key requirements, and scaffold generation/regeneration workflows.
- Define consumer-focused documentation and cross-repository synchronization rules.

### Fixed

- Hash plaintext passwords before saving the standard Core User model, preserving
  existing Phalcon password hashes (including configured crypt formats) and
  custom mapped models' own save hooks.
- Resolve the CLI user task's actual membership alias and grant its role lookup.
  Add `--password-stdin` for targeted create/password commands, keeping secrets
  out of process arguments and preventing an accidental all-user stdin reset.

- Supply Psalm with the native Phalcon validator template property's protected
  visibility. This avoids the false `OverriddenPropertyAccess` errors introduced
  by Psalm 6.19 while preserving runtime behavior and property-access checks.
- Log the installed Psalm version in CI and point the final failure step to the
  analyzer diagnostics.

## 4.0.0 - 2026-09-24

### Removed

- Retire the legacy dynamic catalog and CMS runtime: 18 table-model families,
  their API controllers and generated contracts, catalog permission presets,
  schema enums, `Mvc\Model\Dynamic`, the `dbd` provider/configuration, and the
  catalog-specific faker task/script. Remove their model mappings and typed
  registry helpers. Application-owned models with the same short names are
  unaffected; see the exact inventory in [the Core 4 migration guide](guides/migrations/core-4.md).
- Remove the built-in deployment table lists and seed records, including the
  implicit development account. Upgrading the package does not delete database
  tables, application-owned migration history, or data.
- Replace the packaged 47-table `1.0.0` migration with a fresh `4.0.0` baseline
  containing only the 29 retained Core tables. Historical tags retain the old
  baseline; existing applications keep their own migrations and schemas.

### Added

- Include model-enum cases and backing values in generated API pages and navigation.
- Document retained feature storage, services, model replacement contracts, and
  application-owned registration, session, email/file, and settings workflows.
- Add reusable `PhalconKit\Migrations\SqlMigration` helpers for one statement
  per SQL file and ordered batches. Validate all files before execution, preserve
  driver errors, and retain the standard Phalcon version/history runner. Document
  consumer migrations and adoption of the fresh Core baseline.

### Fixed

- Honor the configured OAuth2 model for lookups and fresh record creation,
  including application models implementing the Core interface without extending
  its concrete model. Reject cancelled/incompatible lookups before writes and
  retain model validation errors in failed OAuth responses.
- Keep baseline foreign keys in the selected database and enabled during creation.
  Reject existing schemas/history, active transactions, disabled integrity checks,
  and destructive rollback. Explicitly use InnoDB and `utf8mb4_unicode_ci`, with
  ASCII UUID storage and case-sensitive credentials/session/OAuth identifiers.
- Store OAuth access/refresh tokens as `TEXT` and allow 64-character table/column
  identifiers in audit/file relations. Align model validators/contracts, replace
  fixed-width job identifiers with `VARCHAR`, and remove integer display-width
  metadata while preserving `TINYINT(1)` booleans.
- Ship an explicit-nullable-type patch for `phalcon/migrations` 3.0.1 on PHP 8.5;
  retain strict deprecation checks in the native migration tests.

- Preserve native Phalcon values and types in model/controller `minimum()` and
  `maximum()` calls, including text, datetime, exact decimals, integers, grouped
  results, and empty-result nulls. Keep before-event cancellation as false and
  align the abstract contracts and IDE-stub patches. Consumers requiring floats
  must explicitly convert known numeric results after checking null/false.
- Adapt all five native Swoole worker-error arguments to the existing public
  four-argument hook. Pass the actual exit code and retain the worker PID and
  signal without breaking application hook signatures.
- Correct eager-loading examples, database CLI help, misleading drop-table
  comments, and scaffold header templates referencing the wrong license filename.

### Changed

- Run maintainer migration scripts through the standalone `phalcon-migrations`
  Composer binary using its direct action syntax, from the checkout root,
  without an implicit force flag.
  Generate connection-local references with `--skip-ref-schema`. Keep the runner
  optional for consumers and include it in Core development dependencies.
- Require native baseline schema/model checks in both dependency CI jobs,
  including custom database names, InnoDB/collation/foreign-key inspection,
  history preservation, long tokens, nested writes, and transaction rollback.

- Make database maintenance instructions explicit through `config.deployment`
  or an application task's arrays. Configured keys replace task defaults;
  omitted keys preserve them. Keep `drop`, `truncate`, `fix-engine`, `insert`,
  `optimize`, `analyze`, and `reset`. Unconfigured operations issue no queries.
- Publish stable 4.0.0 metadata with an upgrade/retirement inventory and explicit
  schema ownership and application acceptance requirements. Remove resolved
  legacy-runtime design questions.
- Consolidate development on `master` and preserve published releases through
  tags. Retire version and merged work branches; fold the untagged 3.11.2
  maintenance work into this release. `dev-master` now follows breaking 4.0 work.
- Maintain only Core 4.x. End support for all earlier versions, including
  `zemit-cms/core`, with no bug fixes, security fixes, or backports. Preserve
  historical tags and align installation and support guidance with stable 4.x.
- Align Core and App at 4.0.0. App uses Core `^4.0` and a tested stable lockfile;
  `master` remains available as `4.0.x-dev` for deliberate development testing.
- Document the App 4.0 skeleton's stable installation path and opt-in baseline
  for persisted features. Record isolated consumer/schema acceptance and keep
  production-data, external delivery, and SSO checks in application rollouts.
- Keep the roadmap focused on upcoming relationship and scaffold contracts;
  move release outcomes and durable adoption checks to their relevant guides.
- Correct JSON decoding PHPDoc to describe object flags, invalid input, and
  exceptions accurately; link native JSON exceptions to the PHP manual.
- Regenerate the public API reference for the retained Core 4 surface and link
  native `PDOException` references to the PHP manual.
- Retain the draft base-model service and initialization contracts; discard
  documentation for the retired dynamic runtime and the superseded scope proposal.
- Require password-reset, relationship-ownership, boolean-persistence, and
  aggregate database regressions in both CI dependency jobs with fail-on-skipped.
  Add shared explicit disposable-database host/socket settings while preserving
  existing local test variables.
- Document model persistence and ORM setup, validation contracts, scaffold
  options/paths and file ownership, and WebSocket callback/lifetime expectations.
- Document isolated maintainer tool setup, database test prerequisites, and
  deprecated API replacements. Refresh the roadmap, remove the resolved stateless
  impersonation defect from discussion, and retain remaining delivery/migration
  questions with their compatibility boundaries.

## 3.11.1 - 2026-09-24

### Changed

- Require Phalcon `^5.22.0` with matching IDE stubs. Align CI with the
  checksum-verified 5.22.0 release and document its opt-in PHP attribute reader
  and annotation metadata aliases. Existing docblock annotations remain the
  default; applications must upgrade their extension before installing this release.

### Fixed

- Make the shared `canForward()` guard compare effective routes using dispatcher
  defaults without mutating dispatch state. Preserve null/omitted parts and
  strict module/parameter comparisons, and match native controller/task key
  precedence. Guarded forwards to empty default route names no longer loop.
- Reuse the shared guard in the maintenance listener and stop events only when
  rerouting. The maintenance action and later listeners now execute normally
  while the original action stays blocked. Retain native-dispatcher compatibility.

## 3.11.0 - 2026-09-24

### Fixed

- Generate direct boolean rules in `addDefaultValidations()` for native boolean
  columns and integer-backed flags selected with `--boolean-columns=table.column,...`.
  Signed flags receive rules too, while ordinary integer columns retain numeric
  validation. No runtime attribute registry is needed; concrete models can
  customize the normal validation methods.
- Make `addBooleanValidation()` enforce strict accepted values (`true`, `false`,
  `1`, `0`, `'1'`, `'0'`) and nullability. Generated rules use the protected
  `normalizeBooleanAttribute()` helper to convert accepted integer-backed flags
  to 0/1 before validation/save, with optional empty values becoming null.
  Invalid input remains rejectable. The existing three-argument validation
  method and interface signatures remain compatible with downstream overrides.
- Normalize accepted soft-delete flag input before existing lifecycle rules.
  Boolean validation no longer relies on Numericality's pre-5.20.3 empty-value
  bypass. See the scaffolding guide for generation and customization examples.

### Changed

- Raise the optional/development Guzzle baseline to `^8.2.0` and OAuth2
  client to `^2.9.1`, the compatible provider release. Guzzle 8 uses PSR-7
  and Promises 3 and validates request methods, headers, and options more
  strictly; review custom HTTP integrations before updating.
- Update the cache, CodeQL upload, OpenSSF Scorecard, and zizmor CI actions
  and pin the upgraded versions to immutable commits.

## 3.10.8 - 2026-09-21

### Fixed

- Inherit Phalcon 5.21.0's initialized `dirtyRelated` and `skipped` model
  properties instead of redeclaring them, avoiding a PHP inheritance fatal error.
  Applications upgrading the extension must install this Core release together with it.
- Guard password-reset rollback cleanup when a save hook has already ended
  the transaction, preserving the original failure under Phalcon 5.21.0.

### Changed

- Raise the native Phalcon and IDE-stub requirements to `^5.21.0`, pin CI to
  the checksum-verified release built with Zephir 1.5.0, and update runtime
  documentation and the application skill's container example.
- Document the specialized inherited random helper type without redeclaring
  its native property or maintaining duplicate Phalcon stubs for Psalm.
- Rebase model IDE-stub patches on 5.21.0's reorganized declarations and
  expanded PHPDoc, retaining the existing signature and iterable annotations.
- Recheck the five remaining deprecated interface holds against native
  signatures so upstream migration changes trigger a compatibility review.
- Add compatibility coverage for inactive and nested transactions, native
  `findFirst()` eager loading, validation, and form option isolation.
- Load the CI database settings into the PHPUnit environment and fail the
  native compatibility gate if any of its required checks are skipped.
- Allow the abandonment status of the optional Instagram provider's
  `jakeasmith/http_build_url` dependency in maintainer audits until that
  integration is migrated. Vulnerability checks remain enforced.

## 3.10.7 - 2026-09-12

### Security

- Renew the PHP session ID before persisting authenticated identity, including
  password/OAuth login, impersonation, and refresh. Remove the old identity
  before renewal so a known anonymous or previous cookie cannot inherit the
  replacement identity. Preserve unrelated session data and reject failed
  renewal before writing elevated identity. Stateless and custom database
  identity storage retain their existing persistence contracts.
- Remove the shared JWT signing-key fallback and reject missing, blank, or
  legacy public keys when signing or validating tokens. Configure a private
  `SECURITY_JWT_PASSPHRASE` before using JWT authentication; anonymous bootstrap
  remains available. Invalid credentials still receive a generic HTTP 401.
- Reject deleted users during token-backed authentication and impersonation.
  Replace stateless identity payloads instead of merging stale impersonation
  fields into a new login or return-to-self token.
- Clear cached users and model ACL roles on identity changes. Restore model
  security guards after user-lookup or ACL exceptions, including nested guards.
- Default CORS to no allowed origins and no browser credentials. Wildcards now
  emit `*` without credential grants; explicit origin allowlists support
  credentials and responses vary by Origin for shared caches.
- Reject PHQL expressions in request filter, order, and group field selectors,
  closing function/bracket query injection paths. Keep identifier/relation
  selectors, bound values, configured order aliases, and controller-owned
  default expressions supported.
- Require a private encryption key, rejecting the shared legacy key before
  resolving `crypt`. Support `base64:` encoded key bytes and operational
  AES-256-GCM defaults with non-empty associated data.
- Expire password-reset records and consume them conditionally in the same
  transaction as the password update. Use matching salt policies for token
  hashing/verification, hash new passwords, reject legacy undated records,
  and expose protected notification and persistence/password hooks.
- Bind OAuth2 state to the provider and session, expire and consume it before
  code exchange, and enforce validation in `getAccessToken()` itself. Preserve
  configured PKCE verifiers across requests and reject replay after failed
  exchanges as well as successful ones.
- Enforce configured direct-child ownership after both primary-key and
  relationship-key lookups, before nested assignment can mutate or expose a
  foreign record. Rejections retain the existing HTTP 400 exception convention.
- Bind composite lookup values by column name rather than request key order.
  This prevents wrong-record selection and a combined nested-write bypass that
  could overwrite/reparent a foreign child despite ownership enforcement.
  Empty key definitions no longer trigger unconstrained record lookups.

### Fixed

- Keep nested relation column maps out of native scalar assignment, preventing
  `Illegal offset type` warnings on valid mapped child payloads. Preserve scalar
  mappings, array/JSON values, nested field allowlists, and strict relation checks.

### Upgrade Notes

- See [security hardening upgrade notes](guides/security-hardening.md) before
  deploying. Applications using a default key, wildcard credentialed CORS,
  request-supplied query expressions, or custom identity persistence need review.
  Review reset hashing/delivery hooks and restart pending reset/OAuth flows.
  Preserve existing encryption keys and associated data until a reviewed data
  migration is ready; key rotation is not automatic. JWT lifetimes and session
  revocation policy are unchanged.
- Review nested write policies and custom related-record resolvers. Direct-child
  ownership remains opt-in; existing adoption, belongs-to, through-relation,
  and field-allowlist policies are unchanged. No schema migration is required
  for these relationship fixes.

## 3.10.6 - 2026-09-11

### Security

- Enforced JWT validation at the identity consumer boundary. Invalid access
  and refresh credentials now raise a generic HTTP 401 before their subjects
  are trusted, session identity is accessed or rotated, or replacement tokens
  are issued. This rejects expired tokens, signature failures, incorrect token
  ids, issuer/audience mismatches, future time claims, and malformed inputs.
- Prevented malformed explicit credentials from falling back to PHP session
  authentication or being sanitized into valid tokens. Empty optional token
  fields and requests without credentials retain their existing behavior.
- Kept API authentication-error rendering independent of identity resolution,
  including role behavior hooks, debug output, and cache headers, so rejected
  credentials produce an uncacheable 401 without exposing token diagnostics.

### Fixed

- Added identity-consumer regressions using real Phalcon JWT validation,
  synthetic signing keys, and isolated storage, including refresh atomicity,
  stateless identity, impersonated identity preservation, and HTTP dispatch.
  The public JWT validator still returns its error array; custom consumers must
  explicitly reject non-empty results. See the
  [consumer upgrade notes](guides/identity-and-permissions.md#jwt-validation-and-upgrades).

### Changed

- Aligned the security support policy with the maintained 3.10.x release line
  and regenerated the API reference for the JWT validation and HTTP error contracts.

## 3.10.5 - 2026-08-28

### Changed

- Raised the runtime, matching IDE-stub, CI installer, Docker example, and
  documentation baselines to Phalcon 5.20.3. Compatibility coverage now checks
  ACL delimiter rejection, collision-safe stream keys, restricted cache
  deserialization, fail-closed URL/validator handling, escaped MySQL column
  comments, strict JWT audiences, request-bag clearing, and per-call event
  cancellation.
- Exposed Phalcon 5.20.3's cache `allowedClasses` deserialization policy through
  `CACHE_ALLOWED_CLASSES` while preserving object-cache compatibility by
  default, documented safer scalar/list configurations, and reinforced
  Argon2id/bcrypt guidance for Phalcon's deprecated legacy password hashes.
- Refreshed the GitHub Actions checkout and PHP setup actions to immutable,
  Node.js 24-compatible releases and retriggered default CodeQL analysis after
  GitHub recorded an infrastructure-only run with no executed steps.
- Made the release checklist require generated API synchronization, exact-SHA
  CI before tagging, signed-tag verification, curated GitHub release notes,
  Packagist SHA verification, and a successful Docs deployment.

### Fixed

- Made a `false` result from any `rest:beforeSave` listener final for that save,
  so a later listener cannot accidentally override an authorization or policy
  denial. The reusable events-aware trait also exposes the same per-call option
  without mutating the manager's global setting.
- Forced full phpDocumentor parsing during `composer docs` so regenerated API
  output cannot retain stale signatures from the local documentation cache.
- Kept generated coverage/NPM lock artifacts and Sonar-only QA configuration
  out of Composer release archives.

## 3.10.4 - 2026-08-26

### Changed

- Raised the runtime and CI baseline to Phalcon 5.20.2 with Zephir 1.3.0. The
  latest official 5.20.1 IDE stubs remain the matching API surface because
  Phalcon 5.20.2 changes no public API.
- Aligned PHPUnit with Phalcon 5.20.2's stricter test posture by failing on
  notices, deprecations, and PHPUnit deprecations and printing each trigger.

### Removed

- Removed the temporary Phalcon 5.20.1 literal-route notice suppression from
  `PhalconKit\Mvc\Router`; Phalcon 5.20.2 fixes the index rebuild upstream.

## 3.10.3 - 2026-08-25

### Fixed

- Corrected `PhalconKit\Support\Version` to report 3.10.3; release 3.10.2
  inadvertently retained the previous 3.10.1 runtime version tuple.

## 3.10.2 - 2026-08-25

### Changed

- Raised the runtime, IDE-stub, CI, and Docker-example baseline to Phalcon
  5.20.1 so applications receive its security hardening across HTML output,
  redirects, storage, sessions, encryption, database dialects, logging,
  filtering, images, trusted proxies, and routing.
- Added focused compatibility coverage for the Phalcon APIs exposed through
  PhalconKit's providers and wrappers.

### Fixed

- Suppressed only Phalcon 5.20.1's confirmed literal-route index notice while
  rebuilding PhalconKit router indexes; later Phalcon releases use the native
  fix without the compatibility handler.

## 3.10.1 - 2026-08-20

### Changed

- Updated guides and shipped agent references for the breaking App 2.0 layout:
  Composer-autoloaded classes in `src/`, the simplified `App\Config`
  composition root at `src/Config.php`, runtime entrypoints in `bin/`, and
  maintainer helpers in `scripts/`.
- Aligned the optional WebSocket reference with App 2.0's `bin/websocket`
  entrypoint, loopback-first Swoole defaults, extension guard, and least-
  privilege `MainTask::listen` permission.
- Refreshed the tested Composer dependency floors for the AWS SDK, Flysystem's
  local adapter, and MIME-type detection. Guzzle remains on the compatible 7.x
  line because the current OAuth2 client ecosystem does not yet accept Guzzle 8.
- Replaced the temporary audited Phalcon 5.19 IDE-stub branch pin with the
  stable `phalcon/ide-stubs` 5.19 release constraint and restored strict
  Composer validation locally, in CI, and in the runtime-upgrade guide.

## 3.10.0 - 2026-08-19

### Changed

- Pinned the temporary Phalcon 5.19 IDE-stub branch to the audited commit and
  hardened CI with release-archive checksum verification, lowest-dependency
  coverage, package/platform validation, and a required Imagick compatibility
  gate.
- Declared the local Flysystem adapter and MIME detector as direct runtime
  dependencies at their first PHP 8.5-clean releases, preventing deprecated
  transitive floors from leaking output during filesystem initialization.
- Documented the distinction between the core suite's 1 GB isolation ceiling
  and bounded bootstrap reuse in long-running application workers.
- Migrated PhalconKit dispatcher, database, logger, DI-property,
  scaffold, test, and public-guide surfaces from deprecated implementation
  interfaces and dispatcher aliases to canonical `Phalcon\Contracts` APIs.
- Added a stub-driven deprecation gate that audits published source and examples
  while narrowly allowlisting native Phalcon 5.x override signatures that still
  require legacy types.
- Raised the package, CI, runtime example, and static-analysis baselines to
  Phalcon 5.19.0. Until a stable 5.19 stub tag is published, development tools
  use Phalcon's official `stubs/v5.19.0` branch.
- Updated PhalconKit's shared string-length helper for Phalcon 5.19's inclusive
  minimum and maximum defaults, preserving the documented model boundaries.
- Added runtime compatibility coverage for Phalcon 5.19's callback validator,
  string-length options, DataMapper lifecycle events and cancellation, direct
  HTML input construction, and Imagick animation and opacity behavior.
- Raised the test-only PHP memory ceiling to 1 GB so the full suite can finish
  under Phalcon 5.19 instead of inheriting the application's 256 MB default.
- Reworked the developer guides into a latest-version learning path with a
  complete resource walkthrough, practical cookbook, troubleshooting guide,
  clearer ownership rules, and more runnable verification examples. Official
  Phalcon references now use its rolling `latest` documentation URLs.

### Fixed

- Corrected replica configuration lookup to use `database.drivers.readonly`,
  enabled Phalcon's request-scoped sticky read/write manager by default for
  configured replicas, and reset sticky state across reused bootstrap and
  WebSocket request boundaries.
- Added opt-in PDO auto-reconnect configuration and privacy-conscious
  `db:connectionLost` warning logs, and completed optional JWT expected-subject
  validation using Phalcon 5.17's validator API.
- Restored the missing `pds/skeleton` development dependency required by the
  package-skeleton validation script.
- Restored the complete documentation generation pipeline behind `composer docs`
  so external API links and MkDocs navigation are regenerated with the API.
- Removed the documentation generator's implicit write to the sibling website
  repository; publishing generated output is now an explicit maintainer step.

## 3.9.0 - 2026-08-11

### Changed

- Raised the package, CI, IDE-stub, runtime-guide, Docker-example, and native
  documentation baselines from Phalcon 5.17.0 to Phalcon 5.18.2. The official
  5.18.1 IDE stubs remain the matching API surface because Phalcon 5.18.2 only
  changes the extension distribution archive.
- Updated synthetic database result fixtures for Phalcon 5.18's lazy
  resultset materialization and counting behavior.
- Refreshed the tested Composer dependency floors for AWS SDK, Flysystem,
  Guzzle 7, PhpStorm attributes, the OpenAI PHP client, and phpdotenv while
  retaining Guzzle 7 compatibility for the OAuth2 client ecosystem.
- Corrected the stale 5.18.1 metadata in Phalcon's official 5.18.2 PECL archive
  during CI installation and now verify both the extension and public version
  API before Composer and test jobs continue.
- Expanded compatibility coverage for nested native eager-loading graphs and
  the AWS SDK and Flysystem provider boundaries.
- Excluded local agent runtime state from manually generated Composer
  archives.

### Fixed

- Bridged Phalcon 5.18 native eager-loading results from `Model::setRelated()`
  into PhalconKit's read-only relationship cache so property access,
  `getRelated()`, exports, and native relationship-loaded checks stay
  consistent without marking eager-loaded records for persistence.
- Preserved absolute controller/action view paths in PhalconKit's slug-fallback
  wrapper so Phalcon 5.18.1's restored absolute-path rendering support remains
  reachable through `render()` and `getRender()`.

## 3.8.0 - 2026-07-21

### Changed

- Raised the package, CI, IDE-stub, runtime-guide, Docker-example, and native
  documentation baselines from Phalcon 5.16.0 to Phalcon 5.17.0.
- Migrated the model security behavior from Phalcon's deprecated legacy ACL
  adapter interface to the canonical `Phalcon\Contracts\Acl\Adapter\Adapter`
  contract while retaining compatibility with native ACL adapters.

## 3.7.2 - 2026-07-16

### Fixed

- Replaced redundant eager-loading entity assertions with a deterministic
  runtime contract check, keeping both current local and GitHub PHPStan type
  models valid.
- Preserved valid 400-599 statuses from MVC `HttpException` failures through a
  configurable `router.httpException` error-action route, synchronized the
  shared Phalcon response status and standard reason phrase, exposed safe API
  REST messages, and kept expected request failures out of the HTTP 500 debug
  path.
- Routed unexpected production MVC exceptions through `router.fatal` instead
  of the incompatible `router.error`/`index` target, while keeping their
  details out of bundled production error responses.
- Kept PhalconKit debug backtrace frame normalization from exhausting PCRE
  backtracking limits on large runner-generated exception pages.
- Added a local-only test fixture for visually inspecting rendered debug error
  pages without packaging it as a public asset.

## 3.7.1 - 2026-06-23

### Fixed

- Removed the localhost-only debug smoke-test page from packaged public assets.

## 3.7.0 - 2026-06-23

### Changed

- Adapted PhalconKit debug output to Phalcon 5.16's renderer pipeline with a
  PhalconKit-owned inline renderer, embedded base64 logo, and wrapped table
  styling, removing remote debug CSS, JavaScript, and logo asset loading from
  exception pages.
- Refined PhalconKit debug backtrace frames so file and line metadata stay
  visible while source context expands separately, with focused-line and
  full-file source controls.

## 3.6.0 - 2026-06-23

### Changed

- Prepared the package, CI baseline, runtime upgrade guide, reusable skill
  references, and Phalcon documentation links for Phalcon 5.16.0 by raising
  the `ext-phalcon` and `phalcon/ide-stubs` floors.

### Fixed

- Kept PhalconKit debug table header normalization stable with Phalcon 5.16.0's
  one-row debug table markup.

## 3.5.2 - 2026-06-19

### Fixed

- Stopped the bundled API error controller from inheriting model-backed REST
  CRUD/query actions, so unexpected routes such as `/api/error/save` no longer
  try to infer and load an `Error` model before returning status responses.

## 3.5.1 - 2026-06-19

### Fixed

- Fixed controller model inference so PHP built-in classes such as `Error` are
  not treated as loadable Phalcon models, and `loadModel()` now fails with a
  clear PhalconKit service exception before delegating invalid model names to
  Phalcon's models manager.

## 3.5.0 - 2026-06-18

### Changed

- Bumped optional/dev Composer constraints for AWS SDK, Guzzle, and the OpenAI
  PHP client to match the current supported dependency set.
- Prepared the package, CI baseline, runtime upgrade guide, and Phalcon
  documentation references for Phalcon 5.15.0 by raising the `ext-phalcon` and
  `phalcon/ide-stubs` floors.

## 3.4.0 - 2026-06-17

### Added

- Added configurable relationship save behavior for direct child relations,
  including opt-in direct ownership enforcement, unowned child adoption
  control, per-alias overrides, direct soft-delete auto-restore, and
  env-backed bootstrap defaults under `model.relationship`. Defaults
  preserve legacy direct-relation save behavior for the 3.x line.
- Added a Psalm Redis extension stub so static analysis can run in development
  environments where `ext-redis` is not loaded.

### Fixed

- Fixed optional IMAP and Redis provider tests so they skip cleanly when the
  matching PHP extension or session handler is unavailable.

## 3.3.0 - 2026-06-16

### Changed

- **Breaking:** Disabled Blameable audit table writes by default. Applications
  that need audit rows must opt in with `auditEnabled => true`; blameable
  attribution fields and user relationships still initialize normally.

## 3.2.0 - 2026-06-16

### Added

- Added a Phalcon runtime upgrade guide covering extension, Composer, IDE stub,
  Docker, CI, and application compatibility checks for patch-level Phalcon
  upgrades.

### Changed

- Prepared the package and CI baseline for Phalcon 5.14.2 by raising the
  `ext-phalcon` and `phalcon/ide-stubs` floors and updating the GitHub Actions
  Phalcon install pin.

### Fixed

- Restored JSON body parameter support for REST body requests without merging
  query, form, or alternate-method body parameters into the save payload.
- Updated PhalconKit custom validators to use Phalcon 5.14.2's consolidated
  `allowEmpty` handling, including per-field maps.
- Kept the Blameable audit-table guard from treating an unavailable database
  connection as a missing audit table, preserving fake/no-database audit
  behavior while still skipping known missing audit tables.

## 3.1.4 - 2026-06-16

### Changed

- Normalized mailer driver and SMTP encryption config case-insensitively,
  validated mailer option shapes, and failed fast on unsupported values before
  send-time network behavior.
- Replaced internal references to deprecated Phalcon events interfaces with
  their `Phalcon\Contracts\Events` equivalents.
- Relaxed `modelHasColumn()` PHPDoc to match its nullable string contract so
  Psalm accepts the controller trait implementation.

## 3.1.3 - 2026-06-12

### Fixed

- Fixed REST action failure status resolution so empty
  `Phalcon\Messages\Messages` collections are treated as no-message failures
  instead of generic validation failures.

## 3.1.2 - 2026-06-11

### Added

- Added `modelHasColumn()` to REST controller model helpers so applications can
  conditionally compose model-backed behavior from generated column maps or
  Phalcon model metadata.

## 3.1.1 - 2026-06-11

### Added

- Added dispatcher security regression coverage confirming that
  `acl.attributes=false` disables controller attribute scanning and leaves
  config-only ACL applications on the legacy permission path.

### Changed

- Raised Composer suggested and development dependency floors for
  `aws/aws-sdk-php`, `guzzlehttp/guzzle`, and `phalcon/ide-stubs` to the latest
  compatible patch/minor releases validated against the `3.1.x` line.
- Refocused the active roadmap on the next REST controller scaffold-readiness
  block after the `3.1.0` REST ergonomics and policy-attribute work shipped.

## 3.1.0 - 2026-06-11

### Added

- Added controller/action policy attributes for REST permission declarations:
  `AllowRoles`, `PermissionFeature`, and `AttachBehavior`. Attributes compile into
  the existing permission config shape, support direct roles and feature-based
  grants, and can attach action-scoped controller behaviors.
- Added shared permission-name normalization so ACL checks accept camelCase and
  dash-case action names while recommending dash-case as the canonical route and
  permission key. Dispatcher security also accepts route-style controller aliases
  while continuing to prefer controller class names.
- Added the env-backed `acl.attributes` config switch (`ACL_ATTRIBUTES`). It
  defaults to enabled so controller attributes work out of the box; config-only
  applications can set it to `false` to skip controller reflection during
  permission and behavior checks.
- Added array-friendly REST/query policy setters and merge helpers. Controllers
  can now pass plain arrays to field, condition, join, eager-loading, count,
  distinct, cache, bind, group, having, column, order, and find policy methods;
  PhalconKit normalizes them into internal `Collection` instances.

### Changed

- Updated REST examples, bundled API controllers, migration guidance, and
  shipped app-developer skill references to document array-based policy
  initialization while preserving `Collection` compatibility.
- Documented that downstream controllers overriding REST/query policy setters
  or merge helpers must widen their method signatures to the new
  `array|Collection` input contracts.

## 3.0.4 - Unreleased

### Changed

- Refocused the roadmap and testing priorities on the active `3.0.x` release
  train after the `3.0.3` maintenance release.
- Completed the current P0 testing-roadmap pass for REST controller policies,
  model trait regressions, and optional-service skips.
- Completed the current P1 testing-roadmap pass and promoted provider/support
  contract tests as the next active roadmap block.
- Completed the current P2 testing-roadmap pass and promoted router/dispatcher
  contract tests as the next active roadmap block.
- Completed the current P3 and P4 testing-roadmap passes and promoted REST
  controller scaffold readiness as the next active roadmap block.
- Added router and dispatcher contract coverage for MVC defaults and not-found
  routing, CLI defaults, WebSocket task routing, dispatcher action
  normalization, and MVC/CLI/WebSocket listener attachment boundaries.
- Added scaffold output coverage for the current controller helper contract,
  TypeScript interface/abstract/model/service output, TypeScript export index
  generation, and force-safe TypeScript file writes.
- Cleaned completed P0 through P4 testing-priority inventory out of active docs
  and refocused the roadmap on `3.0.4` release readiness.
- Fixed the eager-load through-relation regression test setup so MySQL metadata
  discovery uses regular throwaway tables instead of connection-scoped
  temporary tables.
- Added no-database REST regression coverage for `findWithAction()` prepared
  find/count metadata reuse and unauthorized relationship short-circuiting.
- Added no-database REST regression coverage for `findFirstWithAction()`
  parent-path expansion when a configured nested relationship allows the parent
  request path.
- Added no-database eager-loader regression coverage for nested tree
  construction, terminal constraint placement, and missing nested relation
  failures before query execution.
- Added controller query-behavior coverage for `rest` events-manager lifecycle
  execution.
- Added provider contract coverage for configured provider catalog integrity,
  shared core-provider resolution, and configured helper aliases.
- Added support option and collection-policy coverage for replacement, shallow
  nested merge boundaries, null-valued policy entries, and explicit empty
  intersections.
- Added support helper coverage for empty flatten/replacement inputs and
  printable UTF-8 preservation during non-printable character filtering.
- Added no-database REST save assignment coverage for `rest:beforeAssign`
  payload, save-field, and map-field mutations.
- Added no-database REST query initialization coverage for permission, filter,
  and search condition composition.
- Added no-database REST response-field coverage for view variable replacement
  without leaking Phalcon internal view state.
- Added no-database model cache invalidation coverage for unchanged and changed
  snapshot saves.
- Normalized optional-service skip messages for ClamAV startup and locked
  database preflight failures, with direct coverage for the shared formatter.
- Added a public independence disclaimer clarifying that Phalcon Kit is not
  affiliated with, endorsed by, or sponsored by the official Phalcon project.

## 3.0.3 - 2026-06-10

### Fixed

- Fixed scaffolded many-to-many relationship aliases so canonical junction
  tables keep short target aliases while contextual intermediate tables use
  explicit aliases that do not collide with direct `hasMany` relationships.
- Fixed eager loading for single-parent through relations so repeated
  intermediate rows attach each target model only once per parent.

## 3.0.2 - 2026-06-09

### Fixed

- Fixed the default MySQL PDO init command so configured session `sql_mode` and
  `block_encryption_mode` values are applied when the database connection opens.

## 3.0.1 - 2026-06-08

### Fixed

- Fixed GitHub Actions bootstrapping for Phalcon 5.14.1 by installing the
  upstream release PECL asset directly when the setup action resolves the
  still-current PECL package as Phalcon 5.14.0.
- Fixed SonarQube Cloud automatic-analysis scope by adding the
  `.sonarcloud.properties` file that Autoscan reads, keeping the external
  Quality Gate focused on runtime framework code under `src/`.
- Fixed scaffold generation flags so `--no-tests`, `--no-enums`,
  `--no-get-set-methods`, and `--no-set-source` consistently affect generated
  model artifacts, while abstract models now set the original database table
  source by default.

## 3.0.0 - 2026-06-08

### Upgrade Notes

- Compatibility break: requires Phalcon 5.14.1 or newer on the 5.x line.
- Compatibility break: cancellable model aggregate event fallbacks now return
  native-contract-safe neutral values for canceled `count()`, `sum()`, and
  `average()` calls (`0` or `0.0`) instead of `false`.

### Changed

- Raised the Phalcon runtime baseline to 5.14.1, updated CI to install the
  matching extension, refreshed current Phalcon documentation references to
  5.14, and moved development stubs to `phalcon/ide-stubs` 5.14.x.

## 2.7.0 - 2026-06-08

### Added

- Added `Model::getSnapshotChangedFields()` for snapshot-based changed-field
  detection with column-map normalization, nullable SQL `"NULL"` handling,
  ignore-list support for lifecycle fields, and native `getChangedFields()`
  fallback when no snapshot exists.

### Changed

- Added count-action request support for `?count=groupedCount,bucketTotal,totalCount`
  style metadata selection, matching list and find-with embedded count syntax.
- Refocused the repository roadmap on active `2.7.x` release blocks and
  clarified maintainer planning discipline for roadmap, discussion, changelog,
  guide, and shipped-skill updates.
- Added SonarQube Cloud project-scope configuration so the external Quality
  Gate analyzes runtime framework code under `src/`, while tests, workflow
  hardening, dependency audit, and package metadata stay covered by their
  dedicated local and GitHub checks.
- Centralized optional database and Redis test preflight skips so local and CI
  output distinguishes unavailable infrastructure from real test failures.
- Expanded REST field-policy documentation and no-database regression coverage
  for save, map, expose, filter, search, and order policy semantics.
- Clarified `Support\Options` null-value behavior without widening the public
  interfaces, keeping third-party option implementers compatible.

### Fixed

- Fixed scaffolded PHP file headers so `--no-license` and `--no-strict-types`
  combinations keep normalized spacing before namespace declarations.
- Fixed REST filter field-splitting PHPDoc so PHPStan can infer joined-field
  aliases without false-positive mixed-type errors.
- Fixed OpenAI provider configuration drift by exposing canonical bootstrap
  keys (`apiKey`, `organization`, `project`, `baseUri`) while preserving
  legacy `secretKey`, `organizationId`, and `projectId` aliases as fallbacks.
- Fixed REST filter and search enabled-map policies so boolean-like config
  values such as `'off'`, `'false'`, and `'0'` disable fields instead of being
  treated as truthy PHP strings.
- Fixed REST count response and embedded list-count policy enabled maps so
  boolean-like config values such as `1`, `'1'`, `'yes'`, `0`, `'0'`, and
  `'off'` are interpreted consistently with request enabled-map values.
- Fixed embedded REST list-count requests so an integer `0` disables count
  metadata consistently with string `'0'` and boolean `false` instead of being
  rejected as an invalid request type.
- Fixed REST eager-load request selection so scalar disabled values such as
  integer `0`, string `'0'`, and string `'false'` request no relations instead
  of producing invalid-type or unauthorized-relationship errors.
- Fixed REST configured `with` enabled maps so disabled relation values are
  removed from default eager-load graphs and request allow-lists before they
  reach the eager loader.
- Fixed POST/PATCH REST parameter collection so numeric-list request bodies are
  not duplicated by merging method-specific body sources, preventing one-row
  batch saves from being persisted twice.
- Fixed CLI output so nested Phalcon model messages serialize as JSON-safe
  arrays, and user password updates now report targeted misses with a matched
  count instead of an ambiguous empty-error save failure.
- Fixed user CLI create operations to instantiate the configured user model and
  left user CLI actions overridable so apps can extend core behavior without
  copying the full task implementation.
- Fixed model replication read selection so an enabled read replica is returned
  after the lag window expires, while recent writes still pin reads to the write
  connection.
- Fixed model cache blacklist checks so malformed application-provided values
  are ignored instead of causing PHP `instanceof` errors during cache behavior
  setup.
- Fixed eager-loading finder parameter normalization so native Phalcon string
  `columns` selections are expanded with the root `*` column instead of causing
  a PHP `TypeError`.
- Fixed eager loading for custom traversable `ResultsetInterface`
  implementations so `findWith()` and `Loader::fromResultset()` honor the
  public resultset contract instead of requiring Phalcon's concrete resultset
  classes.
- Fixed eager-loading resultset subject validation so custom resultsets reject
  non-model rows and mixed model classes consistently with array subjects.
- Fixed dynamic eager-loading `findWithBy*()` helpers so custom traversable
  `ResultsetInterface` results are loaded instead of being treated as empty
  because they are not countable.
- Fixed eager-loading array subjects so keyed, sparse, or empty model arrays
  passed to `Loader::fromArray()` normalize correctly instead of failing class
  inference.
- Fixed REST filter-field policy handling so null/unconfigured policies remain
  unrestricted for legacy controllers while empty policies still reject every
  client filter.
- Fixed single-entity REST save failures so explicit HTTP client-error codes
  carried by Phalcon messages, such as invalid create/update intent or missing
  update targets, are preserved instead of always returning 422.
- Fixed REST delete, restore, and reorder failures so unsuccessful model
  operations return an error response and preserve explicit 4xx model message
  codes instead of returning a successful 200 response with a false body.
- Fixed `Support\Options::removeOption()` so stored null-valued option keys can
  be removed from the raw option array.

## 2.6.0 - 2026-05-26

### Added

- Added opt-in `eventsManager.listeners` configuration so applications can
  attach class-based or service-based listeners to the shared Phalcon events
  manager during bootstrap with explicit priorities.
- Added opt-in strict relationship assignment for models so API/resource layers
  can reject non-whitelisted relation aliases, unknown complex relation
  payloads, and malformed nested relation values without changing the default
  legacy assignment behavior.

### Fixed

- Fixed audit `before` and `after` snapshots so assigned relationship or
  transient payloads from `toArray()` are excluded, keeping audit JSON limited
  to mapped model columns.
- Fixed REST CSV exports so invalid CSV options now throw PhalconKit HTTP
  exceptions with status `400`, while CSV writer failures are wrapped in scoped
  runtime exceptions instead of leaking League CSV exceptions through the
  controller API. CSV responses now use League CSV's `toString()` method instead
  of its deprecated string cast.
- Fixed runtime-sensitive assertion paths in model behaviors, model metadata
  helpers, eager-loading helpers, and controller model lookup so invalid
  framework state now raises contextual PhalconKit exceptions even when PHP
  assertions are disabled.
- Fixed replica read/write listener attachment so repeated replication
  initialization does not register duplicate model write-event callbacks.
- Fixed model cache invalidation so mutable model events clear the shared
  model cache for creates, deletes, restores, reorders, or changed snapshots,
  while unchanged snapshot saves no longer trigger a cache clear.
- Fixed PhalconKit's internal version helper so `core.version` reports the
  tagged `2.6.0` release version.

## 2.5.0 - 2026-05-26

### Added

- Added request-time eager-load selection for REST `findWithAction()` and
  `findFirstWithAction()`, allowing clients to request an allowed subset of the
  controller's configured `with` graph while keeping `findAction()` relation-free.

## 2.4.0 - 2026-05-26

### Added

- Added opt-in REST order-field policies so controllers can restrict
  client-controlled `order` parameters to explicit public fields or
  public-to-query aliases while preserving legacy unrestricted ordering when no
  policy is configured.
- Added embedded count metadata for REST list actions, allowing clients to
  request supported `count`, `groupedCount`, `bucketTotal`, and `totalCount`
  fields while controllers can optionally restrict or block them without
  changing default list responses.

## 2.3.2 - 2026-05-26

### Added

- Added a repository-owned roadmap to replace GitHub Project tracking with
  local release blocks, planning rules, and the migrated project-card snapshot.

### Fixed

- Fixed PhalconKit debug exception pages so uncaught throwables set an HTTP
  `500 Internal Server Error` status instead of leaving the response at the
  default `200 OK`.

## 2.3.1 - 2026-05-26

### Fixed

- Fixed the model eager-loading trait's abstract `find()` and `findFirst()`
  declarations so downstream projects using PhalconKit's patched
  `phalcon/ide-stubs` do not see incompatible finder signatures.
- Aligned event-wrapped model aggregate helper defaults with PhalconKit's
  patched Phalcon model stubs.

## 2.3.0 - 2026-05-25

### Added

- Added an opt-in REST `distinctAction()` for enumerating values from explicitly
  allowed fields while preserving the normal query filters, joins, permissions,
  identity conditions, bind values, pagination, and cache options.

### Fixed

- Fixed single-entity REST save failures with validation/domain messages so they
  return `422 Unprocessable Entity` instead of `400 Bad Request`.

## 2.2.0 - 2026-05-25

### Added

- Added opt-in REST count response fields for grouped endpoints:
  `groupedCount` for the native grouped count result, `bucketTotal` for the sum
  of returned buckets, and `totalCount` for a separate ungrouped count query.
- Added named REST response envelope/view-field constants and protected
  response-view helpers so framework and application controllers can use a
  stable response contract without changing the existing JSON payload shape.

## 2.1.0 - 2026-05-25

### Added

- Added identity-only stateless mode through `identity.stateless` and the
  `IDENTITY_STATELESS` environment variable so API clients can keep the
  Phalcon session service available while carrying the identity payload in JWT
  claims instead of PHP session storage.

## 2.0.0 - 2026-05-25

### Upgrade Notes

- Requires PHP 8.5 or newer and Phalcon 5.13.x.
- Normal `PhalconKit\Bootstrap` consumers receive the PhalconKit DI container
  automatically, but custom bootstraps and tests must now provide
  `PhalconKit\Di\DiInterface` instead of relying on native-only Phalcon
  containers in framework integration paths.
- Native DI, config, service, model, and controller contract failures now throw
  PhalconKit-scoped exceptions where possible instead of depending on PHP
  assertions, late return-type errors, or raw Phalcon exceptions.
- The placeholder Gravatar provider, config entry, and guidance were removed
  because the package does not ship a maintained Gravatar client.
- The package target moved from a general Phalcon toolkit baseline to a
  Phalcon 5.13 REST API framework surface with stricter QA, generated-model
  contracts, typed DI helpers, and documented migration paths from older Zemit
  usage.

### Added

- Added PHP 8.5 as the package target and CI runtime.
- Added Phalcon 5.13.x dependency constraints, documentation references, and
  patch updates.
- Added Composer QA/security scripts:
  - `composer qa` for the full local quality gate.
  - `composer qa:composer` for Composer validation and audit.
  - `composer qa:style` for PHPCS.
  - `composer qa:static` for PHPStan and Psalm.
  - `composer qa:security` for Psalm taint analysis.
  - `composer qa:test` for PHPUnit.
  - `composer psalm:taint` for direct taint-analysis runs.
- Added script descriptions for the QA commands so `composer list` explains the
  maintainer workflow.
- Added configurable wrappers for Psalm, PHPStan, and PHPCS so local and CI runs
  share the same entry points, thread controls, memory limits, and cache paths.
- Added debug mode support to the PHPStan wrapper.
- Added GitHub issue templates, a pull request template, grouped Dependabot
  updates, private vulnerability reporting guidance, OpenSSF Scorecard, and
  zizmor workflow scanning.
- Added a manual Code Scanning triage workflow that summarizes open alerts by
  tool, category, and rule, can upload an empty SARIF replacement for one exact
  stale category, and can delete old analyses for one exact category.
- Added project-level `AGENTS.md`, `AI.md`, `.aiignore`, and public repo hygiene
  guidance.
- Added reusable PhalconKit AI skill bundles for app development and core
  maintenance under `resources/skills/`.
- Added detailed app-developer references for Phalcon baseline usage, bootstrap,
  configuration, providers, filters, validation, REST controllers, transformers,
  model mapping, scaffolding, relationships, behaviors, eager loading, identity,
  security, CLI, websocket, logging, support helpers, OpenAI runtime, testing,
  and integrations.
- Added official Phalcon documentation references to the skill set wherever
  PhalconKit extends native Phalcon features.
- Added Swoole analysis stubs so static analysis can run without requiring the
  Swoole extension to be loaded locally.
- Added Phalcon 5.13 scaffolding documentation for schema, UUID, and generated
  model updates.
- Added application config flags to `.env.testing`.
- Added this reconstructed changelog and maintainer workflow reminders to keep
  future release notes current.
- Added a simplified public README, focused project guides, support
  documentation, and updated Composer support links for docs/security metadata.
- Added public guides for architecture, models/eager loading,
  identity/permissions, and quality/maintenance.
- Added a guide index with a recommended reading order and official Phalcon
  documentation entry points.
- Added an end-to-end resource walkthrough showing schema, scaffolding,
  concrete model logic, REST controller policies, transformer output, and
  permission config.
- Added concrete provider, eager-loading, transformer-backed action, and
  advanced filter examples to the public guides.
- Reframed the public README and guides around user tasks, faster Phalcon REST
  API development, and schema-to-resource how-to workflows.
- Added a first REST resource tutorial with request/response examples, a legacy
  resource-walkthrough redirect, README FAQ, docs badge, and
  `zemit-cms/core` migration guide.
- Added more targeted Composer package metadata for REST APIs, scaffolding,
  eager loading, identity, permissions, CLI, and WebSocket use cases.
- Added Fractal transformer helpers for including dirty or eager-loaded model
  relations only when they have been loaded.
- Linked the public README and guide index more explicitly to the bundled AI
  skill documentation and added AI/agent guidance to the documentation issue
  template.
- Added a 0.x RESTful resource migration guide covering Phalcon DevTools model
  generation to PhalconKit scaffolding, getter-based REST policies to
  `initialize*()` policy collections, keyed joins, permission conditions,
  eager-loading graphs, custom actions, and route/action mapping.
- Expanded the RESTful migration guide with a temporary legacy bridge strategy
  for old frontend action names, old getter methods, lifecycle-event adapters,
  old `single`/`list` response keys, and staged controller migration.
- Added app API base-controller migration guidance for moving shared
  permission helpers, eager-loading helpers, transformer fallback, and
  compatibility initialization from old Zemit controllers to PhalconKit
  controllers.
- Added concrete model migration guidance covering DevTools-era models,
  generated abstracts/interfaces, default relationship/validation setup,
  app-specific alias overrides, transform behaviors, typed constants, and
  domain lifecycle hooks.
- Added application config migration guidance for moving root config imports,
  module constants, model mappings, provider overrides, permission fragments,
  task permissions, integration settings, and secrets from Zemit-era config to
  PhalconKit-era config.
- Added permission-fragment migration guidance covering unified `components`,
  condition-remover behavior classes, workflow-specific features, legacy action
  names, direct model method permissions, and renamed domain models.
- Expanded RESTful migration guidance with status/node model invariants,
  metadata-derived nested save fields, and computed order aliases.
- Expanded RESTful migration guidance with loader path normalization,
  application/devtools bootstrap migration, app module base-class migration,
  and simple-resource controller examples.
- Expanded RESTful migration guidance with the actual 0.4.46 to dev-master
  code gap, the improved event-driven behavior system, and the lean concrete
  model pattern enabled by scaffolded abstracts/interfaces.
- Clarified that legacy REST bridge traits shown in migration examples are
  app-owned compatibility code unless promoted into a small, opt-in, tested
  core compatibility namespace.
- Added a maintainer discussion log for open API design questions that should
  not change public behavior without a concrete use case.
- Added a phased testing roadmap for growing coverage from pure support units
  through behavior, provider, REST, model, relationship, eager-loading, and
  scaffolding tests.
- Added direct low-level unit coverage for array helper, options, exposer,
  filter sanitizer, validator, slug, and utility behavior.
- Added direct unit coverage for custom helper factory registration and the
  static helper facade.
- Added broader low-level unit coverage for options managers, filter factory
  wiring, PHP runtime helpers, status-code aliases, debug assets, array/string
  formatting helpers, JSON escaping, translation adapters, and exception
  subclasses.
- Added additional low-level coverage for raw Fractal serialization,
  transformer/manager contracts, and locale lookup helpers.
- Added component-level coverage for event firing and injectable DI service
  caching.
- Added unit coverage for environment casting/defaults, config append merges,
  provider base contracts, and common support provider registrations.
- Added low-level coverage for database column constants, logger manager
  adapters, URL normalization, security random UUID helpers, and request
  origin/preflight edge cases.
- Added framework-glue coverage for HTTP responses, MVC module routes, MVC
  module service wiring, collection policy edge cases, config-backed model
  maps, and common provider services.
- Added low-level coverage for bootstrap provider/module error paths, CLI
  argument parsing, CLI/WebSocket constructors, MVC application/view wrappers,
  and CLI exception/router serialization helpers.
- Added service-provider unit coverage for core DI registrations, common
  framework services, configured logger/filter/security services, and locale
  session/http priority edge cases.
- Added a fallback path for the PHPUnit coverage wrapper so
  `composer test:coverage` works with Xdebug even when the optional
  `phpunit-coverage` helper is not installed.
- Added more unit coverage for provider registration paths, JWT helper
  round-trips, and REST query state initialization/merge edge cases.
- Added focused branch coverage for sprintf helpers, logger adapters, slug
  normalization, injectable property fallback, event-manager guards, and query
  field presence helpers.
- Added `ExceptionInterface`, `ConfigurationException`, `ServiceException`,
  `HttpException`, `InvalidArgumentException`, `LogicException`, and
  `RuntimeException` so framework exceptions can remain catchable while
  preserving native PHP exception categories.
- Added typed PhalconKit DI containers with `getTyped()` and `getConfig()`
  helpers for framework code that needs explicit service contracts.
- Added a shared `ServiceResolver`, including a reusable PhalconKit container
  boundary check, for static helpers and native Phalcon extension points that
  need typed PhalconKit DI service resolution.
- Added a reviewed inline follow-up inventory to the maintainer discussion
  guide, covering identity, providers, relationships, eager loading,
  dispatcher hooks, lifecycle helpers, and test fixture decisions.
- Added maintainer discussion entries for database log correlation,
  eager-loading option propagation, REST save initialization hooks, faker seed
  modes, TypeScript scaffold defaults, and scaffold output encoding.
- Added official Phalcon documentation references to high-value framework
  docblocks for DI, routing, dispatcher, application, view, models, and
  relationship extension points.
- Added unit coverage that keeps MVC controller trait interfaces aligned with
  their abstract trait contracts.
- Added unit coverage that keeps MVC query abstract traits aligned with their
  concrete query trait implementations.

### Changed

- Reworked the README around PhalconKit's current framework role: Phalcon 5.13
  baseline, generated models, scaffolding, eager loading, REST controllers,
  identity, permissions, transformers, websocket/CLI usage, providers, filters,
  logging, helpers, and AI integration.
- Moved long-form setup, configuration, scaffolding, REST, web server, and
  release-process details out of the README and into `guides/`.
- Expanded the existing getting-started, configuration, scaffolding, REST,
  web-server/WebSocket, and release guides with practical commands, ownership
  boundaries, extension points, and decision rules.
- Clarified that `zemit-cms/core` is the historical Packagist package while
  `phalcon-kit/core` is the package name for new installations.
- Updated contributor guidance to point at the current local docs, support
  policy, changelog workflow, and QA gate.
- Updated package metadata, Composer constraints, CI runtime, and development
  dependencies for PHP 8.5 and Phalcon 5.13.
- Upgraded GitHub Actions to current compatible versions, including
  `ramsey/composer-install` v4 where available.
- Updated Phalcon model and interface patches for the Phalcon 5.13 return-type
  surface, including restored `ResultsetInterface` return declarations.
- Updated `find()` and `findInById()` related annotations and return types to
  align with the restored Phalcon `ResultsetInterface` contract without adding
  unnecessary runtime traversability checks.
- Updated `Url::get()` compatibility for the Phalcon 5.13 `replaceArgs`
  signature.
- Updated `EnvTest`, `ConfigTest`, database handling, and `.env` loading logic.
- Replaced vague inline follow-up markers in source and tests with clearer
  current-behavior comments or durable maintainer discussion entries.
- Removed stale commented-out source and test code around model relationship
  examples, dispatcher security, eager-loading options, export responses, and
  scaffolding defaults.
- Expanded production-facing PHPDoc across REST controller interfaces and
  shared controller trait contracts.
- Expanded production-facing PHPDoc across REST query abstract contracts,
  including bind, cache, conditions, fields, joins, grouping, pagination,
  ordering, persistence, and eager-loading extension points.
- Expanded production-facing PHPDoc across REST controller behavior listeners
  for query-state removal, skip flags, field policy removal, soft-delete
  condition overrides, and reserved model workflow markers.
- Expanded production-facing PHPDoc for typed model resolver getters and
  removed stale references to deprecated field/translation-table model classes
  from the model-map support tests and imports.
- Expanded production-facing PHPDoc across bootstrap config fragments, module
  wiring, REST actions, ACL/router/option contracts, helper wrappers, and
  WebSocket scaffolding so framework extension points are clearer for
  downstream consumers.
- Updated TypeScript scaffolding support for Phalcon 5.13 schema and column type
  changes, including `Column::TYPE_TINYINTEGER`.
- Hardened the REST query compiler, dynamic joins, filter semantics, permission
  conditions, identity conditions, group/order handling, and save payload
  validation.
- Improved alias-aware filtering and existential condition support in the REST
  query compiler.
- Improved field normalization for bracketed fields, related-field aliases,
  grouped filters, and flattened group/order values.
- Improved `DynamicJoins` with stricter alias validation, safer condition
  generation, better dynamic join type resolution, and null-safe behavior.
- Improved `SaveAction` and query save payload validation for create/update
  flows.
- Improved the Exposer/Builder APIs with stricter state handling and mutability
  contracts.
- Expanded Blameable audit behavior with configurable toggles, safer JSON
  handling, and audit trail improvements.
- Simplified eager-loading parent relation assignment and null handling.
- Updated OpenAI service provider setup to use the newer factory configuration
  path and default config values.
- Standardized path separator handling for cross-platform URL/path behavior.
- Updated composer archive exclusions so local QA files, generated artifacts,
  tests, stubs, and AI guidance files do not ship in release archives.
- Reworked bootstrap and service-provider registration to require PhalconKit DI
  containers, create PhalconKit default containers, and resolve framework
  services through typed DI helpers instead of native Phalcon provider
  registration.
- Updated bundled provider guidance to steer app providers toward PhalconKit DI
  and typed service helpers.
- Added migration guidance clarifying that normal `PhalconKit\Bootstrap`
  consumers get the new PhalconKit DI container automatically, while custom
  bootstraps/tests must pass `PhalconKit\Di\DiInterface`.
- Updated maintainer guidance to require useful PHPDoc/docblocks for new or
  changed public/protected framework-facing APIs.
- Expanded framework-facing PHPDoc for bootstrap lifecycle and service-provider
  contracts.
- Expanded framework-facing PHPDoc for the JWT helper and logger registry APIs.
- Expanded PHPDoc for PhalconKit DI containers, typed DI helpers, and framework
  exception contracts.
- Expanded PHPDoc for MVC application/view wrappers, REST query state,
  dispatcher listeners, WebSocket routing, and database profiling.
- Replaced commented-out source/test code with live assertions, current
  behavior comments, or durable maintainer discussion entries.
- Removed the placeholder Gravatar provider, default provider registration,
  default config section, and framework guidance references because the package
  does not ship a maintained Gravatar client.
- Made the MVC router's native `Phalcon\Mvc\RouterInterface` implementation
  explicit and documented/tested why CLI and WebSocket routers can extend the
  native CLI router plus implement PhalconKit's router interface, but cannot
  also declare `Phalcon\Cli\RouterInterface` while Phalcon 5.13 signatures
  remain incompatible.
- Normalized framework-thrown configuration, service, HTTP, logic, argument,
  and runtime failures to PhalconKit-scoped exceptions while preserving native
  PHP exception categories for compatibility.
- Cleaned ambiguous broad `@throws Exception` annotations from REST actions,
  query helpers, dispatcher plugins, CLI tasks, identity helpers, tag helpers,
  and vendor extension points so public PHPDoc names the concrete PhalconKit or
  native Phalcon exception boundary.

### Fixed

- Fixed annotations and debug providers so lean config consumers can omit
  optional adapter and URI keys without PHP warnings.
- Fixed `Bootstrap::getConfig()` so missing configuration fails with a
  `ConfigurationException` instead of relying on PHP assertions.
- Fixed the ClamAV provider extension check to validate the loaded `sockets`
  extension explicitly instead of relying on an assertion.
- Fixed JWT helper validation so invalid signer configuration, missing
  builders, and missing tokens fail with explicit framework exceptions instead
  of PHP assertions.
- Fixed logger formatter and adapter validation so invalid logger config fails
  with `ConfigurationException` instead of PHP assertions.
- Fixed tag helper service resolution so missing or invalid `assets` and
  `escaper` services fail through the shared resolver with `ServiceException`
  instead of assertion, type-error, or native DI failures, and so
  `escapeParam()` handles a null attribute without passing it to the escaper.
- Fixed MVC, CLI, and WebSocket module service wiring so registered module
  service replacements are resolved through typed PhalconKit DI checks instead
  of PHP assertions.
- Fixed HMVC application request dispatching so native DI containers and
  missing or invalid dispatcher services fail with `ServiceException` instead
  of relying on PHP assertions or late method-call errors.
- Fixed the maintenance dispatcher plugin so missing or invalid config services
  fail with `ServiceException` instead of relying on PHP assertions.
- Fixed PhalconKit dispatcher forwarding so a `module` value in the forward
  route updates the dispatcher module before delegating to native Phalcon.
- Fixed model hash helpers so missing or invalid config/security services fail
  through the shared model typed-service resolver with `ServiceException`
  instead of relying on PHP assertions.
- Fixed model identity helpers so missing or invalid identity services fail
  through the shared model typed-service resolver with `ServiceException`,
  and accept the PhalconKit identity manager contract instead of only the
  concrete manager class.
- Fixed model UUID helpers so missing or invalid security services fail through
  the shared model typed-service resolver with `ServiceException` instead of
  relying on PHP assertions.
- Fixed model locale, cache, blameable, replication, count, and lifecycle
  helpers so DI service failures are reported through typed PhalconKit service
  resolution instead of assertions, return-type errors, or raw service output.
- Fixed model behavior helpers so a native-only models manager fails with
  `ServiceException` instead of relying on repeated PHP assertions.
- Fixed model security behavior and model mapping config lookups so bad ACL,
  identity, config, or native-only DI containers fail through typed PhalconKit
  service resolution instead of raw default-DI lookups or assertions.
- Fixed mapped model instance resolution so invalid configured model classes
  fail with `ServiceException` instead of PHP assertions or late return-type
  errors.
- Fixed controller, identity, lifecycle, dynamic model, position behavior, and
  blameable audit contract checks so they fail through local `require*()`
  helpers with scoped PhalconKit exceptions instead of relying on PHP
  assertions or late method-call errors.
- Fixed slug generation so unavailable ICU transliterators fail with
  `ServiceException` and locale state is restored even when transliteration
  fails.
- Fixed metadata and session providers so lean config consumers get safe
  adapter defaults instead of undefined adapter warnings.
- Fixed session provider adapter validation so custom session adapters fail
  clearly when they do not implement `SessionHandlerInterface`.
- Fixed OAuth2 providers so Google can be constructed from lean config and
  Facebook treats `redirectUri` as optional when building the absolute callback
  URI from the current request.
- Fixed HTTP locale detection so unsupported `Accept-Language` values fall back
  through the configured allowed locales instead of being returned directly.
- Fixed Argon password hashing so lean security config can omit
  `security.argon2` cost values without PHP warnings.
- Fixed bootstrap router base route registration so lean locale config can omit
  `locale.allowed` without PHP warnings.
- Fixed model lifecycle policy lookup so model-to-policy mappings resolve
  against `dataLifeCycle.policies` instead of the model mapping table.
- Fixed data lifecycle task initialization so app tasks that populate lifecycle
  `$models` and `$policies` before `parent::initialize()` keep those mappings.
- Fixed debug HTML rewriting so regex rewrite failures throw a scoped
  `RuntimeException` instead of relying on disabled PHP assertions.
- Fixed dispatcher security forwarding so lean forbidden and unauthorized
  routes can omit unrelated route keys without PHP warnings or repeat forwards.
- Fixed REST calculation query cleanup so valid falsy conditions such as `0`
  are preserved instead of broadening aggregate queries.
- Fixed REST count queries with joins so single-column primary keys default to
  distinct root-row counts instead of duplicated joined rows.
- Fixed REST query initialization so configured aggregate columns are carried
  into prepared find options.
- Fixed MVC controller export interface signatures so they match the response
  return types and XLSX options exposed by the concrete export trait.
- Fixed REST query abstract signatures so filter conditions and save helpers
  match the optional arguments supported by their concrete traits.
- Fixed disabled translation coverage by asserting the existing `Phalcon Kit`
  translation key instead of leaving the stale `PhalconKit` test commented out.
- Fixed Redis provider unit coverage so local PHPUnit runs no longer require a
  reachable Redis daemon when the Redis extension is installed.
- Fixed eager-loaded relationship assignment for models that declare relation
  aliases as non-public properties or access aliases directly.
- Fixed REST query compiler collection normalization so associative bind maps
  and field maps preserve their keys during compilation.
- Fixed keyed REST join payload normalization so associative join collections
  can still compile payload conditions after key preservation.
- Fixed Redis session adapter detection so the session provider applies Redis
  session INI settings when the configured adapter class extends the Redis
  adapter.
- Fixed PhalconKit debug class links to point at generated Markdown API files
  and removed a redundant rewrite pass for legacy debug span markup no longer
  emitted by Phalcon 5.
- Fixed debug preview styling so expanded full-file code blocks scroll inside
  their panel, code padding is balanced, static previews show all sections
  without large source code blocks, tab switching targets Phalcon 5 panel IDs,
  and debug table headers align with their columns.
- Fixed scaffolded model tests so they bootstrap the parent unit test setup,
  cover generated initialization and validation lifecycle paths, and keep
  generated model headers, imports, enum braces, and override attributes
  compatible with PHPCS and Psalm.
- Fixed PHPUnit test discovery so fixture/double classes are not reported as
  non-TestCase warnings by `composer phpunit`.
- Fixed eager loading for non-through relations so intermediate relationship
  metadata is only read for through relations.
- Fixed eager loading when parent or intermediate relation keys are null or
  empty so missing relations are assigned without deprecated null array offsets.
- Fixed Redis provider setup so failed connection, auth, or database selection
  responses cannot produce an unusable shared Redis service.
- Fixed nullable model blame fields so generated models and optional
  validations treat SQL null values consistently across create/update saves.
- Fixed base model persistence so nullable SQL null sentinels are normalized
  before create/update/save operations and cannot be rebound as `"NULL"`.
- Fixed DB-backed PHPUnit tests so query logger/profiler checks avoid table
  scans and locked model tables are reported as skips instead of hanging.
- Fixed multibyte string precision formatting in `mb_vsprintf()`.
- Fixed logger formatter `date`/`dateFormat` handling during logger loading.
- Standardized logger configuration on `dateFormat` and `LOGGER_*_DATE_FORMAT`
  env names.
- Fixed Psalm, PHPStan, PHPCS, and PHPUnit failures caused by PHP 8.5, Phalcon
  5.13, and stricter local/CI analyzer settings.
- Fixed GitHub workflow drift where CI and local analyzer commands reported
  different Psalm results.
- Fixed stale GitHub Code Scanning results by restoring Psalm SARIF upload from
  the PHP security workflow with a stable category and error-only report output.
- Fixed Code Scanning triage guardrails so empty SARIF cleanup refuses
  non-matching tool/category pairs instead of creating unrelated empty analyses.
- Added bulk Code Scanning cleanup for every analysis category currently
  producing open alerts, with dry-run output before deletion.
- Made Code Scanning analysis deletion idempotent so already-deleted analyses
  from GitHub's eventually consistent API do not fail cleanup runs.
- Fixed noisy OpenSSF Scorecard Code Scanning output by keeping Scorecard
  published as JSON/API results instead of repository alerts.
- Fixed Composer audit handling so unlocked or lock-file-less installs do not
  fail the wrong workflow path.
- Fixed Node.js action deprecation exposure by moving workflow actions toward
  current Node 24-compatible versions where available.
- Fixed MySQL adapter exception context encoding and PDO attribute handling for
  newer MySQL driver versions.
- Fixed `executePrepared()` exception formatting and context details in the
  MySQL adapter.
- Fixed Profiler override declarations and nanosecond/second elapsed-time math
  under strict static analysis.
- Fixed false/null handling in filter condition compilation, filter semantics,
  dynamic joins, group handling, model parameter parsing, and eager-loading
  relation assignment.
- Fixed REST controller behavior setup so missing controller-local event managers
  are initialized from the DI service before priorities or listeners are used.
- Fixed invalid `preg_split()`, `preg_replace()`, `strrpos()`, `substr()`, and
  JSON encoding result assumptions surfaced by stricter Psalm checks.
- Fixed Blameable JSON normalization to avoid returning `false` from methods
  declared as `string`.
- Fixed Blameable deleted callbacks to handle null and empty values.
- Fixed validation `allowEmpty` handling for multiple empty values.
- Fixed `Env::load()` so names are only set when appropriate.
- Fixed relationship save handling after upstream Phalcon changes around dirty
  related models.
- Fixed Transformable behavior so literal values such as generated slugs named
  `range` are not invoked as PHP callable strings.
- Fixed scaffolded/generated nullable model defaults so SQL `NULL` is
  represented as PHP `null` instead of the string `'NULL'`.
- Fixed local static-analysis behavior when Swoole classes are referenced but
  the extension is not installed in the analyzer runtime.
- Fixed redundant null coalescing and key exposure logic in query/order paths.
- Fixed stale Psalm issue suppressions after the 5.13/PHP 8.5 cleanup.

### Security

- Added private vulnerability reporting guidance and public security policy
  improvements.
- Added security-focused QA entry points for Composer audit, Psalm taint
  analysis, OpenSSF Scorecard, and workflow static analysis.
- Restored Psalm SARIF publishing to GitHub Code Scanning for the current PHP
  8.5 security workflow without publishing informational Psalm notes as alerts.
- Kept Scorecard and zizmor out of GitHub Code Scanning so the Security tab
  stays focused on actionable code-analysis alerts.
- Configured zizmor to require action refs without requiring every GitHub Action
  to be pinned to a commit hash.
- Added Dependabot cooldowns and replaced the Redis CI service `latest` tag
  with an explicit version tag.
- Tightened public repository hygiene around ignored AI/tooling files and
  generated/local artifacts.

### Removed

- Removed stale Codeception configuration from the active test path.
- Removed unused analyzer configuration, exclusions, suppressions, and local
  artifacts that no longer matched the PHP 8.5/Phalcon 5.13 workflow.

## 1.0.1 - 2025-11-08

### Added

- Added request coverage for `Request::isPost()`.

### Changed

- Rebranded package metadata and documentation to `phalcon-kit`.
- Updated package docs, badges, and README references after the package rename.
- Enhanced parameter handling with typed signatures, filtering, caching, and
  helper methods.
- Improved query method signatures for more flexible return types.
- Updated Composer patch handling to `cweagans/composer-patches` 2.x.
- Updated Phalcon model/interface stub patches for more accurate return types.
- Updated CI/static-analysis workflow handling, including Psalm invocation and
  CodeQL v4.
- Updated Dependabot configuration for Composer, GitHub Actions, and optional
  NPM dependency paths.

### Fixed

- Fixed relationship delete checks so they only apply to valid resultsets.
- Fixed query primary-key resolution with `uuid` support and nullable default
  group handling.
- Fixed model interface/stub patches for more accurate Phalcon model return
  types.
- Fixed Psalm workflow output handling after SARIF upload experiments.
- Removed false-positive Psalm suppressions for undefined Swoole classes in the
  1.0.x workflow path.

### Removed

- Removed unused SARIF result cleanup and upload plumbing from the Psalm
  workflow path.

## 1.0.0 - 2025-10-28

### Added

- Added the first `phalcon-kit/core` 1.x release line after the Zemit-era
  package history.
- Added `declare(strict_types=1)` across PHP files.
- Added PHP 8.4 compatibility work and Phalcon 5.8/5.9-era support updates.
- Added UUIDv7 support in the security/random component and moved default model
  UUID generation toward application-layer UUIDv7.
- Added improved model scaffolding for generated abstracts/interfaces, typed
  getters/setters, model mappings, enum handling, indexes/references, and
  relationship metadata.
- Added generated abstract model interfaces so applications can focus custom
  models on business logic while scaffolding maps the database schema.
- Added generated model tests for scaffolded models.
- Added expanded model and controller query traits for filters, search,
  permission conditions, soft-delete conditions, group/order/limit/offset,
  joins, dynamic joins, expose/save fields, and REST actions.
- Added separate REST action traits for find, find-first, aggregate, save,
  restore, reorder, new, and index flows.
- Added response cache configuration options and richer REST response debug
  context.
- Added cache-header and Vary-header helpers in the REST response path.
- Added filter allow-list helpers and nested filter/search key flattening.
- Added `RemoveDefaultSoftDeleteConditionWhileFiltering`,
  `RemoveSoftDeleteConditionsWhileFiltering`, and filter-field presence helpers
  for permission/soft-delete behavior control.
- Added eager-loading improvements, including composite-key work and extensible
  query-builder paths.
- Added model relationship improvements for single-to-many, many-to-many,
  has-many-through style access, reusable records, and related-record save
  behavior.
- Added model instance support through `Instance` traits and interfaces.
- Added behavior removal support in model behavior traits and managers.
- Added explicit typings to many model behavior, Blameable, SoftDelete,
  Relationship, EagerLoad, Options, Cache, Query, Save, Dispatcher, Config, and
  helper APIs.
- Added websocket module/task classes and Swoole service-provider support.
- Added OpenAI, Redis, Swoole, WebSocket, database read-only/dynamic, and logger
  provider refinements.
- Added debug page assets, logger/loggers support, richer exception handling,
  and service-provider coverage.
- Added shell scripts for missing/enforced `declare(strict_types=1)` detection
  and insertion.
- Added local and CI tooling for PHPUnit, Psalm, PHPStan, PHPCS, phpDocumentor,
  Qodana, license stamping, skeleton validation, and Composer scripts.
- Added run configuration files for common project tools.
- Added broad unit test coverage for helpers, filters, security, locale,
  request/response, CLI/MVC bootstrap, models, providers, options, exposers,
  routers, URLs, and generated model behavior.

### Changed

- Reorganized package binaries, documentation generation scripts, patches, and
  Composer metadata for the PhalconKit package identity.
- Reworked package command names from `zemit` toward `phalcon-kit`.
- Reworked REST controller query initialization and response handling.
- Reworked generated model abstracts and migration resources around renamed
  fields such as `uuid`, `key`, and `label`.
- Reworked identity, JWT, impersonation, OAuth2, roles, ACL, and permissions
  internals with stricter typing.
- Reworked `Crypt` and security provider configuration for clearer cipher,
  signing, and AEAD compatibility rules.
- Reworked model event and instance traits to improve relationship state and
  related-record behavior.
- Reworked cache, export, params, relationships, events, behavior management,
  model mappings, and helper APIs for stronger type information.
- Reworked `RestResponse` around response caching, debug context, and future
  responder/domain separation.
- Reworked `NestedNativeArray`, `Exposer`, `Sprintf`, slug generation,
  UTF-8 sanitization, and JSON depth helpers.
- Reworked database replication timestamp logic and added millisecond helpers.
- Reworked debug HTML/CSS/JS assets and removed outdated frontend/admin view
  templates from the package core.
- Reworked Docker/dev examples and later removed unused Docker and web template
  assets from the 1.x tree.
- Moved documentation tooling from older phpDocumentor invocation patterns to
  the current `phpdoc` wrapper.
- Updated Composer dependencies and optional dependency suggestions.
- Updated CI caching for PHP setup and Composer dependencies.
- Lowered and tuned Psalm configuration during the large type-safety migration.

### Fixed

- Fixed REST search/filter behavior, average/sum/min/max query actions, offset
  handling, and cache-key generation.
- Fixed scaffolding output paths, eager relationship properties, enum constants,
  and generated model tests.
- Fixed database event logger/session recursion, duplicated database event
  attachments, and query cache lifetime handling.
- Fixed localization/test behavior for Windows and locale differences.
- Fixed PHP 8.4 deprecations and stricter static-analysis issues across core
  traits, models, helpers, controllers, and providers.
- Fixed JSON encoding fallbacks, CLI output newlines, dynamic model helpers, and
  null handling in several REST/model paths.
- Fixed static-analysis compatibility against Phalcon model stubs and cphalcon
  method signatures.
- Fixed `exit_500()` to use `http_response_code()` instead of direct header
  calls for better web-server compatibility.
- Fixed filter allow-list logic and nested filter/search key flattening.
- Fixed config, exception handler, debug output, cache key, and response
  handling edge cases discovered during the strict-typing pass.
- Fixed `Sprintf`, `mb_vsprintf`, named sprintf, JSON/color validators,
  dispatcher events, provider setup, and exception-handler tests.
- Fixed `BootstrapTest`, request headers, generated model tests, and locale
  assertions after PHP/Phalcon upgrades.
- Fixed audit/detail Blameable legacy-field support.
- Fixed `Oauth2` provider UUID typing and bindings.
- Fixed migration path handling and initial migration generation issues.
- Fixed `findInById`, model group handling, order validation, and related query
  trait edge cases.

### Security

- Expanded `SECURITY.md` with supported-version guidance, vulnerability
  reporting process, and toolchain notes.
- Improved ACL, role, impersonation, JWT, OAuth2, crypt, and security behavior
  typing while preserving the permission-policy model.
- Disabled stack trace and file display defaults in debug/security-sensitive
  paths from earlier 0.4.x work.

### Removed

- Removed deprecated dynamic config/model helpers and older field/translation
  table scaffolding paths.
- Removed obsolete unit tests for deprecated `Field`, `TranslateField`, and
  `TranslateTable` models.
- Removed obsolete frontend/admin/API/CLI view templates and unused modules from
  the package core.
- Removed `structure.sql`, outdated Sonar/Scrutinizer experiments, stale Docker
  assets, unused PowerShell scripts, and redundant generated/static assets from
  the 1.x package shape.
- Removed the custom MySQL `describeColumns()` workaround once upstream Phalcon
  fixed the issue.
- Removed the old `json_validate` helper and its tests.

## 0.4.46 - 2025-12-12

This is part of the 0.4.x maintenance line and was tagged after the 1.0.x line
started.

### Fixed

- Fixed query conditional logic when filters pass values with the `is empty`
  style operator.

## 0.4.45 - 2025-11-27

This is part of the 0.4.x maintenance line and was tagged after the 1.0.x line
started.

### Changed

- Refactored CSV writer initialization in the export trait.
- Removed Scrutinizer integration references from the 0.4.x documentation path.

## 0.4.44 - 2025-10-27

### Changed

- Updated package version and dependency requirements for the 0.4.x maintenance
  line.

### Removed

- Removed a commented debug line from the JWT session fallback path.

## 0.4.43 - 2025-10-23

### Fixed

- Fixed incorrect method usage in JWT session management.
- Made the REST error response status parameter nullable to prevent incorrect
  reason-phrase handling.

## 0.4.42 - 2025-04-21

### Added

- Added a JWT property to the base controller service annotations.
- Added customizable regex patterns to string sanitization helpers.

### Changed

- Refactored export CSV handling.
- Updated compatible dependency versions.

## 0.4.41 - 2025-04-07

### Changed

- Refined CORS header handling for better flexibility.

## 0.4.40 - 2025-04-04

### Added

- Added dispatcher params to request-data merging.

## 0.4.39 - 2025-04-03

### Changed

- Restricted value usage with `is` query operators.

## 0.4.38 - 2025-04-03

### Added

- Added boolean and null query operators.

### Fixed

- Fixed query operator mapping for PHQL compatibility.

## 0.4.37 - 2025-04-02

### Changed

- Refactored query handling in `DataLifeCycleTask`.

### Fixed

- Fixed spacing inconsistencies in `DataLifeCycleTask`.

## 0.4.36 - 2025-04-01

### Added

- Added `forceServerHttps` configuration support.

### Changed

- Refactored request HTTPS detection to support forced HTTPS behavior.

### Fixed

- Fixed table whitelist handling and query usage.

## 0.4.35 - 2025-04-01

### Added

- Enabled HTTPS detection based on forwarded headers.

## 0.4.34 - 2025-04-01

### Fixed

- Fixed fallback to `subCount()` when the normal count query fails.

## 0.4.33 - 2025-03-31

### Changed

- Refactored the data-life-cycle task with dynamic table support and hard-delete
  options.

## 0.4.32 - 2025-03-28

### Added

- Added a `getDateTime()` helper for safer `DateTime` modifications.

## 0.4.31 - 2025-03-28

### Added

- Added validation-backed handling for 401 unauthorized errors.

### Changed

- Switched JWT validation failures to `ValidatorException`.

### Fixed

- Fixed recursive exception behavior in JWT error handling.
- Simplified dispatcher forward-change detection.

## 0.4.30 - 2025-03-28

### Fixed

- Fixed JWT token validation in the security component.

## 0.4.29 - 2025-03-27

### Changed

- Refactored URL base-path construction in module handling.

## 0.4.28 - 2025-03-24

### Changed

- Refactored method signatures to use nullable types consistently.

### Deprecated

- Deprecated the `session.trans_sid_hosts` configuration option.

## 0.4.27 - 2025-03-22

### Changed

- Refactored method declarations to use nullable type hints.

## 0.4.26 - 2025-03-21

### Fixed

- Fixed role inheritance logic in `hasRole()`.

## 0.4.25 - 2025-03-19

### Fixed

- Fixed query behavior with the newer Phalcon filter system.

## 0.4.24 - 2025-03-11

### Added

- Added field aliasing support in query filters.
- Added `block_encryption_mode` support in database connection options.

### Changed

- Updated Composer dependencies.

### Removed

- Removed underscore-prefixed internal view parameters from REST responses.

## 0.4.23 - 2025-02-27

### Added

- Added a new dynamic joins query system.
- Added dynamic join support in negative/subquery conditions.
- Added cached request params.
- Added `recursiveStrReplace` helpers for nested array processing.
- Added whitelist support for `getWith()` style relation loading.

### Changed

- Refactored query handling for consistency.

### Fixed

- Rewrote SQL placeholders to ensure unique bind names in generated queries.
- Clarified exception messages around temporary query workarounds.

## 0.4.22 - 2025-01-28

### Added

- Added the new identity manager.
- Added missing model service provider registration.

### Changed

- Refactored identity handling and updated auth actions to use the newer
  identity manager path.
- Updated DI injectable service-provider annotations.
- Improved audit detail and Blameable audit behavior.

### Fixed

- Fixed Windows filesystem handling.
- Fixed Blameable audit detail behavior.

### Removed

- Removed the old identity implementation path.

## 0.4.21 - 2025-01-22

### Changed

- Updated table index metadata to return arrays.

### Fixed

- Fixed Blameable behavior.

## 0.4.20 - 2025-01-20

### Changed

- Improved query filtering.

## 0.4.19 - 2025-01-08

### Added

- Added data-life-cycle callable support.
- Added daily and weekly data-life-cycle policies.

## 0.4.18 - 2024-12-09

### Added

- Added `X-Authorization` to security/CORS headers.

### Changed

- Refactored the auth controller.

### Fixed

- Fixed missing related-record preservation behavior.

## 0.4.17 - 2024-11-25

### Fixed

- Fixed `keepMissingRelated` behavior with camel-case aliases and eager loading.

## 0.4.16 - 2024-11-20

### Added

- Added support for passing expose configuration to `getIdentity()`.
- Added string helpers for removing non-printable characters, normalizing line
  breaks, and sanitizing UTF-8.

### Changed

- Updated export handling to use the new string helper methods.

## 0.4.15 - 2024-11-13

### Fixed

- Fixed XLSX export edge cases.

## 0.4.14 - 2024-11-08

### Security

- Disabled stack trace and file display in debug mode by default.

### Changed

- Disabled backtrace output in the default debug behavior.

## 0.4.13 - 2024-11-04

### Added

- Added JWT and identity integration to login-as and logout-as flows.

### Fixed

- Fixed `FindIn` behavior.

## 0.4.12 - 2024-09-25

### Fixed

- Fixed filter fields with null values and `is empty` / `is not empty`
  operators.

## 0.4.11 - 2024-09-25

### Changed

- Adjusted query filter fields so bracketed fields are not auto-prefixed with
  model aliases.
- Allowed eager loading to use columns for the main record query.

## 0.4.10 - 2024-09-17

### Added

- Added model `subCount()` to execute count queries through subqueries when
  aggregated result conditions make normal counts unreliable.

## 0.4.9 - 2024-09-10

### Fixed

- Fixed database read-only warning-to-string conversion.

## 0.4.8 - 2024-09-03

### Added

- Added `allowRawValue` support for position validation.

### Fixed

- Fixed position behavior when using both raw SQL and ORM paths.

## 0.4.7 - 2024-07-10

### Added

- Added custom logical operators for query filters.

### Fixed

- Fixed the legacy filtering path.
- Fixed master/slave read-only database configuration.

## 0.4.6 - 2024-07-05

### Fixed

- Fixed a maintenance regression in the 0.4.x line.

## 0.4.5 - 2024-06-20

### Fixed

- Fixed non-JSON request handling.

## 0.4.4 - 2024-06-20

### Fixed

- Fixed relationship behavior for new related entities.

## 0.4.3 - 2024-06-18

### Fixed

- Fixed XLSX export.

## 0.4.2 - 2024-06-18

### Changed

- Upgraded package dependencies.

### Fixed

- Fixed CSV export.
- Fixed export regressions from the early 0.4.x line.

## 0.4.1 - 2024-05-21

### Added

- Added single-to-many assignment using primary keys.
- Added a PHPUnit bin wrapper.

### Changed

- Adjusted resultset return typing in the model path.

## 0.4.0 - 2024-05-14

### Added

- Added the modern PHP 8.2+/Phalcon 5.6+ typed core line that preceded the
  PhalconKit rename.
- Added scaffolding for REST controllers, services, models, abstracts, and
  interfaces from the database.
- Added `./vendor/bin/zemit` as the vendor binary for the Zemit-era package.
- Added model abstracts, abstract interfaces, relationships, validations, and
  generated migrations under package resources.
- Added database-first scaffolding improvements for eager-loading typings,
  interface `@property` / `@method` annotations, and generated model metadata.
- Added TypeScript scaffold task registration in permissions.
- Added Blameable injectable relationships to generated models.
- Added model cache/metadata driver separation by worker context.
- Added host-based router/module binding and module contextual views directory
  handling.
- Added request/provider support for JSON body handling and REST request arrays.
- Added MVC model restore, count endpoint, REST expose, restore/delete/reorder,
  and query param helpers.
- Added OAuth2, JWT, session, random, locale, profiler, escaper, mailer, MySQL,
  Redis, and local service-provider work across the 0.4.0 preparation period.
- Added normalized CLI task responses and database/scaffold CLI helpers.
- Added logger/database-event profiling tests and broad PHPUnit coverage for
  helpers, filters, locale, request, providers, models, and core services.

### Changed

- Bumped support to PHP 8.2+ and Phalcon 5.6.1+ in the old changelog baseline.
- Moved migrations out of `src/` and into `resources/`.
- Moved export dependencies to dev/suggested dependencies so export packages
  remained optional.
- Refactored auth actions, identity, dispatcher, bootstrap config, module
  routing, service providers, model relationships, export, REST cache, and
  query handling.
- Reactivated hydration casting and improved MySQL binary-field support.
- Switched code toward stricter PHP typing and static-analysis compliance.
- Removed cphalcon/PSR package dependencies where they were no longer needed.

### Fixed

- Fixed migrations, migration paths, CLI database seeds, auth controller
  behavior, dump functions, export bugs, status-code conflicts, and dispatcher
  ACL checks.
- Fixed UUID handling, model validation, filter behavior, relationship typings,
  blameable behavior typings, and Fractal typings.
- Fixed URL config paths, SMTP mailer behavior, CLI user management, and typed
  `readAttribute()` handling.
- Fixed scrutinizer/code-style/static-analysis issues from the typed migration.

### Removed

- Removed unused service providers, deprecated classes, unused tasks, old
  migrations, Travis config, standard docs, and stale phpunit backup files.
- Removed composer-included function constants and moved constants to model
  classes where appropriate.

## 0.2.3 - 2023-10-25

### Added

- Added database task optimize/analyze actions.
- Added model locale support and model validation helpers.
- Added file-system config support.
- Added starts-with, ends-with, does-not-start-with, and does-not-end-with
  filter operators.
- Added color validation.
- Added insert deployment task filtering.

### Changed

- Renamed the deployment task toward a database task.
- Moved user relationship handling toward Blameable model traits.
- Updated filter handling to allow array values.
- Improved export/download behavior and CSV header/row matching.
- Improved transformable callbacks to support nested callbacks.

### Fixed

- Fixed SimpleXLSXGen integration.
- Fixed positive and negative AND/OR behavior for multiple values on one field.
- Fixed mailer provider behavior.
- Fixed search, params, locale, deployment, between filters, router/filter
  config, and negative limit handling.
- Fixed application request dispatching between CLI and MVC contexts.
- Fixed model Blameable dates and validation trait behavior.

### Removed

- Removed function/composer constants in favor of model-owned constants.

## 0.1.33 - 2023-03-15

### Added

- Added default OpenAI service provider configuration.
- Added IMAP provider configuration.
- Added OpenAI organization ID config.
- Added export/download features.
- Added refresh-token support.
- Added default JWT service-provider changes and JWT injectable annotations.
- Added locale route-prefix/index handling.

### Changed

- Refactored bootstrap dotenv loading and base model startup behavior.
- Refactored model save-list handling.
- Updated dependencies and removed the external JWT library in favor of the
  package's current JWT path.

### Fixed

- Fixed `getParam()` logic, deployment defaults, config root/app paths, default
  `./zemit` app directory, environment path handling, dotenv loading, JWT
  behavior, missing role handling, and default locale route names.
- Prevented the dispatcher from calling actions with route-defined parameters.

## 0.1.31 - 2023-01-27

### Added

- Added max-upload-file-size utility support.

### Changed

- Added additional typing around utility behavior.

## 0.1.30 - 2023-01-11

### Added

- Added options support and model-mapping support.
- Added bootstrap router case-sensitivity configuration.

### Changed

- Optimized Composer autoloading.
- Moved suggested dependencies into `require-dev` where useful for development.
- Changed identity to use the new options and model-mapping support.

### Fixed

- Fixed bootstrap router behavior and router provider registration.
- Re-enabled router registration when not provided by configured service
  providers.

## 0.1.29 - 2023-01-06

### Fixed

- Fixed `identity.sessionFallback` handling.

## 0.1.28 - 2023-01-02

### Added

- Added AWS service-provider setup.

### Changed

- Refactored bootstrap dotenv/config/router handling for MVC versus CLI.
- Forced compatible Phalcon IDE stubs in the PHP 7.4/Phalcon 4 compatibility
  window.

### Fixed

- Fixed CLI default path config, config service provider behavior, PHP 7.4
  compatibility, and namespace consistency for locale classes.

## 0.1.27 - 2022-12-11

### Fixed

- Fixed preflight handling.

## 0.1.26 - 2022-11-15

### Added

- Added `Request::isCors()`, `Request::isPreflight()`, and
  `Request::isSameOrigin()` data exposure.
- Added response CORS header configuration.
- Added PATCH forwarding support for MVC REST.
- Added CORS and preflight dispatcher-event handling.
- Added MySQL dialect and Redis configuration updates.

### Changed

- Allowed random ordering via `rand()`.
- Improved regexp and contains-word filters.

### Removed

- Removed the old `isOptions()` path in favor of the preflight dispatch event.
- Removed Phalcon-injected `_url` from `getParams()`.
- Removed `phalcon/dd` from development dependencies.

## 0.1.25 - 2022-08-21

### Added

- Added new model query operators.

### Fixed

- Fixed `HAS_MANY` and `HAS_MANY_THROUGH` relationship behavior.

## 0.1.24 - 2022-06-22

### Fixed

- Fixed `Config::getModelClass()` mapping behavior.
- Adjusted return types for static-analysis compatibility.

## 0.1.23 - 2022-06-21

### Added

- Added authorization-header configuration.
- Added cache service-provider registration and controller annotations.
- Added session fallback for identity key/token retrieval.
- Added basic CMS proof-of-concept deployment task, models, migrations,
  controllers, permissions, and admin module structure.
- Added normalized CLI task responses and contextual CLI module directories.
- Added model security behavior planning around components, models, and
  permissions.
- Added host-based router support and default core-module planning.

### Changed

- Regenerated CMS model abstracts.
- Updated identity provider behavior to return JWT and identity together.
- Refactored REST controllers, status-code handling, dispatch forwarding,
  router hostname/module binding, and model cache/metadata driver selection.
- Changed backend module naming toward `admin`.

### Fixed

- Fixed model cache support for model mappers.
- Fixed module CLI behavior, controller annotation handling, dispatcher error
  handling, flat whitelist exposure, status-code trait behavior, and
  Phalcon-devtools migration behavior.

### Removed

- Removed the session model from the database path temporarily.
- Removed unused ClamAV controller annotations.

## 0.1.22 - 2022-04-07

### Fixed

- Fixed inherited role-list handling.

## 0.1.21 - 2022-04-07

### Changed

- Removed direct DI dependency from the database service provider.
- Added session default values in config.

## 0.1.20 - 2022-04-07

### Added

- Added the ability to enable or disable database replication services.
- Added distinct adapter config values.
- Added response service provider and events-manager service-provider refactor.
- Added REST controller skip-behavior support.
- Added early TypeScript CLI task scaffolding for database models.

### Changed

- Updated `mb_vsprintf()`.
- Refactored bootstrap PHP preparation and model/controller component config.
- Replaced deprecated `getModelName()` usage with model class-name handling.
- Refactored `saveEntity()` out of `saveAction()` for inheritance reuse.

### Fixed

- Fixed response service provider behavior.
- Fixed undefined CSS/JS collection handling.
- Fixed empty conditions to generate safe `where(1)` behavior.
- Fixed events-aware trait exception behavior.

### Removed

- Removed `php_value` usage from the default `.htaccess`.

## 0.1.19 - 2022-03-28

### Changed

- Updated Composer metadata.
- Extended the crypt service provider.

### Fixed

- Fixed profiler elapsed-second precision.
- Fixed inherited role-list handling.

## 0.1.18 - 2021-12-07

### Fixed

- Fixed empty inherited-role behavior.

## 0.1.17 - 2021-12-06

### Fixed

- Fixed recursive inherited-role behavior and optimized role fetching from the
  database.

## 0.1.16 - 2021-10-28

### Added

- Added `OPTIONS` preflight support.

## 0.1.15 - 2021-10-22

### Fixed

- Fixed column reorder and overwrite behavior.

## 0.1.14 - 2021-10-08

### Added

- Added `getListWith()` support.

### Changed

- Updated Flysystem integration.

## 0.1.13 - 2021-07-12

### Added

- Added Excel export functionality.

## 0.1.12 - 2021-06-29

### Fixed

- Fixed ambiguous column handling.

## 0.1.11 - 2021-05-13

### Fixed

- Fixed `or` / `and` filter handling.

## 0.1.10 - 2021-05-13

### Added

- Started OAuth2 client integration.

### Fixed

- Fixed `not between` filter PHQL generation.

## 0.1.9 - 2021-01-15

### Fixed

- Fixed `str_contains()` compatibility for PHP versions below 8.0.

## 0.1.8 - 2021-01-11

### Added

- Added export expose support.

## 0.1.7 - 2021-01-11

### Fixed

- Fixed relationship delete behavior.

## 0.1.6 - 2020-12-10

### Changed

- Moved several required PHP extensions to Composer suggestions.

## 0.1.5 - 2020-12-08

### Changed

- Downgraded and locked dotenv-related dependency versions for compatibility.
- Added default password reset template support.
- Added inherited-role appending for identity role lists.
- Added initial OAuth2 work and transform utilities.
- Added head/foot CSS and JS hooks to the default frontend.

### Fixed

- Fixed Phalcon 4.0/4.1 compatibility issues.
- Fixed relationship duplication for many-to-many aliases.
- Fixed recursive relationship save and relation whitelist behavior.
- Fixed user enumeration protection concerns in authentication flows.

### Removed

- Removed deprecated asset-manager method usage for Phalcon 4 compatibility.

## 0.1.4 - 2020-05-15

### Added

- Added CSV export support.
- Added session, JWT, OAuth2, random, local, request, profiler, config, and
  dispatcher provider work.
- Added position model trait support.
- Added REST count, restore, delete, reorder, expose, condition, and params
  foundations.

### Changed

- Moved the package toward Phalcon 4 and PHP 7.4 compatibility.
- Changed license to BSD-3-Clause.
- Refactored service providers, bootstrap/config preparation, REST behavior,
  dispatcher error handling, and request handling.
- Renamed the project toward the Zemit CMS package identity.

### Fixed

- Fixed position and `getParams()` behavior.
- Fixed dotenv upgrade issues and Phalcon 4 devtools support.
- Fixed filters, soft delete behavior, CSV export, DB config, and cyclic
  routing issues.

### Removed

- Removed unused tasks and stale vendors from the early Phalcon 4 migration.

## 0.1.3 - 2019-08-29

### Fixed

- Removed the Swift loader call.
- Fixed recursive iterator behavior.
- Fixed eager-loading implicit function behavior.

## 0.1.2 - 2018-11-30

### Fixed

- Fixed tag/release metadata issues.

## 0.1.1 - 2018-11-18

### Added

- Added locale/bootstrap event-manager, console, PSR-4, task, and CLI module
  foundations.
- Added early filters, routes, modules, POMO, HMVC, debug, URL, and router
  fixes.

### Fixed

- Removed broken dependencies.
- Fixed `.env` config path handling.

## 0.1.0 - 2017-12-18

### Added

- Added the initial Phalcon-based package foundation.
