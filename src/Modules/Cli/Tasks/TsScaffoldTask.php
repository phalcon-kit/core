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

namespace PhalconKit\Modules\Cli\Tasks;

use Phalcon\Db\Column;
use Phalcon\Contracts\Db\Column as ColumnContract;
use Phalcon\Mvc\Model\Relation;
use PhalconKit\Exception\RuntimeException;
use PhalconKit\Modules\Cli\Task;
use PhalconKit\Mvc\Model;
use PhalconKit\Support\Helper;
use PhalconKit\Support\Slug;

/**
 * Generates a TypeScript folder of models, interfaces, and services from the database schema.
 *
 * Generated models and services extend `AbstractModel` and `AbstractService`.
 * These two base files belong to the application: they are created when missing
 * and never overwritten, even with `--force`, so shared behavior such as HTTP
 * calls and authentication can be added there.
 */
class TsScaffoldTask extends Task
{
    #[\Override]
    public string $cliDoc = <<<DOC
Usage:
  phalcon-kit cli ts-scaffold <action> [<params>...] [--force] [--table=<table>] [--directory=<directory>] [--namespace=<namespace>]

Actions:
  run                           Generate TypeScript models, interfaces, services, and their base classes
  generate-exports              Add missing exports to the index file of one directory
  get-definitions <name>        Return the TypeScript definitions for one model

Options:
  --force                       Overwrite existing files, including models, services, and index files,
                                but never AbstractModel.ts and AbstractService.ts
  --directory=<directory>       SDK directory to generate into (Default: "./sdk/")
  --table=<table>               Comma separated list of tables to generate
  --namespace=<namespace>       Root namespace of the PHP models to read relations from (Default: "PhalconKit")

Base classes:
  models/AbstractModel.ts and services/AbstractService.ts are created when missing and are yours to edit.
  AbstractService builds endpoint URLs but sends no requests: add your HTTP client and authentication there.
  A table named "abstract" is skipped, because its files would have the same names.
  Delete a base file and run the task again to get a fresh copy.

Requirements:
  The generated code needs the npm packages class-transformer and reflect-metadata,
  and "experimentalDecorators": true in tsconfig.json.


DOC;
    
    public string $path = './sdk/';
    public string $servicesPath = 'services/';
    public string $modelsPath = 'models/';
    public string $abstractsPath = 'abstracts/';
    public string $interfacesPath = 'interfaces/';
    
    public function getDefinitionsAction(string $name): array
    {
        $definitions = [];
        
        $definitions['table'] = $this->getTableName($name);
        $definitions['slug'] = Slug::generate(Helper::uncamelize($name));
        
        // backend model, read for its relationships
        $definitions['backend'] = $this->getModelsNamespace() . '\\' . $definitions['table'];
        
        // model
        $definitions['model']['name'] = $definitions['table'] . 'Model';
        $definitions['model']['file'] = $definitions['model']['name'] . '.ts';
        $definitions['model']['export'] = trim($this->modelsPath, '/') . '.ts';
        $definitions['model']['path'] = $this->modelsPath;
        
        // service
        $definitions['service']['name'] = $definitions['table'] . 'Service';
        $definitions['service']['file'] = $definitions['service']['name'] . '.ts';
        $definitions['service']['export'] = trim($this->servicesPath, '/') . '.ts';
        $definitions['service']['path'] = $this->servicesPath;
        
        // service
        $definitions['interface']['name'] = $definitions['table'] . 'ModelInterface';
        $definitions['interface']['file'] = $definitions['interface']['name'] . '.ts';
        $definitions['interface']['export'] = trim($this->interfacesPath, '/') . '.ts';
        $definitions['interface']['path'] = $this->interfacesPath;
        
        // abstract
        $definitions['abstract']['name'] = $definitions['table'] . 'ModelAbstract';
        $definitions['abstract']['file'] = $definitions['abstract']['name'] . '.ts';
        $definitions['abstract']['export'] = trim($this->abstractsPath, '/') . '.ts';
        $definitions['abstract']['path'] = $this->abstractsPath;
        
        
        return $definitions;
    }
    
