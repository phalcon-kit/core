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

namespace PhalconKit\Mvc\Model\EagerLoading;

use Phalcon\Di\Di;
use Phalcon\Mvc\Model\Relation;
use Phalcon\Mvc\Model\Resultset\Complex;
use Phalcon\Mvc\Model\Resultset\Simple;
use Phalcon\Mvc\Model\ResultsetInterface;
use Phalcon\Mvc\Model\Row;
use Phalcon\Mvc\ModelInterface;
use PhalconKit\Exception\InvalidArgumentException;
use PhalconKit\Exception\RuntimeException;

final class Loader
{
    public ?array $subject;
    
    public string $className;
    
    public array $eagerLoads;
    
    public bool $singleModel;
    
    public array $options = [];
    
    private const string E_INVALID_SUBJECT = 'Expected value of `subject` to be either a ModelInterface object, a traversable ResultsetInterface object, or an array of ModelInterface objects.';
    private const string E_INVALID_CLASSNAME = 'Expected value of `className` to be either an existing class name.';
    
    /**
     * Constructs a new instance of the class.
     *
     * @param mixed $from The data source from which to load the data. Can be an instance of ModelInterface,
     *                    a traversable ResultsetInterface, array, null, or boolean.
     * @param array ...$arguments Optional arguments for eager loading. Each argument should be an array
     *                            specifying the relationships to eager load.
     *
     * @throws InvalidArgumentException If the supplied data source is invalid.
     */
    public function __construct(mixed $from, array ...$arguments)
    {
        $error = false;
        $className = null;
        $allowEmptySubject = false;
        $this->singleModel = false;
        
        // Handle Model Interface
        if ($from instanceof ModelInterface) {
            $className = get_class($from);
            $from = [$from];
            $this->singleModel = true;
        }
        
        // Handle Simple Resultset
        elseif ($from instanceof Simple) {
            [
                'subject' => $from,
                'className' => $className,
                'allowEmptySubject' => $allowEmptySubject,
            ] = self::normalizeModelSubject($from);
        }
        
        // Handle Complex Resultset
        elseif ($from instanceof Complex) {
            // we will consider the first model to be the main model
            $tmp = [];
            foreach ($from as $row) {
                assert($row instanceof Row);
                $array = $row->toArray();
                $firstModel = reset($array);
                $tmp [] = $firstModel;
            }
            [
                'subject' => $from,
                'className' => $className,
                'allowEmptySubject' => $allowEmptySubject,
            ] = self::normalizeModelSubject($tmp);
        }

        // Handle other traversable ResultsetInterface implementations
        elseif ($from instanceof ResultsetInterface) {
            if (!$from instanceof \Traversable) {
                $error = true;
            }
            else {
                [
                    'subject' => $from,
                    'className' => $className,
                    'allowEmptySubject' => $allowEmptySubject,
                ] = self::normalizeModelSubject($from);
            }
        }
        
        // Handle array
        elseif (is_array($from)) {
            [
                'subject' => $from,
                'className' => $className,
                'allowEmptySubject' => $allowEmptySubject,
            ] = self::normalizeModelSubject($from);
        }
        
        // Handle null or empty
        elseif (is_null($from) || is_bool($from)) {
            $from = null;
        }
        
        // error
        else {
            $error = true;
        }
        
        if ($error) {
            throw new InvalidArgumentException(self::E_INVALID_SUBJECT);
        }
        if (!$allowEmptySubject && (!isset($className) || !class_exists($className))) {
            throw new InvalidArgumentException(self::E_INVALID_CLASSNAME);
        }
        
        $this->subject = $from;
        $this->className = $className ?? '';
        $this->eagerLoads = ($from === null || empty($arguments)) ? [] : self::parseArguments($arguments);
    }

    /**
     * Normalize model collections accepted by the eager-loading loader.
     *
     * Phalcon's concrete resultsets, custom traversable resultsets, and plain
     * arrays all eventually become a list of root models. Keeping that
     * validation in one place prevents different entry points from accepting
     * different shapes: every non-empty element must implement
     * `ModelInterface`, and every model must be the same concrete class so the
     * loader can safely resolve one root relationship graph.
     *
     * Null and otherwise empty values are discarded for compatibility with the
     * historical array path, where sparse controller/model collections were
     * often normalized through PHP's default `array_filter()` behavior.
     *
     * @param iterable<mixed, mixed> $records Raw records from an array or an
     *     iterable Phalcon resultset.
     *
     * @return array{
     *     subject: list<ModelInterface>|null,
     *     className: class-string<ModelInterface>|null,
     *     allowEmptySubject: bool
     * }
     *
     * @throws InvalidArgumentException When any non-empty record is not a
     *     Phalcon model, or when the collection mixes more than one model class.
     */
    private static function normalizeModelSubject(iterable $records): array
    {
        $subject = [];
        foreach ($records as $record) {
            if (empty($record)) {
                continue;
            }

            $subject[] = $record;
        }

        if ($subject === []) {
            return [
                'subject' => null,
                'className' => null,
                'allowEmptySubject' => true,
            ];
        }

        $className = null;
        foreach ($subject as $record) {
            if (!$record instanceof ModelInterface) {
                throw new InvalidArgumentException(self::E_INVALID_SUBJECT);
            }

            $recordClassName = get_class($record);
            if ($className === null) {
                /** @var class-string<ModelInterface> $recordClassName */
                $className = $recordClassName;
                continue;
            }

            if ($className !== $recordClassName) {
                throw new InvalidArgumentException(self::E_INVALID_SUBJECT);
            }
        }

        return [
            'subject' => $subject,
            'className' => $className,
            'allowEmptySubject' => false,
        ];
    }
    
