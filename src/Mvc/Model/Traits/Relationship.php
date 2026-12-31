<?php

declare(strict_types=1);

/**
 * This file is part of the Phalcon Kit.
 *
 * (c) Phalcon Kit Team
 *
 * For the full copyright and license information, please view the LICENSE.txt
 * file that was distributed with this source code.
 */

namespace PhalconKit\Mvc\Model\Traits;

use Phalcon\Db\Adapter\AdapterInterface;
use Phalcon\Db\Column;
use Phalcon\Messages\Message;
use Phalcon\Mvc\EntityInterface;
use Phalcon\Mvc\Model;
use Phalcon\Mvc\Model\Row;
use Phalcon\Mvc\Model\Relation;
use Phalcon\Mvc\Model\RelationInterface;
use Phalcon\Mvc\Model\ResultsetInterface;
use Phalcon\Mvc\ModelInterface;
use Phalcon\Support\Collection\CollectionInterface;
use PhalconKit\Config\ConfigInterface;
use PhalconKit\Exception\InvalidArgumentException;
use PhalconKit\Exception\LogicException;
use PhalconKit\Mvc\Model\Interfaces\RelationshipInterface;
use PhalconKit\Mvc\Model\Interfaces\SoftDeleteInterface;
use PhalconKit\Mvc\Model\Traits\Abstracts\AbstractEntity;
use PhalconKit\Mvc\Model\Traits\Abstracts\AbstractInjectable;
use PhalconKit\Mvc\Model\Traits\Abstracts\AbstractMetaData;
use PhalconKit\Mvc\Model\Traits\Abstracts\AbstractModelsManager;
use PhalconKit\Mvc\Model\Traits\Abstracts\AbstractOptions;

/**
 * Adds relationship-aware assignment, persistence, and export helpers.
 *
 * Uses the initialized dirtyRelated array inherited from Phalcon\Mvc\Model.
 *
 * PhalconKit models call `assignRelated()` before native model assignment so
 * request payloads can contain nested relationship data. The default behavior
 * remains permissive for backward compatibility: unknown relation-looking
 * payloads and non-whitelisted aliases are ignored so scalar model assignment
 * can continue through Phalcon. Applications that validate request payloads
 * more tightly can enable strict relationship assignment per model instance.
 */
trait Relationship
{
    use AbstractEntity;
    use AbstractInjectable;
    use AbstractMetaData;
    use AbstractModelsManager;
    use AbstractOptions;
    
    abstract public function appendMessage(\Phalcon\Messages\MessageInterface $message): ModelInterface;
    
    private array $keepMissingRelated = [];

    /**
     * @var array<string, mixed>
     */
    private const array DEFAULT_RELATIONSHIP_OPTIONS = [
        'enforceDirectOwnership' => false,
        'allowUnownedDirectRelationAdoption' => true,
        'autoRestoreDirectRelations' => false,
    ];

    /**
     * Whether relation-specific assignment mistakes should throw exceptions.
     *
     * This flag does not make normal scalar model assignment strict. It only
     * affects payloads that are clearly intended for relationship handling,
     * such as known relation aliases, complex nested values, and relation list
     * items.
     */
    private bool $strictRelatedAssignment = false;
    
    private string $relationshipContext = '';
    
    /**
     * Eager-loaded relationship values that should be readable/exportable
     * without being treated as pending related records to save.
     *
     * @var array<string, mixed>
     */
    protected array $loadedRelated = [];

    /**
     * Enable or disable strict validation for relationship payloads.
     *
     * Leave this disabled for legacy forms that may send extra nested data.
     * Enable it in API/resource layers where relation aliases are controlled by
     * explicit save-field policies and a malformed relation should fail loudly.
     */
    public function setStrictRelatedAssignment(bool $strictRelatedAssignment): void
    {
        $this->strictRelatedAssignment = $strictRelatedAssignment;
    }

    /**
     * Return whether malformed relationship payloads should throw exceptions.
     */
    public function isStrictRelatedAssignment(): bool
    {
        return $this->strictRelatedAssignment;
    }

    /**
     * Replace the configured relationship behavior options.
     *
     * The option group is intentionally stored in the shared model options
     * manager so applications can opt into stricter behavior per model without
     * changing generated relationship declarations.
     */
    public function setRelationshipOptions(array $options): void
    {
        $this->getOptionsManager()->set('relationship', $options);
    }

    /**
     * Return relationship options, optionally including a per-alias override.
     */
    public function getRelationshipOptions(?string $alias = null): array
    {
        $configured = $this->getConfiguredRelationshipOptions();
        $instance = $this->getOptionsManager()->get('relationship') ?? [];
        if (!is_array($instance)) {
            $instance = [];
        }

        $options = array_replace(
            self::DEFAULT_RELATIONSHIP_OPTIONS,
            array_intersect_key($configured, self::DEFAULT_RELATIONSHIP_OPTIONS),
            array_intersect_key($instance, self::DEFAULT_RELATIONSHIP_OPTIONS)
        );

        if ($alias === null) {
            return $options;
        }

        $aliasOptions = array_replace(
            $this->getRelationshipAliasOptions($configured, $alias),
            $this->getRelationshipAliasOptions($instance, $alias)
        );

        return array_replace(
            $options,
            array_intersect_key($aliasOptions, $options)
        );
    }

    /**
     * Read relationship defaults from bootstrap config when available.
     *
     * The config path is intentionally feature-specific (`model.relationship`)
     * rather than part of the generic model options manager.
     *
     * @return array<string, mixed>
     */
    private function getConfiguredRelationshipOptions(): array
    {
        try {
            $config = $this->getDI()->get('config');
        }
        catch (\Throwable) {
            return [];
        }

        if (!$config instanceof ConfigInterface) {
            return [];
        }

        return $config->pathToArray('model.relationship', []) ?? [];
    }

    /**
     * Return one configured relationship behavior option.
     */
    public function getRelationshipOption(string $option, ?string $alias = null, mixed $default = null): mixed
    {
        return $this->getRelationshipOptions($alias)[$option] ?? $default;
    }

    private function getRelationshipAliasOptions(array $configured, string $alias): array
    {
        $aliases = $configured['aliases'] ?? [];
        if (!is_array($aliases)) {
            return [];
        }

        $normalizedAlias = $this->normalizeRelationAlias($alias);
        foreach ($aliases as $configuredAlias => $options) {
            if (
                is_string($configuredAlias)
                && $this->normalizeRelationAlias($configuredAlias) === $normalizedAlias
                && is_array($options)
            ) {
                return $options;
            }
        }

        return [];
    }

    /**
     * Set whether related records missing from a submitted list are kept.
     *
     * Keys are relationship aliases (normalized case-insensitively); values are
     * true to keep missing records (the default for every alias) or false to
     * treat a submitted list as the complete set: missing has-many children are
     * deleted and missing many-to-many links are removed when the parent is
     * saved. Deletion goes through the related model, so its `delete`
     * permission still applies. Replaces the whole map for this instance.
     *
     * @param array<string, bool> $keepMissingRelated Alias => keep missing.
     */
    public function setKeepMissingRelated(array $keepMissingRelated): void
    {
        $this->keepMissingRelated = $this->normalizeRelationAliases($keepMissingRelated);
    }
    
    /**
     * Return the aliases with an explicit keep-missing setting.
     *
     * Aliases absent from the map keep missing related records.
     *
     * @return array<string, bool> Normalized alias => keep missing.
     */
    public function getKeepMissingRelated(): array
    {
        return $this->keepMissingRelated;
    }
    