    /**
     * Export every TypeScript file of the `--directory` folder from its `index.ts`.
     *
     * Only files that export a symbol with their own name are listed, which leaves
     * out tests, declaration files, and helpers. Exports missing from an existing
     * index are appended, so lines added by the application are kept; `--force`
     * rewrites the file. Interfaces use `export type`, which compilers that
     * transpile files one by one require; the `export` lines that earlier versions
     * wrote for them are corrected.
     *
     * @return array{exports: list<string>, filePath: string, saved: bool} `saved` is
     *     false when the index is already up to date.
     * @throws RuntimeException If a file cannot be read or the index cannot be written.
     */
    public function generateExportsAction(): array
    {
        $directory = $this->getDirectory();
        $filePath = $directory . 'index.ts';
        $force = (bool)($this->dispatcher->getParameter('force') ?? false);
        $original = !$force && file_exists($filePath) ? $this->readFile($filePath) : '';
        $current = $original;
        
        $exports = [];
        $missing = [];
        foreach (glob($directory . '*.ts') ?: [] as $file) {
            $fileName = pathinfo($file, PATHINFO_FILENAME);
            $keyword = $fileName === 'index' ? null : $this->getExportKeyword($fileName, $this->readFile($file));
            if ($keyword === null) {
                continue;
            }
            
            $export = "{$keyword} {{$fileName}} from './{$fileName}'";
            $exports [] = $export;
            if ($keyword === 'export type') {
                $current = str_replace("export {{$fileName}} from './{$fileName}'", $export, $current);
            }
            if (!str_contains($current, "'./{$fileName}'") && !str_contains($current, "\"./{$fileName}\"")) {
                $missing [] = $export;
            }
        }
        
        $lines = trim($current) === '' ? $missing : [rtrim($current), ...$missing];
        
        return [
            'exports' => $exports,
            'filePath' => $filePath,
            'saved' => ($missing !== [] || $current !== $original)
                && $this->saveFile($filePath, implode("\n", $lines), true),
        ];
    }
    
    /**
     * Keyword that exports the symbol named like its file, or null when the file has no such export.
     */
    private function getExportKeyword(string $name, string $source): ?string
    {
        $symbol = preg_quote($name, '/') . '(?![\w$])';
        $declaration = '/^\s*export\s+(?:(?:declare|abstract|async|const)\s+)*'
            . '(class|interface|type|enum|function|const|let|var)\s+' . $symbol . '/m';
        if (preg_match($declaration, $source, $matches) === 1) {
            return in_array($matches[1], ['interface', 'type'], true) ? 'export type' : 'export';
        }

        $list = '/^\s*export\s+(type\s+)?\{[^}]*(?<![\w$.])' . $symbol . '\s*[,}]/m';
        if (preg_match($list, $source, $matches) === 1) {
            return ($matches[1] ?? '') !== '' ? 'export type' : 'export';
        }

        return null;
    }

    /**
     * @throws RuntimeException If the file cannot be read.
     */
    private function readFile(string $file): string
    {
        $content = is_readable($file) ? file_get_contents($file) : false;
        if ($content === false) {
            throw new RuntimeException('Unable to read the TypeScript file: ' . $file);
        }

        return $content;
    }

    /**
     * Folder selected with `--directory`, with a trailing slash; defaults to `$path`.
     */
    private function getDirectory(): string
    {
        $directory = $this->dispatcher->getParameter('directory');
        
        return is_string($directory) && $directory !== '' ? rtrim($directory, '/') . '/' : $this->path;
    }
    