    /**
     * Sets the options for the current object instance.
     *
     * @param array $options An array of options for the current object.
     * @return $this The current object instance after setting the options.
     */
    public function setOptions(array $options = []): self
    {
        $this->options = $options;
        return $this;
    }
    
    /**
     * Sets the subject of the object.
     *
     * @param array|null $subject The subject data array or null to clear the subject.
     *
     * @return $this The current object instance with the subject set.
     */
    public function setSubject(?array $subject): self
    {
        $this->subject = $subject;
        return $this;
    }
    
    /**
     * Gets the subject
     *
     * @return ModelInterface[]|null The subject, or null if it has not been set.
     */
    public function getSubject(): ?array
    {
        return $this->subject;
    }
    
    /**
     * Retrieves the first element from the subject array and returns it.
     *
     * @return ModelInterface|null The first element from the subject array, or null if the array is empty.
     */
    public function getFirstSubject(): ?ModelInterface
    {
        return $this->subject[0] ?? null;
    }
    
    /**
     * Creates an instance of the current object from various input types and returns it.
     *
     * @param mixed $subject The input object or array to create the instance from.
     * @param mixed ...$arguments Additional arguments that can be passed to the creation process.
     * 
     * @return array|ModelInterface|null The current object instance created from the input.
     */
    public static function from(mixed $subject, mixed ...$arguments): array|ModelInterface|null
    {
        if ($subject instanceof ModelInterface) {
            return self::fromModel($subject, ...$arguments);
        }
        
        else if ($subject instanceof ResultsetInterface) {
            return self::fromResultset($subject, ...$arguments);
        }
        
        else if (is_array($subject)) {
            return self::fromArray($subject, ...$arguments);
        }
        
        throw new InvalidArgumentException(Loader::E_INVALID_SUBJECT);
    }
    
    /**
     * Create and get from a Model
     *
     * @param ModelInterface $subject
     * @param mixed ...$arguments
     * @return ?ModelInterface
     */
    public static function fromModel(ModelInterface $subject, mixed ...$arguments): ?ModelInterface
    {
        return (new self($subject, ...$arguments))->execute()->getFirstSubject();
    }
    
    /**
     * Create and get from an array
     *
     * @param array<array-key, ModelInterface|null> $subject
     * @param mixed ...$arguments
     * @return array
     */
    public static function fromArray(array $subject, mixed ...$arguments): array
    {
        return (new self($subject, ...$arguments))->execute()->getSubject() ?? [];
    }
    
    /**
     * Create and get from a Model without soft deleted records
     *
     * @param ModelInterface $subject
     * @param mixed ...$arguments
     * @return ?ModelInterface
     */
    public static function fromModelWithoutSoftDelete(ModelInterface $subject, mixed ...$arguments): ?ModelInterface
    {
        $options = ['softDelete' => 'softDelete'];
        $obj = new self($subject, ...$arguments);
        return $obj->setOptions($options)->execute()->getFirstSubject();
    }
    
    /**
     * Create and get from an array without soft deleted records
     *
     * @param ModelInterface[] $subject
     * @param mixed ...$arguments
     * @return array
     */
    public static function fromArrayWithoutSoftDelete(array $subject, mixed ...$arguments): array
    {
        $options = ['softDelete' => 'softDelete'];
        $obj = new self($subject, ...$arguments);
        return $obj->setOptions($options)->execute()->getSubject() ?? [];
    }
    
    /**
     * Create and get from a Resultset
     *
     * @param ResultsetInterface $subject
     * @param mixed ...$arguments
     * @return array
     */
    public static function fromResultset(ResultsetInterface $subject, mixed ...$arguments): array
    {
        return (new self($subject, ...$arguments))->execute()->getSubject() ?? [];
    }
    