    /**
     * Whether related records missing from a submitted list are kept for an alias.
     *
     * Returns true unless the alias was set to false, either in code or by a
     * legacy `false` sentinel item in an assigned relation list.
     */
    public function getKeepMissingRelatedAlias(string $alias): bool
    {
        return (bool)($this->keepMissingRelated[$this->normalizeRelationAlias($alias)] ?? true);
    }
    
    /**
     * Set whether related records missing from a submitted list are kept for one alias.
     *
     * See `setKeepMissingRelated()` for what false removes on save.
     */
    public function setKeepMissingRelatedAlias(string $alias, bool $keepMissing): void
    {
        $this->keepMissingRelated[$this->normalizeRelationAlias($alias)] = $keepMissing;
    }
    
    /**
     * Get the current relationship context
     */
    public function getRelationshipContext(): string
    {
        return $this->relationshipContext;
    }
    
    /**
     * Set the current relationship context
     */
    public function setRelationshipContext(string $context): void
    {
        $this->relationshipContext = $context;
    }
    
    /**
     * Return the dirtyRelated entities
     *
     * @return array<string, mixed>
     */
    public function getDirtyRelated(): array
    {
        return $this->dirtyRelated;
    }
    
    /**
     * Set the dirtyRelated entities
     */
    public function setDirtyRelated(array $dirtyRelated): void
    {
        $this->dirtyRelated = $this->normalizeRelationAliases($dirtyRelated);
    }
    
    /**
     * Return the dirtyRelated entities
     */
    public function getDirtyRelatedAlias(string $alias): mixed
    {
        return $this->dirtyRelated[$this->normalizeRelationAlias($alias)];
    }
    
    /**
     * Return the dirtyRelated entities
     */
    public function setDirtyRelatedAlias(string $alias, mixed $value): void
    {
        $alias = $this->normalizeRelationAlias($alias);
        $this->dirtyRelated[$alias] = $value;
        $this->writeDeclaredRelatedAlias($alias, $value);
    }
    
    /**
     * Check whether the current entity has dirty related or not
     */
    public function hasDirtyRelated(): bool
    {
        return (bool)count($this->dirtyRelated);
    }
    
    /**
     * Check whether the current entity has dirty related or not
     */
    public function hasDirtyRelatedAlias(string $alias): bool
    {
        return array_key_exists($this->normalizeRelationAlias($alias), $this->dirtyRelated);
    }

    /**
     * Return the eager-loaded related entities
     *
     * @return array<string, mixed>
     */
    public function getLoadedRelated(): array
    {
        return $this->loadedRelated;
    }

    /**
     * Set the eager-loaded related entities
     */
    public function setLoadedRelated(array $loadedRelated): void
    {
        $this->loadedRelated = $this->normalizeRelationAliases($loadedRelated);
    }

    /**
     * Return eager-loaded related entities for one alias
     */
    public function getLoadedRelatedAlias(string $alias): mixed
    {
        return $this->loadedRelated[$this->normalizeRelationAlias($alias)] ?? null;
    }

    /**
     * Set eager-loaded related entities for one alias
     */
    public function setLoadedRelatedAlias(string $alias, mixed $value): void
    {
        $alias = $this->normalizeRelationAlias($alias);
        $this->loadedRelated[$alias] = $value;
        $this->writeDeclaredRelatedAlias($alias, $value);
    }

    /**
     * Check whether an eager-loaded relation alias exists
     */
    public function hasLoadedRelatedAlias(string $alias): bool
    {
        return array_key_exists($this->normalizeRelationAlias($alias), $this->loadedRelated);
    }

    /**
     * Store a related value in both Phalcon's native relation cache and
     * PhalconKit's read-only eager-loading cache.
     *
     * Phalcon 5.18's native eager loader calls this method while hydrating
     * `find(['eager' => [...]])` results. Mirroring the value keeps direct
     * property access, `getRelated()`, exports, and native
     * `isRelationshipLoaded()` checks consistent without marking the relation
     * for persistence.
     *
     * @param string $alias Registered relationship alias.
     * @param mixed $records Related model, row, resultset, or null.
     *
     * @return ModelInterface The current model instance.
     */
    #[\Override]
    public function setRelated(string $alias, mixed $records): ModelInterface
    {
        $model = parent::setRelated($alias, $records);
        $this->setLoadedRelatedAlias($alias, $records);

        return $model;
    }

    private function normalizeRelationAlias(string $alias): string
    {
        return mb_strtolower($alias);
    }

    private function normalizeRelationAliases(array $related): array
    {
        $normalized = [];
        foreach ($related as $alias => $value) {
            $normalized[is_string($alias) ? $this->normalizeRelationAlias($alias) : $alias] = $value;
        }

        return $normalized;
    }

    private function writeDeclaredRelatedAlias(string $alias, mixed $value): void
    {
        if (!property_exists($this, $alias)) {
            return;
        }

        $property = new \ReflectionProperty($this, $alias);
        if (!$property->isStatic()) {
            $property->setValue($this, $value);
        }
    }
    
    /**
     * Assigns values to the model from an array, with options to control which fields are assigned.
     * Handles related records using `assignRelated`. Nested relation maps are
     * omitted from native scalar assignment, whose map values must be field
     * names. Scalar maps and array/JSON attribute values retain native behavior.
     *
     * @param array $data The array of data to assign to the model.
     * @param array|null $whiteList An optional array specifying which fields in the model can be assigned.
     * @param array|null $dataColumnMap An optional column map to transform external keys into internal model field names.
     *
     * @return ModelInterface Returns the updated ModelInterface instance.
     * @throws InvalidArgumentException
     */
    public function assign(array $data, $whiteList = null, $dataColumnMap = null): ModelInterface
    {
        $this->assignRelated($data, $whiteList, $dataColumnMap);
        if (is_array($dataColumnMap)) {
            foreach ($dataColumnMap as $alias => $map) {
                if (is_array($map) && $this->getModelsManager()->getRelationByAlias(static::class, (string)$alias)) {
                    unset($dataColumnMap[$alias]);
                }
            }
        }
        return parent::assign($data, $whiteList, $dataColumnMap);
    }
    