    public function runAction(): array
    {
        $ret = [];
        $this->path = $this->getDirectory();
        
        $exports = [
            'models' => [],
            'services' => [],
            'interfaces' => [],
            'abstracts' => [],
        ];
        
        $force = $this->dispatcher->getParameter('force') ?? false;
        $whitelisted = array_filter(explode(',', $this->dispatcher->getParameter('table') ?? ''));
        
        // Base classes: owned by the application once created, so --force does not apply
        if ($this->saveFile($this->path . $this->modelsPath . 'AbstractModel.ts', $this->createBaseModelOutput())) {
            $ret [] = 'Base model `AbstractModel.ts` created';
        }
        if ($this->saveFile($this->path . $this->servicesPath . 'AbstractService.ts', $this->createBaseServiceOutput())) {
            $ret [] = 'Base service `AbstractService.ts` created';
        }
        
        $tables = $this->db->listTables();
        foreach ($tables as $table) {
            if (!empty($whitelisted) && !in_array($table, $whitelisted)) {
                continue;
            }
            
            $definitions = $this->getDefinitionsAction($table);
            if (strcasecmp($definitions['model']['name'], 'AbstractModel') === 0) {
                $ret [] = 'Table `' . $table . '` skipped: its files would replace the base classes';
                continue;
            }

            $columns = $this->db->describeColumns($table);
            $related = $this->getRelatedMeta($definitions['backend']);
            
            // Save Interface File
            $savePath = $this->path . $this->modelsPath . $this->abstractsPath . $this->interfacesPath . $definitions['interface']['file'];
            if (!file_exists($savePath) || $force) {
                $columns = $this->db->describeColumns($table);
                $this->saveFile($savePath, $this->createInterfaceOutput($definitions, $columns), $force);
                $ret [] = 'Interface `' . $definitions['interface']['file'] . '` created';
            }
            
            // Abstract
            $savePath = $this->path . $this->modelsPath . $this->abstractsPath . $definitions['abstract']['file'];
            if (!file_exists($savePath) || $force) {
                $this->saveFile($savePath, $this->createAbstractOutput($definitions, $columns), $force);
                $ret [] = 'Abstract `' . $definitions['abstract']['file'] . '` created';
            }
            
            // Model
            $savePath = $this->path . $this->modelsPath . $definitions['model']['file'];
            if (!file_exists($savePath) || $force) {
                $this->saveFile($savePath, $this->createModelOutput($definitions, $related), $force);
                $ret [] = 'Model ' . $definitions['model']['file'] . ' created';
            }
            
            // Create Service
            $savePath = $this->path . $this->servicesPath . $definitions['service']['file'];
            if (!file_exists($savePath) || $force) {
                $this->saveFile($savePath, $this->createServiceOutput($definitions), $force);
                $ret [] = 'Service `' . $definitions['service']['file'] . '` created';
            }
            
            $this->appendExport($definitions, $exports);
        }
        
        // interfaces
        $exportDirectory = $this->path . $this->modelsPath . $this->abstractsPath . $this->interfacesPath;
        $this->dispatcher->setParameter('directory', $exportDirectory);
        $this->generateExportsAction();
        $ret [] = 'Interfaces Export `index.ts` created';
        
        // abstracts
        $exportDirectory = $this->path . $this->modelsPath . $this->abstractsPath;
        $this->dispatcher->setParameter('directory', $exportDirectory);
        $this->generateExportsAction();
        $ret [] = 'Abstracts Export `index.ts` created';
        
        // models
        $exportDirectory = $this->path . $this->modelsPath;
        $this->dispatcher->setParameter('directory', $exportDirectory);
        $this->generateExportsAction();
        $ret [] = 'Models Export `index.ts` created';
        
        // services
        $exportDirectory = $this->path . $this->servicesPath;
        $this->dispatcher->setParameter('directory', $exportDirectory);
        $this->generateExportsAction();
        $ret [] = 'Services Export `index.ts` created';
        
        return $ret;
    }
    
    public function appendExport(array $definitions, array &$exports): void
    {
        $exports['models'] [] = "export {{$definitions['model']['name']}} from './{$definitions['model']['name']}'";
        $exports['interfaces'] [] = "export {{$definitions['interface']['name']}} from './{$definitions['interface']['name']}'";
        $exports['services'] [] = "export {{$definitions['service']['name']}} from './{$definitions['service']['name']}'";
        $exports['abstracts'] [] = "export {{$definitions['abstract']['name']}} from './{$definitions['abstract']['name']}'";
    }
    
