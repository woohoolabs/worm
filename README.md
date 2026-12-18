# Woohoo Labs. Worm

[![Latest Version on Packagist][ico-version]][link-version]
[![Software License][ico-license]](LICENSE)
[![Build Status][ico-build]][link-build]
[![Coverage Status][ico-coverage]][link-coverage]
[![Quality Score][ico-code-quality]][link-code-quality]
[![Total Downloads][ico-downloads]][link-downloads]
[![Gitter][ico-support]][link-support]

**Woohoo Labs. Worm is an efficient and minimal ORM enabling data mapping.**

## Table of Contents

* [Introduction](#introduction)
* [Install](#install)
* [Basic Usage](#basic-usage)
* [Advanced Usage](#advanced-usage)
* [Examples](#examples)
* [Versioning](#versioning)
* [Change Log](#change-log)
* [Contributing](#contributing)
* [Support](#support)
* [Credits](#credits)
* [License](#license)

## Introduction

## Install

Worm requires PHP 8.4 or later and [Composer](https://getcomposer.org).

#### Add Worm to your composer.json:

To install this library, run the command below and you will get the latest version:

```bash
$ composer require woohoolabs/worm
```

> Note: The tests and examples won't be downloaded by default. You have to use `composer require woohoolabs/worm --prefer-source`
or clone the repository if you need them.

## Basic Usage

Create a unit of work to save several changes together. Register the parent before
its children so their foreign keys already exist when the child rows are written.

```php
$work = $worm->newUnitOfWork();
$work->save($teamModel, $teamRecord, $team);
$work->saveRelatedEntities($teamModel, "members", $teamRecord, $memberRecords, $members);
$work->flush();
```

Registration captures the supplied record arrays. Queries see the pending writes
only after `flush()`, which executes them in registration order in its own transaction.
Use `$work->delete($model, $id)` to queue deletion of a managed record.
Start a fresh unit after every flush attempt, including a failure. The immediate
`$worm->save()` and `$worm->delete()` methods remain available.

Use `$work->enqueue($operation)` for a conditional write that must run alongside model operations.
The closure receives the same Worm instance during `flush()`. Throw an exception if the write
condition fails. Worm skips the remaining operations and rolls the transaction back.

### Optimistic concurrency

Use an integer column such as `version INT NOT NULL` on the aggregate root.
Insert a new record with an explicit initial version using `save()`. Return
that version to the editor and keep it for the next update or deletion.

```php
$work = $worm->newUnitOfWork();
$work->updateVersioned($teamModel, $teamRecord, $expectedVersion, entity: $team);
$work->saveRelatedEntities($teamModel, "members", $teamRecord, $memberRecords, $members);
$work->flush();
```

Queue the root first, including for edits that change only children.
`updateVersioned()` matches the complete primary key and the expected version
in one UPDATE and increments the version by one. The record may omit the
version column. If present, it must already hold the next integer version.
The input array and object are never modified. The identity map replaces the
cached object with the supplied object or evicts the old object when omitted.
`deleteVersioned($model, $id, $expectedVersion)` applies the same condition
to a DELETE. Both methods accept `versionColumn: "revision"` for a custom
column and can also be called directly on `$worm`.

A missing or stale row throws `WoohooLabs\Worm\VersionConflict` even if
the row was never loaded into the identity map. A conflict during `flush()`
rolls back earlier writes and skips the rest. Reload the current state and
resolve conflicts before retrying. All writers of a versioned aggregate must
participate. Ordinary `save()` and `delete()` remain unconditional.

Use transactional tables. Worm checks the affected row count returned by
Larva’s `executeStatement()` without a second query. Standalone calls open a
transaction when the caller has none.

## Advanced Usage

A rollback restores the identity map, including the objects and relationships it held
when the transaction began. Changes your application made to an object's properties
remain in memory. Start a separate transaction after the current one finishes.

`fetchCount()` counts the rows that the query would return, including any grouping,
`DISTINCT`, limit and offset. Pass a selected column name to count its non-null
values. To get a total for pagination, call it before applying the page limit and offset.
The same builder can then fetch the page.

A relationship's limit and offset apply to each parent. When loading several parents
together, Worm fetches the matching rows in one query and slices each group in PHP.
Specify an order when it matters which children are returned.

A record-only save preserves the hydrated instance. Pass an object to `save()`
to register that instance, for example when replacing an immutable entity.

A factory may load other records while creating an object. If a nested lookup
would start another factory for the same table and primary key, Worm throws
`LogicException`. For a child that needs a back-reference, create the parent
first and pass that instance to the child.

Use `saveRelatedEntities()` for owned child collections. For a belongs-to
relationship, update the foreign key on the parent. For a through relationship,
insert or delete the link using the junction model. This also lets you supply
required columns on the junction row.

Collection replacement runs inside a Worm transaction. Orphan deletion checks
the owner in the database. Start an enclosing transaction through Worm to group
several saves, and let exceptions propagate to roll them all back.

Query builders for bulk inserts, updates, deletes and truncation execute SQL
directly. After bulk or external writes, call `$worm->getIdentityMap()->clear()`
and reload the records you intend to change. Worm uses a managed primary key
to choose an update, and treats an unknown key as an insert. A save with a
database-generated key requires a reload before Worm can track that row.

## Examples

Run `make up` from the project directory and open [the example](http://localhost:8081).
Docker Compose starts Nginx, PHP-FPM and a MySQL database with sample data for
the [queries in the example](examples/index.php). Run `make down` when you finish.

## Versioning

This library follows [SemVer v2.0.0](https://semver.org/).

## Change Log

Please see [CHANGELOG](CHANGELOG.md) for more information what has changed recently.

## Testing

Run `make test` with Docker Compose to install the locked dependencies and run
the unit and MySQL integration tests. Run `make qa` to include PHPStan and
PHP_CodeSniffer. See the [testing guide](CONTRIBUTING.md#testing) for version
overrides, individual tests and running PHPUnit directly.

## Contributing

Please see [CONTRIBUTING](CONTRIBUTING.md) for details.

## Support

Please see [SUPPORT](SUPPORT.md) for details.

## Credits

- [Máté Kocsis][link-author]
- [All Contributors][link-contributors]

## License

The MIT License (MIT). Please see the [License File](LICENSE) for more information.

[ico-version]: https://img.shields.io/packagist/v/woohoolabs/worm.svg
[ico-license]: https://img.shields.io/badge/license-MIT-brightgreen.svg
[ico-build]: https://img.shields.io/github/workflow/status/woohoolabs/worm/Continuous%20Integration
[ico-coverage]: https://img.shields.io/codecov/c/github/woohoolabs/worm
[ico-code-quality]: https://img.shields.io/scrutinizer/g/woohoolabs/worm.svg
[ico-downloads]: https://img.shields.io/packagist/dt/woohoolabs/worm.svg
[ico-support]: https://badges.gitter.im/woohoolabs/worm.svg

[link-version]: https://packagist.org/packages/woohoolabs/worm
[link-build]: https://github.com/woohoolabs/worm/actions
[link-coverage]: https://codecov.io/gh/woohoolabs/worm
[link-code-quality]: https://scrutinizer-ci.com/g/woohoolabs/worm
[link-downloads]: https://packagist.org/packages/woohoolabs/worm
[link-author]: https://github.com/kocsismate
[link-contributors]: ../../contributors
[link-support]: https://gitter.im/woohoolabs/worm?utm_source=badge&utm_medium=badge&utm_campaign=pr-badge