    /**
     * Assign relation payloads in `$data` to their relationship aliases.
     *
     * Each key that names a defined relation and passes `$whiteList` becomes
     * dirty related data that Phalcon saves with the parent:
     *
     * - a model instance of the referenced class is used as is;
     * - an array of fields resolves an existing record by primary key, then by
     *   relation key (see `getEntityFromData()`), and assigns the fields to it,
     *   or builds a new record;
     * - a scalar is used as the value of the relation's referenced field;
     * - a list applies these rules to each item.
     *
     * Related records missing from a submitted list are kept by default, so an
     * empty list changes nothing and is equivalent to omitting the alias. When
     * `getKeepMissingRelatedAlias()` is false, the list is the complete set: an
     * empty list removes every related record and missing ones are removed on
     * save. A boolean or `'true'`/`'false'` item in a list is a legacy sentinel
     * that sets that keep-missing flag for the alias; prefer configuring it in
     * code.
     *
     * Direct-child ownership, adoption, and restore follow
     * `getRelationshipOptions()`. With `setStrictRelatedAssignment(true)`,
     * unsupported payload shapes are rejected instead of ignored.
     *
     * @param array<array-key, mixed> $data Relation aliases => payloads; other keys are ignored.
     * @param array|null $whiteList Allowed aliases, optionally mapping an alias to its nested field list.
     * @param array|null $dataColumnMap Column map applied to nested records.
     *
     * @return ModelInterface This model.
     * @throws InvalidArgumentException With code 400 when an item is an instance
     *     of the wrong model, an existing direct child belongs to another parent,
     *     or strict assignment rejects the payload shape.
     */
    public function assignRelated(array $data, ?array $whiteList = null, ?array $dataColumnMap = null): ModelInterface
    {
        assert($this instanceof Model);
        
        // no data, nothing to do
        if (empty($data)) {
            return $this;
        }
        
        // Get the current model class name
        $modelClass = get_class($this);
        
        $modelsManager = $this->getModelsManager();
        
        foreach ($data as $alias => $relationData) {
            if (!is_string($alias)) {
                throw new LogicException('Invalid relation alias `' . $alias . '` on model `' . $modelClass . '`', 400);
            }

            $relation = $modelsManager->getRelationByAlias($modelClass, $alias);

            // Alias is not whitelisted. Keep permissive legacy behavior unless
            // strict relation assignment explicitly opts into exceptions.
            if (!is_null($whiteList) && !$this->isRelatedAssignmentWhiteListed($alias, $whiteList)) {
                if ($relation && $this->isStrictRelatedAssignment()) {
                    throw new InvalidArgumentException(
                        'Relationship alias `' . $alias . '` on model `' . $modelClass .
                        '` is not allowed by the current assignment whitelist.',
                        400
                    );
                }

                continue;
            }

            // Unknown relationship aliases are skipped for backward
            // compatibility. In strict mode, only complex payloads that are
            // not known model columns are treated as relation mistakes because
            // scalar keys still need to pass through native model assignment.
            if (!$relation instanceof RelationInterface) {
                if (
                    $this->isStrictRelatedAssignment()
                    && $this->isRelationPayload($relationData)
                    && !$this->isModelAssignmentField($alias, $dataColumnMap)
                ) {
                    throw new InvalidArgumentException(
                        'Unknown relationship alias `' . $alias . '` on model `' . $modelClass .
                        '` while strict relationship assignment is enabled.',
                        400
                    );
                }

                continue;
            }

            $type = $relation->getType();

            $fields = $relation->getFields();
            $fields = is_array($fields) ? $fields : [$fields];

            $referencedFields = $relation->getReferencedFields();
            $referencedFields = is_array($referencedFields) ? $referencedFields : [$referencedFields];

            $referencedModel = $relation->getReferencedModel();
            $assign = null;

            if (is_int($relationData) || is_string($relationData)) {
                $relationData = [$referencedFields[0] => $relationData];
            }

            if ($relationData instanceof ModelInterface) {
                if ($relationData instanceof $referencedModel) {
                    $assign = $relationData;
                }
                else {
                    throw new InvalidArgumentException('Instance of `' . get_class($relationData) . '` received on model `' . $modelClass . '` in alias `' . $alias . ', expected instance of `' . $referencedModel . '`', 400);
                }
            }

            // array | traversable | resultset
            elseif (is_array($relationData) || $relationData instanceof \Traversable) {
                $assign = [];

                $getEntityParams = [
                    'alias' => $alias,
                    'fields' => $referencedFields,
                    'modelClass' => $referencedModel,
                    'readFields' => $fields,
                    'type' => $type,
                    'whiteList' => $whiteList,
                    'dataColumnMap' => $dataColumnMap,
                ];

                if (empty($relationData) && !in_array($type, [Relation::HAS_MANY_THROUGH, Relation::HAS_MANY])) {
                    $assign = $this->getEntityFromData($relationData, $getEntityParams);
                }
                else {
                    foreach ($relationData as $traversedKey => $traversedData) {
                        // Array of things
                        if (is_int($traversedKey)) {
                            $entity = null;

                            // Legacy payloads use boolean sentinels to choose
                            // whether missing related records are kept.
                            // if [alias => [true, ...]
                            if ($traversedData === 'false') {
                                $traversedData = false;
                            }
                            if ($traversedData === 'true') {
                                $traversedData = true;
                            }

                            if (is_bool($traversedData)) {
                                $this->setKeepMissingRelatedAlias($alias, $traversedData);
                                continue;
                            }

                            // if [alias => [1, 2, 3, ...]]
                            if (is_int($traversedData) || is_string($traversedData)) {
                                $traversedData = [$referencedFields[0] => $traversedData];
                            }

                            // if [alias => AliasModel]
                            if ($traversedData instanceof ModelInterface) {
                                if ($traversedData instanceof $referencedModel) {
                                    $entity = $traversedData;
                                }
                                else {
                                    throw new InvalidArgumentException('Instance of `' . get_class($traversedData) . '` received on model `' . $modelClass . '` in alias `' . $alias . ', expected instance of `' . $referencedModel . '`', 400);
                                }
                            }

                            // if [alias => [[id => 1], [id => 2], [id => 3], ....]]
                            elseif (is_array($traversedData) || $traversedData instanceof \Traversable) {
                                $entity = $this->getEntityFromData((array)$traversedData, $getEntityParams);
                            }
                            elseif ($this->isStrictRelatedAssignment()) {
                                throw new InvalidArgumentException(
                                    'Unsupported relationship payload item for alias `' . $alias .
                                    '` on model `' . $modelClass . '` at index `' . $traversedKey .
                                    '`. Expected model, array, traversable, integer, string, or boolean keep-missing sentinel; received `' .
                                    get_debug_type($traversedData) . '`.',
                                    400
                                );
                            }

                            if ($entity) {
                                $assign [] = $entity;
                            }
                        }

                        // if [alias => [id => 1]]
                        else {
                            $assign = $this->getEntityFromData((array)$relationData, $getEntityParams);
                            break;
                        }
                    }
                }
            }
            elseif ($this->isStrictRelatedAssignment()) {
                throw new InvalidArgumentException(
                    'Unsupported relationship payload for alias `' . $alias .
                    '` on model `' . $modelClass .
                    '`. Expected model, array, traversable, integer, or string; received `' .
                    get_debug_type($relationData) . '`.',
                    400
                );
            }

            // we got something to assign
            if (!empty($assign) || !$this->getKeepMissingRelatedAlias($alias)) {
                $this->{$alias} = $assign;

                // fix to force recursive parent save from children entities within _preSaveRelatedRecords method
                if ($this->{$alias} && $this->{$alias} instanceof ModelInterface) {
                    $this->{$alias}->setDirtyState(Model::DIRTY_STATE_TRANSIENT);
                }

                $this->dirtyRelated[$this->normalizeRelationAlias($alias)] = $this->{$alias} ?? false;
                if (empty($assign)) {
                    $this->dirtyRelated[$this->normalizeRelationAlias($alias)] = [];
                }
            }
        }
        
        return $this;
    }

    /**
     * Check whether a relation alias is allowed by a nested assignment whitelist.
     *
     * The whitelist can contain relation aliases as plain values or as keys that
     * point to nested allowed fields. This mirrors existing PhalconKit save-field
     * payloads without forcing callers to choose one representation.
     */
    private function isRelatedAssignmentWhiteListed(string $alias, array $whiteList): bool
    {
        return array_key_exists($alias, $whiteList) || in_array($alias, $whiteList, true);
    }

    /**
     * Determine whether an unknown key carries relationship-shaped data.
     *
     * Scalar unknown keys are left to native model assignment. Complex values
     * are the only safe candidates for strict relationship-alias validation
     * because they are how REST/save payloads express nested relations.
     */
    private function isRelationPayload(mixed $value): bool
    {
        return $value instanceof ModelInterface
            || $value instanceof \Traversable
            || is_array($value);
    }