    /**
     * Creates the base class that every generated model extends.
     */
    public function createBaseModelOutput(): string
    {
        return <<<EOT
/**
 * Base class of every generated model.
 *
 * Created once by `ts-scaffold` and never overwritten: add what your models share here.
 */
export abstract class AbstractModel {
}

EOT;
    }
    
    /**
     * Creates the base class that every generated service extends.
     *
     * It describes the endpoint and builds its URLs. Sending requests is left to
     * the application, which chooses its HTTP client and authentication.
     */
    public function createBaseServiceOutput(): string
    {
        $from = '../' . $this->modelsPath . 'AbstractModel';
        return <<<EOT
import type { AbstractModel } from '{$from}';

/**
 * Base class of every generated service.
 *
 * Created once by `ts-scaffold` and never overwritten: add your HTTP client,
 * authentication, and the requests your services share here.
 */
export abstract class AbstractService {
    /** Root URL of the API, such as `/api` or `https://api.example.com` */
    baseUrl = '/api';

    /** Path of the resource below the root URL */
    abstract modelUrl: string;

    /** Class to create from response data, for example with `plainToInstance()` */
    abstract model: new () => AbstractModel;

    /** Build the URL of an endpoint: `getUrl('find-with')` returns `/api/<modelUrl>/find-with` */
    getUrl(endpoint = ''): string {
        return [this.baseUrl, this.modelUrl, endpoint]
            .map((part, index) => index === 0 ? part.replace(/\/+$/, '') : part.replace(/^\/+|\/+$/g, ''))
            .filter((part, index) => index === 0 || part !== '')
            .join('/');
    }
}

EOT;
    }
    
    public function createInterfaceOutput(array $definitions, array $columns): string
    {
        $propertyItems = str_replace('!: ', ': ', $this->getPropertyItems($columns));
        return <<<EOT
export interface {$definitions['interface']['name']} {
{$propertyItems}
}
EOT;
    }
    
    /**
     * Creates a typescript abstract model output based on the given definitions.
     */
    public function createAbstractOutput(array $definitions, array $columns): string
    {
        $from = './' . $this->interfacesPath . $definitions['interface']['name'];
        $propertyItems = $this->getPropertyItems($columns);
        return <<<EOT
import { AbstractModel } from '../AbstractModel';
import type { {$definitions['interface']['name']} } from '$from';

export class {$definitions['abstract']['name']} extends AbstractModel implements {$definitions['interface']['name']} {
{$propertyItems}
}
EOT;
    }
    
    /**
     * Creates a typescript model output based on the given definitions.
     */
    public function createModelOutput(array $definitions, array $related): string
    {
        $from = './' . $this->abstractsPath . $definitions['abstract']['name'];
        $relatedImportItems = $this->getRelatedImportItems($related);
        $relatedPropertyItems = $this->getRelatedProperties($related);
        $importTypeClassTransformer = !empty($relatedPropertyItems) ?
            "import { Type } from 'class-transformer';" : '';
        return <<<EOT
import 'reflect-metadata';
{$importTypeClassTransformer}
import { {$definitions['abstract']['name']} } from '$from';
{$relatedImportItems}

export class {$definitions['model']['name']} extends {$definitions['abstract']['name']} {
{$relatedPropertyItems}
}
EOT;
    }
    
    public function createServiceOutput(array $definitions): string
    {
        
        $from = '../' . $this->modelsPath . $definitions['model']['name'];
        return <<<EOT
import { AbstractService } from './AbstractService';
import { {$definitions['model']['name']} } from '$from';

export class {$definitions['service']['name']} extends AbstractService {
    modelUrl = '{$definitions['slug']}';
    model = {$definitions['model']['name']};
}
EOT;
    }
    
    public function getRelatedImportItems(array $related): string
    {
        $relatedImportItems = [];
        if (!empty($related['import'])) {
            foreach ($related['import'] as $key => $value) {
                $relatedImportItems [] = 'import { ' . $key . ' } from \'./' . $key . '\';';
            }
        }
        return implode("\n", $relatedImportItems);
    }
    
