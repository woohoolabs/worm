## Unreleased

ADDED:

CHANGED:

REMOVED:

DEPRECATED:

FIXED:

## 0.12.0 - 2026-12-25

ADDED:

- Configure `valuesAlias()`, `onDuplicateKeyUpdate()` and `onDuplicateKeyUpdateExpression()` directly on the Worm insert builder for single and bulk writes.

CHANGED:

- Require Larva `^0.12.0` for parameterized INSERT expressions in `fields()` and `multipleFields()`.

## 0.11.1 - 2026-12-19

REMOVED:

- Remove unnecessary `#[NoDiscard]` attributes from queries, getters, factories and helpers. Explicit success flags and affected row counts still require handling.

## 0.11.0 - 2026-12-19

ADDED:

- Mark queries and required results with `#[NoDiscard]`. PHP 8.5+ warns when callers discard these results. PHPStan also checks callers on PHP 8.4. Mark overrides with `#[Override]`.
- DML builders expose `tryExecute()` for an explicit success flag and `executeStatement()` for row counts on INSERT, UPDATE and DELETE. UPDATE and DELETE also support `tryExecuteById()`.
- Opt in to change tracking with `Worm::create($connection, trackChanges: true)`. Ordinary saves skip unchanged rows and update only changed or unknown columns, including owned collections in a unit of work.
- Bypass tracking for a single query with `withoutChangeTracking()` or a single save with `trackChanges: false`. Use `forgetSnapshots()` to discard comparison values without detaching objects.
- Track versioned updates against the expected revision while preserving the root version check and increment. Rollback restores the original snapshots.
- Extend `AbstractTypedModel` and declare `getColumnTypes()` to customize comparisons. `AbstractModel` and unmapped columns use `ColumnType::Strict` for strict comparison.
- Use the Larva connection's column value normalizer for comparisons, including `UuidString` for textual UUIDs and `NeverEquivalent` for explicitly supplied fields.

CHANGED:

- **Breaking change.** `execute()` and `executeById()` return `void` and propagate database errors. `QueryExecutor` replaces its four write methods with the same execution modes. Failed writes leave the identity map untouched.
- **Breaking change.** Direct implementations of `ModelInterface` must add `getColumnType(string $column): ColumnType` using `WoohooLabs\Larva\Type\ColumnType`. Extending `AbstractModel` provides the default.
- Require Larva 0.11.0 for throwing DML and transaction commands, column comparisons, current reads and UPDATE row counts.
- Skip the existence check for invalidated records when updates count matching rows. Delegate current reads, including ownership checks, to the writer connection.
- Invalidate affected identities after successful bulk writes and custom unit-of-work operations. Declare `affectedTables` on `enqueue()` to narrow invalidation. Hydrating a previously fetched row cannot restore an invalidated identity. An update of a missing invalidated row raises `RecordNotUpdated`.

FIXED:

- Evict moved children from the object cache when an ownership check prevents deletion. Skip the follow-up read on a successful delete.
- Evict cached objects after array-only updates and rollback. Rollback restores original column snapshots and relationships without reusing mutated PHP objects.

## 0.10.0 - 2026-12-19

ADDED:

- Add optimistic updates and deletions to Worm and UnitOfWork. A stale or missing row throws VersionConflict and aborts a queued flush.

CHANGED:

- Require Larva 0.9 for affected row counts on versioned writes. Custom connections must implement `executeStatement()`.

## 0.9.0 - 2026-12-11

ADDED:

- Expose `UnitOfWork::enqueue()` to run a custom write in the same transaction as the queued model operations. Throwing from the callback rolls back the unit of work.

## 0.8.2 - 2026-12-11

FIXED:

- Rename the fourth parameter of `Worm::saveRelatedEntities()` to `$relatedRecords` to match `UnitOfWork::saveRelatedEntities()`. Update named calls from `relatedRecord:` to `relatedRecords:`. Positional calls are unaffected.

## 0.8.1 - 2026-12-10

ADDED:

- Add array PHPDoc types for model records, relationship data, query parameters, identity map entries and unit-of-work operations.

## 0.8.0 - 2026-12-10

ADDED:

- Add `Worm::newUnitOfWork()` to queue record saves, owned collections and deletes for one atomic flush.
- Add `IdentityMap::clear()` to start a new identity scope after bulk SQL or between jobs in a long-running process.
- Test on PHP 8.4, 8.5 and 8.6 with PHPUnit 13.

BC BREAKS:

- Re-entering an object factory for the same table and identity now throws `LogicException`.
- Boolean primary keys use 0 and 1 in identity hashes. Finite float keys use the same precision as Larva binding them to SQL.
- Worm::saveRelatedEntities() uses the current Worm transaction or opens one for the collection. Open surrounding transactions through Worm.
- Saving an owned child uses the referenced key from the parent and rejects an explicitly conflicting child foreign key.
- Replace collections only for owned records. Save junction rows through their own model. Through relationships preserve shared targets when a parent is deleted.
- Overrides of IdentityMap::addRelatedIdentity() must accept the optional array $ownerKey parameter.
- fetchCount() counts the result rows after grouping, DISTINCT, limit and offset. A named count column must appear in the selection.
- Nested transactions throw LogicException. Failed begin, commit and rollback operations report an error.
- When an insert, update or delete returns false, Worm throws `RuntimeException` and preserves the identity map.
- Saving a related record requires complete primary keys for both the owner and child.
- Composite identity hashes use length-prefixed components. Regenerate externally stored hashes. By-ID queries require a complete scalar primary key.
- Require PHP 8.4 or later and Larva 0.8. Update custom model and relationship implementations to match the native method signatures.