    /**
     * Check whether a non-relation assignment key is a known model field.
     *
     * Strict relationship assignment must not reject JSON/array columns or
     * mapped model attributes just because their values look like nested
     * relation payloads. The optional data column map is checked first because
     * callers may use external request keys that Phalcon maps before writing.
     */
    private function isModelAssignmentField(string $field, ?array $dataColumnMap = null): bool
    {
        if ($dataColumnMap !== null) {
            if (array_key_exists($field, $dataColumnMap) || in_array($field, $dataColumnMap, true)) {
                return true;
            }
        }

        assert($this instanceof ModelInterface);
        $metaData = $this->getModelsMetaData();

        if (in_array($field, $metaData->getAttributes($this), true)) {
            return true;
        }

        $columnMap = $metaData->getColumnMap($this) ?? [];
        if (array_key_exists($field, $columnMap) || in_array($field, $columnMap, true)) {
            return true;
        }

        $reverseColumnMap = $metaData->getReverseColumnMap($this) ?? [];
        return array_key_exists($field, $reverseColumnMap) || in_array($field, $reverseColumnMap, true);
    }

    private function isDirectOwnedRelationType(?int $type): bool
    {
        return in_array($type, [Relation::HAS_ONE, Relation::HAS_MANY], true);
    }

    private function assertDirectRelatedRecordCanBeAssigned(
        ?string $alias,
        ?int $type,
        array $relationFields,
        array $referencedFields,
        EntityInterface $record
    ): void {
        if (
            $alias === null
            || !$this->isDirectOwnedRelationType($type)
            || !$this->getRelationshipOption('enforceDirectOwnership', $alias, false)
        ) {
            return;
        }

        $ownershipState = $this->getDirectRelatedOwnershipState($relationFields, $referencedFields, $record);
        if ($ownershipState === 'owned') {
            return;
        }

        if (
            $ownershipState === 'unowned'
            && $this->getRelationshipOption('allowUnownedDirectRelationAdoption', $alias, true)
        ) {
            return;
        }

        $reason = $ownershipState === 'unowned'
            ? 'is not attached to the current model'
            : 'belongs to another model';

        throw new InvalidArgumentException(
            'Related record `' . get_class($record) . '` for alias `' . $alias . '` ' . $reason .
            ' and cannot be assigned through a direct relationship.',
            400
        );
    }

    private function getDirectRelatedOwnershipState(
        array $relationFields,
        array $referencedFields,
        EntityInterface $record
    ): string {
        $hasReferencedValue = false;

        foreach ($relationFields as $key => $relationField) {
            if (!array_key_exists($key, $referencedFields)) {
                return 'foreign';
            }

            $referencedValue = $record->readAttribute($referencedFields[$key]);
            if ($this->isEmptyRelationValue($referencedValue)) {
                continue;
            }

            $hasReferencedValue = true;
            if (!$this->isSameRelationValue($this->readAttribute($relationField), $referencedValue)) {
                return 'foreign';
            }
        }

        return $hasReferencedValue ? 'owned' : 'unowned';
    }

    private function isEmptyRelationValue(mixed $value): bool
    {
        return $value === null || $value === '';
    }

    private function isSameRelationValue(mixed $expected, mixed $actual): bool
    {
        if ($expected === $actual) {
            return true;
        }

        if ($expected === null || $actual === null) {
            return false;
        }

        return (string)$expected === (string)$actual;
    }

    private function prepareDirectRelatedRecordForSave(
        RelationInterface $relation,
        EntityInterface $record,
        ?string $alias,
        ?int $index = null
    ): bool {
        if (!$this->isDirectOwnedRelationType($relation->getType())) {
            return true;
        }

        $relationFields = $relation->getFields();
        $relationFields = is_array($relationFields) ? $relationFields : [$relationFields];

        $referencedFields = $relation->getReferencedFields();
        $referencedFields = is_array($referencedFields) ? $referencedFields : [$referencedFields];

        $this->assertDirectRelatedRecordCanBeAssigned(
            $alias,
            $relation->getType(),
            $relationFields,
            $referencedFields,
            $record
        );

        if (!$this->getRelationshipOption('autoRestoreDirectRelations', $alias, false)) {
            return true;
        }

        if (
            $this->getDirectRelatedOwnershipState($relationFields, $referencedFields, $record) !== 'owned'
            || !$record instanceof SoftDeleteInterface
            || !$record->isDeleted()
        ) {
            return true;
        }

        if ($record->restore()) {
            return true;
        }

        assert($record instanceof ModelInterface);
        $messageAlias = $alias ?? '';
        $this->appendMessagesFromRecord($record, $messageAlias, $index);
        $this->appendMessage(new Message(
            'Unable to restore previously deleted related entity `' . get_class($record) . '`',
            $messageAlias,
            'Bad Request',
            400
        ));

        return false;
    }
    
    /**
     *  Saves related records that must be stored prior to save the master record
     *  Refactored based on the native cphalcon version, so we can support :
     *  - combined keys on relationship definition
     *  - relationship context within the model messages based on the alias definition
     *
     * A null belongs-to entry has no related model to persist. Its application
     * setter may already have cleared the foreign-key attributes; otherwise
     * those attributes stay unchanged. Keep the entry in Core's dirty cache
     * while allowing the master record's normal save and transaction lifecycle.
     *
     * Only a `false` return rolls back here. An exception leaves the transaction
     * open for `doSave()`, which rolls it back exactly once; rolling back before
     * throwing would also undo a transaction the caller opened.
     *
     * @param AdapterInterface $connection
     * @param array<string, mixed> $related Related values indexed by alias; belongs-to values may be models or null.
     * @param CollectionInterface $visited
     * @return bool
     * @throws InvalidArgumentException
     */
    protected function preSaveRelatedRecords(AdapterInterface $connection, $related, CollectionInterface $visited): bool
    {
        $nesting = false;
        
        $connection->begin($nesting);
        $className = get_class($this);
        
        $modelsManager = $this->getModelsManager();
        
        foreach ($related as $alias => $record) {
            $relation = $modelsManager->getRelationByAlias($className, $alias);
            
            if ($relation instanceof RelationInterface) {
                $type = $relation->getType();
                
                // Only belongsTo are stored before save the master record
                if ($type === Relation::BELONGS_TO) {
                    if ($record === null) {
                        continue;
                    }
                    // Belongs-to relation: We only support model interface
                    if (!($record instanceof ModelInterface)) {
                        throw new InvalidArgumentException(
                            'Instance of `' . get_debug_type($record) . '` received on model `' . $className . '` in alias `' . $alias .
                            '`, expected instance of `' . ModelInterface::class . '` as part of the belongs-to relation',
                            400
                        );
                    }
                    
                    $relationFields = $relation->getFields();
                    $relationFields = is_array($relationFields) ? $relationFields : [$relationFields];
                    
                    $referencedFields = $relation->getReferencedFields();
                    $referencedFields = is_array($referencedFields) ? $referencedFields : [$referencedFields];
                    
                    // Set the relationship context
                    if ($record instanceof RelationshipInterface) {
                        $currentRelationshipContext = $this->getRelationshipContext();
                        $relationshipPrefix = !empty($currentRelationshipContext) ? $currentRelationshipContext . '.' : '';
                        $record->setRelationshipContext($relationshipPrefix . $alias);
                    }
                    
                    assert($record instanceof Model);
                    if (!$record->doSave($visited)) {
                        $this->appendMessagesFromRecord($record, $alias);
                        $connection->rollback($nesting);
                        return false;
                    }
                    
                    // assign referenced value to the current model
                    foreach ($referencedFields as $key => $referencedField) {
                        $this->{$relationFields[$key]} = $record->readAttribute($referencedField);
                    }
                }
            }
        }
        
        return true;
    }
    