    /**
     * Returns a formatted string representation of the related default items.
     */
    public function getRelatedDefaultItems(array $related): string
    {
        $relatedMapItems = [];
        if (!empty($related['default'])) {
            foreach ($related['default'] as $key => $value) {
                $relatedMapItems [] = '  ' . $key . ' = ' . $value . ',';
            }
        }
        return implode("\n", $relatedMapItems);
    }
    
    /**
     * Returns a formatted string representation of the related map items.
     */
    public function getRelatedMapItems(array $related): string
    {
        $relatedMapItems = [];
        if (!empty($related['map'])) {
            foreach ($related['map'] as $key => $value) {
                $relatedMapItems [] = '  ' . $key . '!: ' . $value . ';';
            }
        }
        return implode("\n", $relatedMapItems);
    }
    
    /**
     * Returns a formatted string representation of the related map items.
     */
    public function getRelatedProperties(array $related): string
    {
        $relatedMapItems = [];
        if (!empty($related['data'])) {
            foreach ($related['data'] as $key => $value) {
                assert(is_string($value));
                $type = str_replace('[]', '', $value);
                $relatedMapItems [] = '';
                $relatedMapItems [] = '  @Type(() => ' . $type . ')';
                $relatedMapItems [] = '  ' . $key . '!: ' . $value . ';';
            }
        }
        return implode("\n", $relatedMapItems);
    }
    
    /**
     * Returns a formatted string representation of the property items.
     *
     * @param ColumnContract[] $columns An array of column objects.
     * @return string A string representation of the property items.
     */
    public function getPropertyItems(array $columns): string
    {
        $propertyItems = [];
        foreach ($columns as $column) {
            $columnName = $this->getColumnName($column->getName());
            $columnType = $this->getColumnTsType($column);
            $propertyItems[] = "  $columnName!: $columnType;";
        }
        return implode("\n", $propertyItems);
    }
    
    public function getRelatedMeta(string $modelClassName): array
    {
        $related = [
            'import' => [],
            'map' => [],
            'default' => [],
            'data' => [],
        ];
        
        $modelInstance = $this->getModelInstance($modelClassName);
        $modelManager = $modelInstance->getModelsManager();
        $relations = $modelManager->getRelations($modelClassName);
        foreach ($relations as $relation) {
            $relationAlias = $relation->getOption('alias');
            $relationModelName = $this->getModelNameFromClassName($relation->getReferencedModel());
            // do not import itself
            $modelName = basename(str_replace('\\', '/', $modelClassName)) . 'Model';
            if ($relationModelName !== $modelName) {
                // import related model
                $related['import'][$relationModelName] = '';
            }
            // add related map entry
            $related['map'][$relationAlias] = $relationModelName;
            
            if (
                $relation->getType() === Relation::HAS_MANY ||
                $relation->getType() === Relation::HAS_MANY_THROUGH
            ) {
                // set default value to empty array
                $related['default'][$relationAlias] = '[]';
                $related['data'][$relationAlias] = $relationModelName . '[]';
            }
            else {
                $related['data'][$relationAlias] = $relationModelName;
            }
        }
        
        return $related;
    }
    
    public function getColumnTsType(ColumnContract $column): string
    {
        $tsType = 'null';
        
        if ($column->isNumeric()) {
            $tsType = 'number';
        }
        
        switch ($column->getType()) {
            case Column::TYPE_TIMESTAMP:
            case Column::TYPE_BIGINTEGER:
            case Column::TYPE_MEDIUMINTEGER:
            case Column::TYPE_SMALLINTEGER:
            case Column::TYPE_TINYINTEGER:
            case Column::TYPE_INTEGER:
            case Column::TYPE_DECIMAL:
            case Column::TYPE_DOUBLE:
            case Column::TYPE_FLOAT:
            case Column::TYPE_BIT:
                $tsType = 'number';
                break;
            
            case Column::TYPE_ENUM:
            case Column::TYPE_VARCHAR:
            case Column::TYPE_CHAR:
            case Column::TYPE_TEXT:
            case Column::TYPE_TINYTEXT:
            case Column::TYPE_MEDIUMTEXT:
            case Column::TYPE_BLOB:
            case Column::TYPE_TINYBLOB:
            case Column::TYPE_LONGBLOB:
            case Column::TYPE_DATETIME:
            case Column::TYPE_DATE:
            case Column::TYPE_TIME:
            case Column::TYPE_BINARY:
                $tsType = 'string';
                break;
            
            case Column::TYPE_JSON:
            case Column::TYPE_JSONB:
                $tsType = 'object';
                break;
            
            case Column::TYPE_BOOLEAN:
                $tsType = 'boolean';
                break;
            
            default:
                break;
        }
        
        return $tsType;
    }
    