CHANGED:

- Use readonly properties for constructor dependencies.

REMOVED:

FIXED:

- Use primary key columns in their declared order even when the column list has nonconsecutive indexes.
- Retain explicitly assigned objects when marking them managed and keep factory calls with an empty identity independent.
- Check ownership in the DELETE itself so a stale collection cannot remove a row moved by another writer.
- Stop transitive eager loading after the first repeated model on each path, including self-references and bidirectional relationships.
- Invalidate every owned relationship pointing to the former foreign-key value when a child is moved or reloaded.
- Forget incoming references on deletion or eviction so an old owner cannot delete another row that reused the same primary key.
- Keep the hydrated object when saving a record without passing a replacement object.
- Fix `has()` filters on belongs-to and through relationships by matching each foreign key to the referenced table. Eager loading a through relationship returns the target row with its own primary key, even when the junction table also has an `id` column.
- Apply eager-loading limits and offsets separately to each parent.
- Preserve the original query when looking up, updating or deleting a record by ID or fetching the first row.
- Restore managed identities and relationship snapshots after a successful rollback.
- Invalidate cascaded children through the correct parent key, including composite keys.
- Keep a moved child when its old collection is saved and allow removed children to be inserted again.
- Keep separate snapshots for each named relationship, including when two target tables contain the same ID.
- Distinguish composite IDs containing separators and keep rows with incomplete primary keys out of the identity map.
- Reuse the first hydrated object when a query has already registered its primary key.
- Skip rows with missing or null keys when matching to-one and to-many relationships.

## 0.7.4 - 2020-06-23

ADDED:

- Support for PHP 8
- Support for PHPUnit 9

## 0.7.3 - 2020-01-06

ADDED:

- `RelationshipBuilderInterface::toRelationship()` method in order to build relationships type safely

FIXED:

- `AbstractModel::getRelationships()` return type
- `AbstractModel::belongsTo*()` and AbstractModel::has*() return types

## 0.7.2 - 2020-01-06

FIXED:

- `AbstractModel::getRelationships()` return type
- `AbstractModel::belongsTo*()` and AbstractModel::has*() return types

## 0.7.1 - 2019-10-04

CHANGED:

- Improved PSR-12 conformance
- Added more type hints

## 0.7.0 - 2019-08-21

CHANGED:

- Increased minimum PHP version requirement to 7.4 as property type declarations were added
- Updated Larva to 0.7
- Updated dev dependencies
- Improved static analysis

## 0.6.0 - 2018-12-21

ADDED:

- Support for building relationships

CHANGED:

- Updated Larva to 0.6
- Require PHPUnit 7.0 minimally to run tests
- Apply the Woohoo Labs. Coding Standard

FIXED:

- Cloning query builders

## 0.5.0 - 2017-09-12

ADDED:

- Support for composite primary keys
- `Worm::queryTruncate()`

CHANGED:

- Increased minimum PHP version requirement to 7.1
- Updated minimum Larva version requirement to 0.5
- `ModelInterface::getPrimaryKey(): string` was changed to `ModelInterface::getPrimaryKeys(): array`
- Optimized retrieval of "belongs-to" relationships

FIXED:

- Identities are added to the Identity Map in the correct order when fetching relationships of multiple levels
- Handle null foreign keys properly

## 0.4.1 - 2017-03-05

FIXED:

- `InsertQueryBuilder::multipleFields()` caused exception

## 0.4.0 - 2017-03-05

ADDED:

- Ability to persist entities via `Worm::save()` and `Worm::delete()`
- Ability to persist related entities via `Worm::saveRelatedEntity()` and `Worm::saveRelatedEntities()`
- Ability to define if a relationship has `ON DELETE CASCADE` constraint
- `IdentityMap::createObjectFromId()` method
- `Worm::transaction()` method
- `Worm::queryInsert()`, `Worm::queryUpdate()` and `Worm::queryDelete()` methods
- `SelectQueryBuilder::fetchColumn()` and `SelectQueryBuilder::fetchCount()` methods
- `SelectQueryBuilder::withAllTransitiveRelationships()` method
- `getSql()` and `getParams()` methods to query builders

CHANGED:

- Renamed `Worm::queryModel()` to `Worm::query()`
- A newly added `ConditionBuilder` class is used by query builders instead of its Larva counterpart
- Updated minimum Larva version requirement to 0.4
- Adapted interfaces to changes in Larva 0.4

FIXED:

- `WHERE` conditions won't be erased when using `SelectQueryBuilder::fetchById()`
- Fetching relationships of an empty list of entities won't raise syntax error
- Retrieval of belongs-to relationships

## 0.2.0 - 2017-02-17

ADDED:

- Identity Map
- Support for retrieving multiple levels of relationships in the same query
- Various methods to `SelectQueryBuilder` to reflect changes in Larva v0.3

CHANGED:

- Updated minimum Larva version requirement to 0.3
- Optimized retrieval of relationships

REMOVED:

- `ModelInterface::isAutoIncremented()` method

FIXED:

- Removed unnecessary joins when loading relationships
- Many-to-Many relationships can reference fields other than primary keys

## 0.1.0 - 2017-02-03

- Initial release