    /**
     * Processes the saving of related records for the current model.
     * Performs operations based on relationship types such as HAS_MANY, HAS_ONE, HAS_MANY_THROUGH, etc.
     * Handles automatic deletion of missing related records and ensures correct binding and transaction management.
     * As in preSaveRelatedRecords(), only a `false` return rolls back here; doSave() rolls back after an exception.
     *
     * NOTE: we need this, this behavior only happens:
     * - in many-to-many nodes
     * Fix uniqueness on combined keys in node entities, and possibly more...
     * @link https://forum.phalconphp.com/discussion/2190/many-to-many-expected-behaviour
     * @link http://stackoverflow.com/questions/23374858/update-a-records-n-n-relationships
     * @link https://github.com/phalcon/cphalcon/issues/2871
     *
     * @param AdapterInterface $connection Database connection instance used for transactions.
     * @param array|object[]|ModelInterface[] $related Related records to be saved, provided as arrays or objects.
     * @param CollectionInterface $visited A collection of already visited models to prevent recursion.
     * @return bool Returns true on successful processing of related records, false if an error occurs.
     * @throws InvalidArgumentException Throws an exception if there are no defined relations for a given alias or if invalid data types are provided.
     */
    protected function postSaveRelatedRecords(AdapterInterface $connection, $related, CollectionInterface $visited): bool
    {
        assert($this instanceof ModelInterface);
        $nesting = false;
        
        if ($related) {
            foreach ($related as $lowerCaseAlias => $assign) {
                $modelsManager = $this->getModelsManager();
                $relation = $modelsManager->getRelationByAlias(get_class($this), $lowerCaseAlias);
                
                if (!$relation) {
                    if (is_array($assign)) {
                        throw new InvalidArgumentException("There are no defined relations for the model '" . get_class($this) . "' using alias '" . $lowerCaseAlias . "'");
                    }
                }
                assert($relation instanceof RelationInterface);
                
                /**
                 * Discard belongsTo relations
                 */
                if ($relation->getType() === Relation::BELONGS_TO) {
                    continue;
                }
                
                if (!is_array($assign) && !is_object($assign)) {
                    throw new InvalidArgumentException('Only objects/arrays can be stored as part of has-many/has-one/has-one-through/has-many-to-many relations');
                }
                
                /**
                 * Custom logic for single-to-many relationships
                 */
                if ($relation->getType() === Relation::HAS_MANY) {
                    // auto-delete missing related if keepMissingRelated is false
                    if (!$this->getKeepMissingRelatedAlias($lowerCaseAlias)) {
                        $originFields = $relation->getFields();
                        $originFields = is_array($originFields) ? $originFields : [$originFields];
                        
                        $referencedFields = $relation->getReferencedFields();
                        $referencedFields = is_array($referencedFields) ? $referencedFields : [$referencedFields];
                        
                        $referencedModelClass = $relation->getReferencedModel();
                        $referencedModel = $modelsManager->load($referencedModelClass);
                        
                        $referencedPrimaryKeyAttributes = $referencedModel->getModelsMetaData()->getPrimaryKeyAttributes($referencedModel);
                        $referencedBindTypes = $referencedModel->getModelsMetaData()->getBindTypes($referencedModel);
                        
                        $originBind = [];
                        foreach ($originFields as $originField) {
                            $originBind [] = $this->readAttribute($originField);
                        }
                    
                        $idBindType = count($referencedPrimaryKeyAttributes) === 1 ? $referencedBindTypes[$referencedPrimaryKeyAttributes[0]] : Column::BIND_PARAM_STR;
                        
                        $idListToKeep = [0];
                        foreach ($assign as $entity) {
                            $buildPrimaryKey = [];
                            foreach ($referencedPrimaryKeyAttributes as $referencedPrimaryKey => $referencedPrimaryKeyAttribute) {
                                $buildPrimaryKey [] = $entity->readAttribute($referencedPrimaryKeyAttribute);
                            }
                            $idListToKeep [] = implode('.', $buildPrimaryKey);
                        }
                        
                        // fetch missing related entities
                        $referencedEntityToDeleteResultset = $referencedModel::find([
                            'conditions' => implode_sprintf(array_merge($referencedFields), ' and ', '[' . $referencedModelClass . '].[%s] = ?%s') .
                            ' and concat(' . implode_sprintf($referencedPrimaryKeyAttributes, ', \'.\', ', '[' . $referencedModelClass . '].[%s]') . ') not in ({id:array})',
                            'bind' => [...$originBind, 'id' => $idListToKeep],
                            'bindTypes' => [...array_fill(0, count($referencedFields), Column::BIND_PARAM_STR), 'id' => $idBindType],
                        ]);
                        
                        // delete missing related entities
                        if (!$referencedEntityToDeleteResultset->delete()) {
                            $this->appendMessagesFromResultset($referencedEntityToDeleteResultset, $lowerCaseAlias);
                            $this->appendMessage(new Message('Unable to delete node entity `' . $referencedModelClass . '`', $lowerCaseAlias, 'Bad Request', 400));
                            $connection->rollback($nesting);
                            return false;
                        }
                    }
                }
                
                /**
                 * Custom logic for many-to-many relationships
                 */
                elseif ($relation->getType() === Relation::HAS_MANY_THROUGH) {
                    $originFields = $relation->getFields();
                    $originFields = is_array($originFields) ? $originFields : [$originFields];
                    
                    $intermediateModelClass = $relation->getIntermediateModel();
                    $intermediateModel = $modelsManager->load($intermediateModelClass);
                    
                    $intermediateFields = $relation->getIntermediateFields();
                    $intermediateFields = is_array($intermediateFields) ? $intermediateFields : [$intermediateFields];
                    
                    $intermediateReferencedFields = $relation->getIntermediateReferencedFields();
                    $intermediateReferencedFields = is_array($intermediateReferencedFields) ? $intermediateReferencedFields : [$intermediateReferencedFields];
                    
                    $referencedFields = $relation->getReferencedFields();
                    $referencedFields = is_array($referencedFields) ? $referencedFields : [$referencedFields];
                    
                    $intermediatePrimaryKeyAttributes = $intermediateModel->getModelsMetaData()->getPrimaryKeyAttributes($intermediateModel);
                    $intermediateBindTypes = $intermediateModel->getModelsMetaData()->getBindTypes($intermediateModel);
                    
                    // get current model bindings
                    $originBind = [];
                    foreach ($originFields as $originField) {
                        $originBind [] = $this->readAttribute($originField);
                    }
                    
                    $nodeIdListToKeep = [];
                    foreach ($assign as $key => $entity) {
                        // get referenced model bindings
                        $referencedBind = [];
                        foreach ($referencedFields as $referencedField) {
                            assert($entity instanceof EntityInterface);
                            $referencedBind [] = $entity->readAttribute($referencedField);
                        }
                        
                        $nodeEntity = $intermediateModel::findFirst([
                            'conditions' => implode_sprintf(array_merge($intermediateFields, $intermediateReferencedFields), ' and ', '[' . $intermediateModelClass . '].[%s] = ?%s'),
                            'bind' => [...$originBind, ...$referencedBind],
                            'bindTypes' => array_fill(0, count($intermediateFields) + count($intermediateReferencedFields), Column::BIND_PARAM_STR),
                        ]);
                        
                        if ($nodeEntity) {
                            $buildPrimaryKey = [];
                            foreach ($intermediatePrimaryKeyAttributes as $intermediatePrimaryKey => $intermediatePrimaryKeyAttribute) {
                                $buildPrimaryKey [] = $nodeEntity->readAttribute($intermediatePrimaryKeyAttribute);
                            }
                            $nodeIdListToKeep [] = implode('.', $buildPrimaryKey);
                            
                            // Restoring node entities if previously soft deleted
                            if ($nodeEntity instanceof SoftDeleteInterface && $nodeEntity->isDeleted() && !$nodeEntity->restore()) {
                                assert($nodeEntity instanceof ModelInterface);
                                $this->appendMessagesFromRecord($nodeEntity, $lowerCaseAlias, $key);
                                $this->appendMessage(new Message('Unable to restored previously deleted related node `' . $intermediateModelClass . '`', $lowerCaseAlias, 'Bad Request', 400));
                                $connection->rollback($nesting);
                                return false;
                            }
                            
                            // save edge record
                            assert($entity instanceof Model);
                            if (!$entity->doSave($visited)) {
                                $this->appendMessagesFromRecord($entity, $lowerCaseAlias, $key);
                                $this->appendMessage(new Message('Unable to save related entity `' . $intermediateModelClass . '`', $lowerCaseAlias, 'Bad Request', 400));
                                $connection->rollback($nesting);
                                return false;
                            }
                            
                            // remove it
                            unset($related[$lowerCaseAlias][$key]);
                            
                            // Keep the assignment array in sync after the edge
                            // record has been persisted.
                            if (is_array($assign)) {
                                unset($assign[$key]);
                            }
                        }
                    }
                    
                    if (!$this->getKeepMissingRelatedAlias($lowerCaseAlias)) {
                        $idBindType = count($intermediatePrimaryKeyAttributes) === 1 ? $intermediateBindTypes[$intermediatePrimaryKeyAttributes[0]] : Column::BIND_PARAM_STR;
                        $nodeIdListToKeep = empty($nodeIdListToKeep) ? [0] : array_keys(array_flip($nodeIdListToKeep));
                        $nodeEntityToDeleteResultset = $intermediateModel::find([
                            'conditions' => implode_sprintf(array_merge($intermediateFields), ' and ', '[' . $intermediateModelClass . '].[%s] = ?%s')
                                . ' and concat(' . implode_sprintf($intermediatePrimaryKeyAttributes, ', \'.\', ', '[' . $intermediateModelClass . '].[%s]') . ') not in ({id:array})',
                            'bind' => [...$originBind, 'id' => $nodeIdListToKeep],
                            'bindTypes' => [...array_fill(0, count($intermediateFields), Column::BIND_PARAM_STR), 'id' => $idBindType],
                        ]);
                        
                        // delete missing related
                        if ($nodeEntityToDeleteResultset instanceof Model\Resultset && $nodeEntityToDeleteResultset->count() && !$nodeEntityToDeleteResultset->delete()) {
                            $this->appendMessagesFromResultset($nodeEntityToDeleteResultset, $lowerCaseAlias);
                            $this->appendMessage(new Message('Unable to delete node entity `' . $intermediateModelClass . '`', $lowerCaseAlias, 'Bad Request', 400));
                            $connection->rollback($nesting);
                            return false;
                        }
                    }
                }
                
                $relationFields = $relation->getFields();
                $relationFields = is_array($relationFields) ? $relationFields : [$relationFields];
                
                foreach ($relationFields as $relationField) {
                    if (!property_exists($this, $relationField)) {
                        throw new InvalidArgumentException("The column '" . $relationField . "' needs to be present in the model");
                    }
                }
                
                $relatedRecords = is_array($assign) ? $assign : [$assign];
                
                if ($this->postSaveRelatedThroughAfter($relation, $relatedRecords, $visited) === false) {
                    $this->appendMessage(new Message('Unable to save related through after', $lowerCaseAlias, 'Bad Request', 400));
                    $connection->rollback($nesting);
                    return false;
                }
                
                if ($this->postSaveRelatedRecordsAfter($relation, $relatedRecords, $visited) === false) {
                    $this->appendMessage(new Message('Unable to save related records after', $lowerCaseAlias, 'Bad Request', 400));
                    $connection->rollback($nesting);
                    return false;
                }
            }
        }
        
        /**
         * Commit the implicit transaction
         */
        $connection->commit($nesting);
        return true;
    }
    