    public function getDefaultValue(ColumnContract $column, string $type): ?string
    {
        $default = null;
        $columnDefault = $column->getDefault();
        switch (getType(strtolower($columnDefault ?? ''))) {
            case 'boolean':
            case 'integer':
            case 'double':
            case 'null':
                $default = $columnDefault;
                break;
            
            case 'string':
                if ($type === 'string') {
                    $default = !empty($columnDefault) ? '"' . addslashes($columnDefault) . '"' : '';
                }
                if ($type === 'number') {
                    $default = !empty($columnDefault) ? $columnDefault : '';
                }
                if ($type === 'array') {
                    $default = '[]';
                }
                if ($type === 'object') {
                    $default = '{}';
                }
                break;
            
            case 'array':
                $default = '[]';
                break;
            
            case 'object':
                $default = '{}';
                break;
            
            default:
                break;
        }
        
        return $default;
    }
    
    public function getColumnName(string $name): string
    {
        return lcfirst(
            Helper::camelize(
                Helper::uncamelize(
                    $name
                )
            )
        );
    }
    
    public function getTableName(string $name): string
    {
        return ucfirst(
            Helper::camelize(
                Helper::uncamelize(
                    $name
                )
            )
        );
    }
    
    /**
     * Namespace of the PHP models whose relationships the generated TypeScript mirrors.
     *
     * Reads `--namespace` (the application's root namespace, such as `App`)
     * and appends `\\Models`; defaults to Core's `PhalconKit\\Models`. A table
     * without a model class in that namespace is generated without relations.
     */
    public function getModelsNamespace(): string
    {
        $namespace = $this->dispatcher->getParameter('namespace');
        $namespace = is_string($namespace) && trim($namespace, '\\ ') !== '' ? trim($namespace, '\\ ') : 'PhalconKit';

        return $namespace . '\\Models';
    }
    
    public function getModelInstance(string $modelClassName): Model
    {
        if (class_exists($modelClassName)) {
            $modelInstance = new $modelClassName();
            assert($modelInstance instanceof Model);
            return $modelInstance;
        }
        return new Model();
    }
    
    public function getModelNameFromClassName(string $className): string
    {
        return ucfirst(
            Helper::camelize(
                Helper::uncamelize(
                    basename(
                        str_replace(
                            '\\',
                            '/',
                            $className
                        )
                    )
                )
            )
        ) . 'Model';
    }
    
    /**
     * Write a file, creating its folder. An existing file is replaced only once
     * the new content is completely written.
     *
     * @return bool False when the file exists and `$force` is false.
     * @throws RuntimeException If the file cannot be written.
     */
    public function saveFile(string $file, string $text, bool $force = false): bool
    {
        if (!$force && file_exists($file)) {
            return false;
        }
        
        $directory = dirname($file);
        
        // Create the directory if it doesn't exist
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        
        // Follow a symbolic link instead of replacing it
        $target = realpath($file) ?: $file;
        $temporary = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $written = file_put_contents($temporary, $text) === strlen($text);
        if ($written && is_file($target)) {
            chmod($temporary, (int)fileperms($target) & 0777);
        }
        if (!$written || !rename($temporary, $target)) {
            if (is_file($temporary)) {
                unlink($temporary);
            }
            throw new RuntimeException('Unable to write the TypeScript file: ' . $file);
        }

        return true;
    }
}
