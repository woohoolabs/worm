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
* [Tracking changed rows and columns](#tracking-changed-rows-and-columns)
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
Rollback restores the recorded columns and links and detaches cached objects.
Reload entities before retrying. References held by your application can still
contain edits from the failed transaction. After a successful update, supply
the replacement object to keep it cached. An array-only update evicts it.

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
participate. Ordinary `save()` and `delete()` do not check a version.

Use transactional tables. Worm checks the affected row count returned by
Larva’s `executeStatement()` without a second query. Standalone calls open a
transaction when the caller has none.

### Tracking changed rows and columns

Enable change tracking on the identity map used for an editing session. The
default remains off to avoid retaining column values on read-only requests
and to preserve existing unconditional updates, including trigger side effects.

```php
use WoohooLabs\Worm\Worm;

$worm = Worm::create($connection, trackChanges: true);
$row = $worm->query($teamModel)->withRelationships(["members"])->fetchById(7);
$members = $row["members"];
unset($row["members"]);
$members[0]["name"] = "Lee";

$work = $worm->newUnitOfWork();
$work->save($teamModel, $row);
$work->saveRelatedEntities($teamModel, "members", $row, $members);
$work->flush();
```

Given a team with members and one changed name, this executes one UPDATE
for that member's name. You can still map the entire validated aggregate.
Worm compares the mapped rows at execution time, after binding foreign keys.
It skips unchanged updates and writes only changed or previously unknown
columns. An explicit `null` can clear a value. Omitted columns are left alone.
Inserts and orphan removal still follow the managed primary keys and links.
Only replace a collection after loading its full membership. Leave unloaded
or filtered collections out of the save.

Use the same map for the read and write. Plain single-table reads and direct
relationships supply snapshots of scalar and null columns by primary key.
Each eligible read replaces the snapshot with the selected columns. Aliases,
expressions, joins and unions cannot establish a baseline. An unknown baseline
falls back to the usual write. Budget memory proportional to the columns
loaded. Release the map after each request.

Disable tracking for a single operation without changing the map's default.

```php
$team = $worm->query($teamModel)->withoutChangeTracking()->withRelationships(["members"])->fetchById(7);
$worm->save($teamModel, ["id" => 7, "name" => "Team A"], null, trackChanges: false);
```

Untracked reads discard snapshots of the rows read, including relationships.
Passing `trackChanges: false` to a save, related save or versioned update
also works in a unit of work. It writes all supplied columns, keeps version
checks and discards the affected snapshots on success. Identities and links
remain managed. A later tracked read or save establishes a new baseline.

`AbstractModel::getColumnType()` returns `ColumnType::Strict`, which uses
strict comparison. When the driver and mapper represent a column differently,
extend `AbstractTypedModel` and declare only the affected columns. You can also
implement `getColumnType()` directly on a model with its own base class.

```php
use WoohooLabs\Larva\Type\ColumnType;

// Inside the model
protected function getColumnTypes(): array
{
    return [
        $this->reverse => ColumnType::Boolean,
        $this->guides => ColumnType::Json,
    ];
}
```

- `Boolean` accepts the matching boolean, integer and string forms of zero and one.
- `Integer` and `Decimal` compare signed integers and fixed-point strings
  exactly, ignoring padding and insignificant zeros. Supply decimal strings
  to avoid rounding. A PHP float never substitutes for a decimal string.
- `Date`, `Time`, `DateTime` and `Timestamp` use calendar dates and local
  times with up to six fractional digits. Trailing fractional zeros are
  ignored. Keep the same session time zone throughout a unit of work.
  MySQL `Time` also supports signed durations longer than a day.
- `UuidString` ignores case in canonical hyphenated UUID strings. `Binary` compares
  bytes exactly. Use `Binary` for UUIDs stored as raw bytes.
- `Json` ignores object key order, whitespace between tokens and equivalent
  string escapes. Array order, scalar types and the exact spelling of numbers
  matter. Different strings with invalid JSON or duplicate keys cause a write.
- `NeverEquivalent` writes the column every time you supply it, even for an
  unchanged `null`. It never adds an omitted field. Leave database-managed
  `ON UPDATE` timestamps out of the record so the database can generate them.

SQL `NULL` is distinct from any non-null value. Comparison keys never replace
bound parameters or returned values. Customize a comparison by overriding a
protected method on Larva's `MySqlColumnValueNormalizer` and passing the
instance to `MySqlPdoConnection` as `columnValueNormalizer`.

`Worm::create()` builds a fresh identity map with the connection's normalizer.
In a container, share `$worm->getIdentityMap()` with your object factories.
Use one map per connection and request. A standalone `new IdentityMap()`
uses portable comparisons and tracking is off by default. If your container
already constructs the map, inject it explicitly.

```php
use WoohooLabs\Worm\Execution\IdentityMap;

$map = new IdentityMap(
    trackChanges: true,
    columnValueNormalizer: $connection->getColumnValueNormalizer()
);
$worm = new Worm($connection, $map);
```

Successful writes advance the snapshots. A rollback restores them.
Use `$map->forgetSnapshots()` to drop just the comparison values, or pass
a table name to limit it to that table.

After each custom `enqueue()` callback Worm invalidates cached objects and
snapshots for all tables by default. Declare the tables affected by raw SQL
to preserve tracking elsewhere, including tables affected by triggers and
cascades. Use `affectedTables: []` for a read-only callback or one that only
uses Worm's tracked operations.

```php
$work->enqueue(static function (Worm $worm) use ($id): void {
    $worm->getConnection()->execute("DELETE FROM report_cache WHERE report_id = ?", [$id]);
}, affectedTables: ["report_cache"]);
```

Worm bulk builders invalidate their target table. For SQL outside Worm
call `$map->invalidate("items")` or `$map->invalidate()`. Previously managed
identities become `STATE_UNKNOWN`. A plain database read restores managed
state. Hydrating an old row through a factory cannot confirm its existence,
even when the row is nested in an older collection.
An ordinary save of such a record attempts an update. With
`UpdateRowCountMode::MatchedRows` (MySQL with `Pdo\Mysql::ATTR_FOUND_ROWS`),
zero matches raise `RecordNotUpdated` immediately. With `ChangedRows`, zero
can also mean the row already held the submitted values. Worm then calls
`fetchCurrentRows()` on the connection in the same transaction. The connection
chooses how to read current rows on the writer. MySQL uses a shared locking
read to see concurrent deletions even with an older consistent snapshot.
A missing row raises the same exception in both modes. Reload complete
collections after changing membership.

**Optimistic concurrency** works independently. Ordinary saves do not detect
conflicting edits. Use `updateVersioned()` on the root before saving children
to guard the whole transaction. Worm always checks and advances the root
version, even when only a child changed. It can omit unchanged root columns
when the snapshot contains the expected integer version. A stale write still
raises `VersionConflict`. If the entire command should be a no-op, decide
that before requesting a version increment.

### Executing writes

Use `execute()` or `executeById($id)` to propagate database errors. For an
explicit success flag, check `tryExecute()` or `tryExecuteById($id)`. A write
matching zero rows succeeds. Use `executeStatement()` on INSERT, UPDATE and
DELETE builders when you need the row count. Each call executes the command
once and invalidates the affected table in the identity map on success.

`tryExecute()`, `tryExecuteById()` and `executeStatement()` carry `#[NoDiscard]`.
PHPStan checks ignored results, and PHP 8.5+ warns at runtime. Ordinary queries
and fluent methods that mutate a builder can be called without using the result.

### Duplicate keys on insert

Use `queryInsert()` for a bulk write with an explicit duplicate key policy.
Both `fields()` and `multipleFields()` accept Larva's `WoohooLabs\Larva\Query\Expression`
as a column value. Use trusted SQL with positional parameters for computed
values and pass ordinary data directly.
`onDuplicateKeyUpdate()` binds replacement values. Supply trusted SQL and
separate bindings to `onDuplicateKeyUpdateExpression()` for computed updates.

```php
$worm->queryInsert($itemModel)
    ->multipleFields($rows)
    ->valuesAlias("incoming")
    ->onDuplicateKeyUpdateExpression("label", "CONCAT(incoming.label, ?)", [$suffix])
    ->onDuplicateKeyUpdate(["needs_sync" => true])
    ->execute();
```

MySQL supports the optional incoming row alias from 8.0.19. To retain an
existing row, use `->onDuplicateKeyUpdateExpression("id", "id")` without
an alias or other assignments. Successful execution invalidates the affected
table in the identity map.

## Advanced Usage

Start a separate transaction after the current one finishes. Larva propagates
failures from `beginTransaction()`, `commit()` and `rollback()` as exceptions.
Worm updates its transaction snapshot only after the operation succeeds.
A successful rollback restores the original record identities and relationships
and drops object references.

`fetchCount()` counts the rows that the query would return, including any grouping,
`DISTINCT`, limit and offset. Pass a selected column name to count its non-null
values. To get a total for pagination, call it before applying the page limit and offset.
The same builder can then fetch the page.

A relationship's limit and offset apply to each parent. When loading several parents
together, Worm fetches the matching rows in one query and slices each group in PHP.
Specify an order when it matters which children are returned.

A skipped update preserves the hydrated instance. Pass an object to `save()`
to register a replacement even if all mapped columns stayed the same.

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

Call `$worm->getIdentityMap()->clear()` to start a new scope. Reload existing
rows before saving in that scope. A never-loaded key is considered new and
will be inserted. An insert without a complete key leaves other rows tracked.
Reload the new row by its generated key before editing it. Without a reload
a second save of the same input is another insert.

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