    /**
     * Parse the relation paths to eager-load from the loader arguments.
     *
     * Each argument is a relation path string (`'Robots.Parts'`) or an array
     * of them. An array may list paths as values, or map a path to a callable
     * that constrains that relation's query builder. Every argument adds its
     * relations; a later entry for the same path replaces the earlier one.
     *
     * @param array<array-key, mixed> $arguments Relation paths or arrays of them.
     * @return array<string, callable|null> Relation path => constraint.
     * @throws InvalidArgumentException When no argument is given.
     */
    private static function parseArguments(array $arguments): array
    {
        if (empty($arguments)) {
            throw new InvalidArgumentException('Arguments can not be empty');
        }
        
        $relations = [];
        foreach ($arguments as $argument) {
            if (is_string($argument)) {
                $relations[$argument] = null;
                continue;
            }
            if (!is_array($argument)) {
                continue;
            }
            foreach ($argument as $relationAlias => $queryConstraints) {
                if (is_string($relationAlias)) {
                    $relations[$relationAlias] = is_callable($queryConstraints) ? $queryConstraints : null;
                }
                elseif (is_string($queryConstraints)) {
                    $relations[$queryConstraints] = null;
                }
            }
        }
        
        return $relations;
    }
    
    /**
     * Adds an eager load for a given relation alias and optional constraints and returns an instance of the current object.
     *
     * @param string $relationAlias The alias of the relation to be eagerly loaded.
     * @param callable|null $constraints Optional. The callback function that applies constraints on the eager loaded relation. Default is null.
     * 
     * @return $this The current object instance after adding the eager load.
     */
    public function addEagerLoad(string $relationAlias, ?callable $constraints = null): self
    {
        $this->eagerLoads[$relationAlias] = $constraints;
        return $this;
    }
    
    /**
     * Resolves the relations
     *
     * @return EagerLoad[]
     * @throws RuntimeException
     */
    private function buildTree(): array
    {
        uksort($this->eagerLoads, 'strcmp');
        
        $di = Di::getDefault() ?? throw new RuntimeException('Eager loading requires a default DI container.');
        $mM = $di->getShared('modelsManager');
        
        $eagerLoads = $resolvedRelations = [];
        
        foreach ($this->eagerLoads as $relationAliases => $queryConstraints) {
            $nestingLevel = 0;
            $relationAliases = explode('.', $relationAliases);
            $nestingLevels = count($relationAliases);
            
            do {
                do {
                    $alias = $relationAliases[$nestingLevel];
                    $name = implode('.', array_slice($relationAliases, 0, $nestingLevel + 1));
                    if (isset($eagerLoads[$name])) {
                        $nestingLevel++;
                    }
                }
                while (isset($eagerLoads[$name]));
                
                if ($nestingLevel === 0) {
                    $parentClassName = $this->className;
                    $parentName = null;
                }
                else {
                    $parentName = implode('.', array_slice($relationAliases, 0, $nestingLevel));
                    $parentClassName = $resolvedRelations[$parentName]->getReferencedModel();
                    
                    if ($parentClassName[0] === '\\') {
                        $parentClassName = ltrim($parentClassName, '\\');
                    }
                }
                
                if (!isset($resolvedRelations[$name])) {
                    $mM->load($parentClassName);
                    $relation = $mM->getRelationByAlias($parentClassName, $alias);
                    
                    if (!$relation instanceof Relation) {
                        throw new RuntimeException(sprintf(
                            'There is no defined relation for the model `%s` using alias `%s`',
                            $parentClassName,
                            $alias
                        ));
                    }
                    
                    $resolvedRelations[$name] = $relation;
                }
                else {
                    $relation = $resolvedRelations[$name];
                }
                
                $relType = $relation->getType();
                
                if ($relType !== Relation::BELONGS_TO &&
                    $relType !== Relation::HAS_ONE &&
                    $relType !== Relation::HAS_MANY &&
                    $relType !== Relation::HAS_MANY_THROUGH
                ) {
                    throw new RuntimeException(sprintf('Unknown relation type `%s`', $relType));
                }
                
                $parent = $parentName !== null ? $eagerLoads[$parentName] : $this;
                $constraints = $nestingLevel + 1 === $nestingLevels ? $queryConstraints : null;
                
                $eagerLoads[$name] = new EagerLoad($relation, $constraints, $parent);
            }
            while (++$nestingLevel < $nestingLevels);
        }
        
        return $eagerLoads;
    }
    
    /**
     * Execute the eager loading of related models.
     *
     * This method iterates through the result of the buildTree method and loads the related models
     * using the load method of each eager load instance.
     *
     * @return self The instance of the class executing the method.
     */
    public function execute(): self
    {
        foreach ($this->buildTree() as $eagerLoad) {
            // Loader options are intentionally not threaded through yet because
            // soft-delete visibility and relation constraints need a public
            // eager-loading option contract.
            $eagerLoad->load();
        }
        
        return $this;
    }
    
    /**
     * Loads the data from a data source and returns an instance of the current object.
     *
     * @return self The current object instance after loading the data.
     */
    public function load(): self
    {
        return $this->execute();
    }
}