    /**
     * Save direct (has-one/has-many) related records after the parent is saved.
     *
     * Each record is checked against the direct-ownership policy, receives the
     * parent's key values in its referenced fields, and is saved. A failed save
     * or an exception thrown while saving a record is reported as a message on
     * this model under the relation alias, and the method returns false so the
     * caller rolls back the save. Through relations are skipped.
     *
     * @param RelationInterface $relation The relation being saved.
     * @param array|object[]|ModelInterface[] $relatedRecords Related records to save.
     * @param CollectionInterface $visited Records already visited in this save, to prevent cycles.
     *
     * @return bool|null True when every record saved, false when one failed,
     *     null for a through relation.
     */
    public function postSaveRelatedRecordsAfter(RelationInterface $relation, array $relatedRecords, CollectionInterface $visited): ?bool
    {
        if ($relation->isThrough()) {
            return null;
        }
        
        $lowerCaseAlias = $relation->getOption('alias');
        
        $relationFields = $relation->getFields();
        $relationFields = is_array($relationFields) ? $relationFields : [$relationFields];
        
        $referencedFields = $relation->getReferencedFields();
        $referencedFields = is_array($referencedFields) ? $referencedFields : [$referencedFields];
        
        foreach ($relatedRecords as $recordAfter) {
            assert($recordAfter instanceof EntityInterface);
            assert($recordAfter instanceof Model);
            if (!$this->prepareDirectRelatedRecordForSave($relation, $recordAfter, $lowerCaseAlias)) {
                return false;
            }

            foreach ($relationFields as $key => $relationField) {
                $recordAfter->writeAttribute($referencedFields[$key], $this->readAttribute($relationField));
            }
            
            try {
                // Save the record and get messages
                if (!$recordAfter->doSave($visited)) {
                    $this->appendMessagesFromRecord($recordAfter, $lowerCaseAlias);
                    return false;
                }
            } catch (\Exception $e) {
                $this->appendMessages([
                    new Message($e->getMessage() . ' - ' . $e->getCode(), $lowerCaseAlias, 'Exception', (int)$e->getCode()),
                ]);
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Save many-to-many and has-one-through targets and their link rows.
     *
     * Each target record is saved (so submitted fields update the shared
     * target), then a link row is created for it; a has-one-through relation
     * reuses its single existing link row. A failed save is reported as a
     * message under the relation alias and returns false. Exceptions, such as a
     * database error, propagate; `Model::doSave()` rolls back the save's
     * transaction before rethrowing. Links that already existed are handled by
     * `postSaveRelatedRecords()` before this method runs.
     *
     * @param RelationInterface $relation The relation being saved.
     * @param array|object[]|ModelInterface[] $relatedRecords Target records not yet linked.
     * @param CollectionInterface $visited Records already visited in this save, to prevent cycles.
     *
     * @return bool|null True when every target and link saved, false when one
     *     failed, null when the relation is not a through relation.
     */
    public function postSaveRelatedThroughAfter(RelationInterface $relation, array $relatedRecords, CollectionInterface $visited): ?bool
    {
        assert($this instanceof RelationshipInterface);
        assert($this instanceof EntityInterface);
        assert($this instanceof ModelInterface);
        
        if (!$relation->isThrough()) {
            return null;
        }
        
        $modelsManager = $this->getModelsManager();
        $lowerCaseAlias = $relation->getOption('alias');
        
        $relationFields = $relation->getFields();
        $relationFields = is_array($relationFields) ? $relationFields : [$relationFields];
        
        $referencedFields = $relation->getReferencedFields();
        $referencedFields = is_array($referencedFields) ? $referencedFields : [$referencedFields];
        
        $intermediateModelClass = $relation->getIntermediateModel();
        
        $intermediateFields = $relation->getIntermediateFields();
        $intermediateFields = is_array($intermediateFields) ? $intermediateFields : [$intermediateFields];
        
        $intermediateReferencedFields = $relation->getIntermediateReferencedFields();
        $intermediateReferencedFields = is_array($intermediateReferencedFields) ? $intermediateReferencedFields : [$intermediateReferencedFields];
        
        foreach ($relatedRecords as $relatedAfterKey => $recordAfter) {
            assert($recordAfter instanceof Model);
            
            // Save the record and get messages
            if (!$recordAfter->doSave($visited)) {
                $this->appendMessagesFromRecord($recordAfter, $lowerCaseAlias, $relatedAfterKey);
                return false;
            }
            
            // Create a new instance of the intermediate model
            $intermediateModel = $modelsManager->load($intermediateModelClass);
            
            /**
             *  Has-one-through relations can only use one intermediate model.
             *  If it already exists, it can be updated with the new referenced key.
             */
            if ($relation->getType() === Relation::HAS_ONE_THROUGH) {
                $bind = [];
                foreach ($relationFields as $relationField) {
                    $bind[] = $this->readAttribute($relationField);
                }
                
                $existingIntermediateModel = $intermediateModel::findFirst([
                    'conditions' => implode_sprintf($intermediateFields, ' and ', '[' . $intermediateModelClass . '].[%s] = ?%s'),
                    'bind' => $bind,
                    'bindTypes' => array_fill(0, count($bind), Column::BIND_PARAM_STR),
                ]);
                
                if ($existingIntermediateModel) {
                    $intermediateModel = $existingIntermediateModel;
                }
            }
            
            // Set intermediate model columns values
            assert($intermediateModel instanceof Model);
            foreach ($relationFields as $relationFieldKey => $relationField) {
                $intermediateModel->writeAttribute($intermediateFields[$relationFieldKey], $this->readAttribute($relationField));
                $intermediateValue = $recordAfter->readAttribute($referencedFields[$relationFieldKey]);
                $intermediateModel->writeAttribute($intermediateReferencedFields[$relationFieldKey], $intermediateValue);
            }
            
            // Save the record and get messages
            if (!$intermediateModel->doSave($visited)) {
                $this->appendMessagesFromRecord($intermediateModel, $lowerCaseAlias);
                $this->appendMessage(new Message('Unable to save intermediate model `' . $intermediateModelClass . '`', $lowerCaseAlias, 'Bad Request', 400));
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Find the first record by its primary key attributes.
     * Values are bound in metadata column order, independently of payload key
     * order. Models without primary keys and incomplete key payloads do not
     * trigger a lookup. This helper does not authorize the returned record.
     *
     * @param array $data The data containing the primary key values.
     * @param string|null $modelClass The class name of the model to search for. If not provided, the current model class will be used.
     * 
     * @return ModelInterface|Model\Row|null The found record entity, or null when no complete key or record exists.
     */
    public function findFirstByPrimaryKeys(array $data, ?string $modelClass): ModelInterface|Row|null
    {
        assert($this instanceof ModelInterface);
        
        $modelClass ??= self::class;
        
        $modelsManager = $this->getModelsManager();
        $modelsMetaData = $this->getModelsMetaData();
        
        $relatedModel = $modelsManager->load($modelClass);
        $relatedPrimaryKeys = $modelsMetaData->getPrimaryKeyAttributes($relatedModel);
        $relatedPrimaryValues = array_intersect_key($data, array_flip($relatedPrimaryKeys));
        
        if ($relatedPrimaryKeys !== [] && count($relatedPrimaryKeys) === count($relatedPrimaryValues)) {
            return $relatedModel::findFirst([
                'conditions' => implode_sprintf($relatedPrimaryKeys, ' and ', '[' . $relatedModel::class . '].[%s] = ?%s'),
                'bind' => array_map(static fn (string $field): mixed => $relatedPrimaryValues[$field], $relatedPrimaryKeys),
                'bindTypes' => array_fill(0, count($relatedPrimaryValues), Column::BIND_PARAM_STR),
            ]) ?: null;
        }
        
        return null;
    }
    
    /**
     * Get the entity object from the given data.
     * It will try to find the existing record and then assign the new data.
     * - Will first try using the primary key of the related record
     * - Then will try using the defined relationship fields using the relationship alias
     * Existing direct children resolved by either lookup are checked against
     * the configured ownership/adoption policy before any data is assigned.
     * Empty key definitions never perform an unconstrained record lookup.
     *
     * @param array $data The data array.
     * @param array $configuration The configuration options.
     *                                - alias: The alias name.
     *                                - fields: The fields array.
     *                                - modelClass: The model class.
     *                                - readFields: The read fields array.
     *                                - type: The relationship type.
     *                                - whiteList: The whitelist array.
     *                                - dataColumnMap: The data column map array.
     *
     * @return ModelInterface|Model\Row|null The entity object or null if not found.
     * @throws InvalidArgumentException When configuration is invalid or an existing direct child violates the ownership policy.
     */
    public function getEntityFromData(array $data, array $configuration = []): ModelInterface|Row|null
    {
        assert($this instanceof ModelInterface);
        assert($this instanceof EntityInterface);
        
        $alias = $configuration['alias'] ?? null;
        $fields = $configuration['fields'] ?? [];
        $modelClass = $configuration['modelClass'] ?? null;
        $readFields = $configuration['readFields'] ?? null;
        $type = $configuration['type'] ?? null;
        $whiteList = $configuration['whiteList'] ?? null;
        $dataColumnMap = $configuration['dataColumnMap'] ?? null;
        
        if (!is_array($fields)) {
            throw new InvalidArgumentException('Parameter `fields` must be an array');
        }
        
        if (!isset($modelClass)) {
            throw new InvalidArgumentException('Parameter `modelClass` is mandatory');
        }
        
        // using primary key first
        $entity = $this->findFirstByPrimaryKeys($data, $modelClass);
        
        // not found, using the relationship fields instead
        if (!$entity) {
            if ($type === Relation::HAS_ONE || $type === Relation::BELONGS_TO) {
                // Sparse single-relation payloads can omit the foreign key when
                // it is already available on the parent record.
                if (!empty($readFields)) {
                    foreach ($readFields as $key => $field) {
                        if (empty($data[$fields[$key]])) {
                            $value = $this->readAttribute($field);
                            if (!empty($value)) {
                                $data [$fields[$key]] = $value;
                            }
                        }
                    }
                }
            }
            
            // array_keys_exists (if $referencedFields keys exists)
            $dataKeys = array_intersect_key($data, array_flip($fields));
            
            // all keys were found
            if ($fields !== [] && count($dataKeys) === count($fields)) {
                if ($type === Relation::HAS_MANY) {
                    $modelsMetaData = $this->getModelsMetaData();
                    $primaryKeys = $modelsMetaData->getPrimaryKeyAttributes($this);
                    
                    // Force primary keys for single to many
                    foreach ($primaryKeys as $primaryKey) {
                        if (!in_array($primaryKey, $fields, true)) {
                            $dataKeys [$primaryKey] = $data[$primaryKey] ?? null;
                            $fields [] = $primaryKey;
                        }
                    }
                }
                
                $modelsManager = $this->getModelsManager();
                $relatedModel = $modelsManager->load($modelClass);
                
                $entity = $relatedModel::findFirst([
                    'conditions' => implode_sprintf($fields, ' and ', '[' . $relatedModel::class . '].[%s] = ?%s'),
                    'bind' => array_map(static fn (string $field): mixed => $dataKeys[$field], $fields),
                    'bindTypes' => array_fill(0, count($dataKeys), Column::BIND_PARAM_STR),
                ]);
            }
        }

        // Check stored ownership before assignment can overwrite the owner keys,
        // regardless of which lookup resolved the existing record.
        if ($entity instanceof EntityInterface) {
            $this->assertDirectRelatedRecordCanBeAssigned(
                $alias,
                is_int($type) ? $type : null,
                is_array($readFields) ? $readFields : [],
                $fields,
                $entity
            );
        }
        
        // not found, we will create a new related entity
        if (!$entity) {
            $entity = new $modelClass();
        }
        
        assert($entity instanceof ModelInterface);
        
        // assign new values
        // can be null to bypass, empty array for nothing or filled array
        $whiteListAlias = isset($whiteList, $alias) ? $whiteList[$alias] ?? [] : null;
        $dataColumnMapAlias = isset($dataColumnMap, $alias) ? $dataColumnMap[$alias] ?? [] : null;
        if ($entity instanceof RelationshipInterface) {
            $entity->setStrictRelatedAssignment($this->isStrictRelatedAssignment());
        }

        $entity->assign($data, $whiteListAlias, $dataColumnMapAlias);
        
        return $entity;
    }
    
    public function appendMessages(array $messages = [], ?string $context = null, ?int $index = null): void
    {
        assert($this instanceof ModelInterface);
        foreach ($messages as $message) {
            $message->setMetaData([
                'index' => $this->rebuildMessageIndex($message, $index),
                'context' => $this->rebuildMessageContext($message, $context),
            ]);
            
            $this->appendMessage($message);
        }
    }
    
    /**
     * Appends messages from a record to the current messages container.
     *
     * @param ModelInterface|null $record The record from which to append the messages.
     * @param string|null $context The context in which the messages should be added. Defaults to null.
     * @param int|null $index The index at which the messages should be added. Defaults to 0.
     * 
     * @return void
     */
    public function appendMessagesFromRecord(?ModelInterface $record = null, ?string $context = null, ?int $index = null): void
    {
        if (isset($record)) {
            $this->appendMessages($record->getMessages(), $context, $index);
        }
    }
    
    /**
     * Append messages from a resultset to the current message container.
     *
     * @param ResultsetInterface|null $resultset The resultset containing the messages to be appended. If not provided, no messages will be appended.
     * @param string|null $context The context to assign to the appended messages. If not provided, the default context will be used.
     * @param int|null $index The index at which the messages should be inserted in the messages array. If not provided, the messages will be appended at the end.
     */
    public function appendMessagesFromResultset(?ResultsetInterface $resultset = null, ?string $context = null, ?int $index = null): void
    {
        if (isset($resultset)) {
            $this->appendMessages($resultset->getMessages(), $context, $index);
        }
    }
    
    /**
     * Appends messages from a record list to the current message container.
     *
     * @param iterable|null $recordList The list of records to append messages from.
     * @param string|null $context The context to associate with the messages.
     * @param int|null $index The index to use for the messages.
     * 
     * @return void
     */
    public function appendMessagesFromRecordList(?iterable $recordList = null, ?string $context = null, ?int $index = null): void
    {
        if (isset($recordList)) {
            $indexStr = $index !== null ? (string) $index : '';
            foreach ($recordList as $key => $record) {
                $this->appendMessagesFromRecord($record, $context . '[' . $indexStr . ']', $key);
            }
        }
    }
    
    /**
     * Rebuilds the message context.
     *
     * This method appends the given context to the previous context stored in the message metadata.
     * If there is no previous context, only the given context is returned.
     *
     * @param Message $message The message object whose context needs to be rebuilt.
     * @param string|null $context The context to be appended.
     *
     * @return string The rebuilt context
     */
    public function rebuildMessageContext(Message $message, ?string $context = null): string
    {
        $metaData = $message->getMetaData();
        $previousContext = $metaData['context'] ?? '';
        return $context . (empty($previousContext) ? '' : '.' . $previousContext);
    }
    
    /**
     * Rebuilds the message index.
     *
     * This method constructs the new message index based on the provided $index argument
     * and the previous index stored in the message's metadata. It returns the new index
     * as a string.
     *
     * @param Message $message The message object for which the index is being rebuilt.
     * @param int|null $index The new index to be assigned to the message. Can be null.
     * @return string The new index as a string
     */
    public function rebuildMessageIndex(Message $message, ?int $index = null): string
    {
        $metaData = $message->getMetaData();
        $previousIndex = $metaData['index'] ?? '';
        $indexStr = $index !== null ? (string) $index : '';
        return $indexStr . (empty($previousIndex) ? '' : '.' . $previousIndex);
    }
    
    /**
     * Retrieves the related records as an array.
     *
     * If $columns is provided, only the specified columns will be included in the array.
     * If $useGetter is set to true, it will use the getter methods of the related records.
     *
     * @param array|null $columns (optional) The columns to include in the array for each related record
     * @param bool $useGetter (optional) Whether to use getter methods of the related records (default: true)
     * 
     * @return array<string, mixed> The related records as an array
     */
    public function relatedToArray(?array $columns = null, bool $useGetter = true): array
    {
        $ret = [];
        
        assert($this instanceof ModelInterface);
        $columnMap = $this->getModelsMetaData()->getColumnMap($this);
        
        foreach (array_merge($this->getLoadedRelated(), $this->getDirtyRelated()) as $attribute => $related) {
            // Map column if defined
            if ($columnMap && isset($columnMap[$attribute])) {
                $attributeField = $columnMap[$attribute];
            }
            else {
                $attributeField = $attribute;
            }
            
            // Skip or set the related columns
            if ($columns) {
                if (!key_exists($attributeField, $columns) && !in_array($attributeField, $columns)) {
                    continue;
                }
            }
            $relatedColumns = $columns[$attributeField] ?? null;
            
            // Run toArray on related records
            if ($related instanceof ModelInterface && method_exists($related, 'toArray')) {
                $ret[$attributeField] = $related->toArray($relatedColumns, $useGetter);
            }
            elseif (is_iterable($related)) {
                $ret[$attributeField] = [];
                foreach ($related as $entity) {
                    if ($entity instanceof ModelInterface && method_exists($entity, 'toArray')) {
                        $ret[$attributeField][] = $entity->toArray($relatedColumns, $useGetter);
                    }
                    elseif (is_array($entity)) {
                        $ret[$attributeField][] = $entity;
                    }
                }
            }
            else {
                $ret[$attributeField] = null;
            }
        }
        
        return $ret;
    }
    
    /**
     * Overriding default phalcon getRelated in order to fix an important issue
     * where the related record is being stored into the "related" property and then
     * passed from the collectRelatedToSave and is mistakenly saved without the user consent
     *
     * @param string $alias
     * @param mixed $arguments
     * Values populated by Phalcon 5.18's native eager loader are returned from
     * PhalconKit's read-only cache. Uncached relationships continue through
     * the models manager so they are never added to Phalcon's dirty relation
     * save pipeline.
     *
     * @return mixed Cached related data or the models manager query result.
     * @throws InvalidArgumentException
     */
    #[\Override]
    public function getRelated(string $alias, $arguments = null)
    {
        $className = get_class($this);
        $manager = $this->getModelsManager();
        $lowerAlias = strtolower($alias);

        if ($this->hasLoadedRelatedAlias($lowerAlias)) {
            return $this->getLoadedRelatedAlias($lowerAlias);
        }
        
        $relation = $manager->getRelationByAlias($className, $lowerAlias);
        if (!$relation) {
            throw new InvalidArgumentException(
                "There is no defined relations for the model '"
                . $className . "' using alias '" . $alias . "'"
            );
        }

        assert($relation instanceof RelationInterface);
        assert($this instanceof ModelInterface);
        
        return $manager->getRelationRecords($relation, $this, $arguments);
    }
    
    /**
     * Returns the instance as an array representation
     *
     * @param array $columns
     * @param bool $useGetter
     * @return array
     */
    public function toArray($columns = null, $useGetter = true): array
    {
        return array_merge(parent::toArray($columns, $useGetter), $this->relatedToArray($columns, $useGetter));
    }
}
