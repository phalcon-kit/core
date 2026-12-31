<?php

/**
 * This file is part of the Phalcon Kit.
 *
 * (c) Phalcon Kit Team
 *
 * For the full copyright and license information, please view the LICENSE.txt
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PhalconKit\Tests\Unit\Modules\Cli\Tasks;

use Phalcon\Db\Column;
use PhalconKit\Bootstrap;
use PhalconKit\Cli\Dispatcher;
use PhalconKit\Exception\RuntimeException;
use PhalconKit\Modules\Cli\Tasks\TsScaffoldTask;
use PhalconKit\Tests\Unit\AbstractUnit;

class TsScaffoldTaskTest extends AbstractUnit
{
    protected string $mode = Bootstrap::MODE_CLI;

    public function testDefinitionsAndOutputsUseStableTypescriptNames(): void
    {
        $task = $this->createTsScaffoldTask();
        $definitions = $task->getDefinitionsAction('legacy_user_accounts');
        $columns = [
            $this->createColumn('id', Column::TYPE_INTEGER),
            $this->createColumn('display_name', Column::TYPE_VARCHAR),
            $this->createColumn('settings', Column::TYPE_JSON),
            $this->createColumn('is_active', Column::TYPE_BOOLEAN),
        ];

        $this->assertSame('LegacyUserAccounts', $definitions['table']);
        $this->assertSame('legacy-user-accounts', $definitions['slug']);
        $this->assertSame('LegacyUserAccountsModel.ts', $definitions['model']['file']);
        $this->assertSame('LegacyUserAccountsService.ts', $definitions['service']['file']);
        $this->assertSame('LegacyUserAccountsModelInterface.ts', $definitions['interface']['file']);
        $this->assertSame('LegacyUserAccountsModelAbstract.ts', $definitions['abstract']['file']);

        $interfaceOutput = $task->createInterfaceOutput($definitions, $columns);
        $this->assertStringContainsString('export interface LegacyUserAccountsModelInterface {', $interfaceOutput);
        $this->assertStringContainsString('  id: number;', $interfaceOutput);
        $this->assertStringContainsString('  displayName: string;', $interfaceOutput);
        $this->assertStringContainsString('  settings: object;', $interfaceOutput);
        $this->assertStringContainsString('  isActive: boolean;', $interfaceOutput);

        $abstractOutput = $task->createAbstractOutput($definitions, $columns);
        $this->assertStringContainsString(
            "import { AbstractModel } from '../AbstractModel';\n",
            $abstractOutput
        );
        $this->assertStringContainsString(
            "import type { LegacyUserAccountsModelInterface } from './interfaces/LegacyUserAccountsModelInterface';\n",
            $abstractOutput
        );
        $this->assertStringContainsString(
            'export class LegacyUserAccountsModelAbstract extends AbstractModel implements LegacyUserAccountsModelInterface',
            $abstractOutput
        );
        $this->assertStringContainsString('  displayName!: string;', $abstractOutput);

        $modelOutput = $task->createModelOutput($definitions, [
            'import' => [
                'OwnerModel' => '',
            ],
            'data' => [
                'Owner' => 'OwnerModel',
                'OwnerList' => 'OwnerModel[]',
            ],
        ]);
        $this->assertStringContainsString("import { Type } from 'class-transformer';", $modelOutput);
        $this->assertStringContainsString(
            "import { LegacyUserAccountsModelAbstract } from './abstracts/LegacyUserAccountsModelAbstract';",
            $modelOutput
        );
        $this->assertStringContainsString("import { OwnerModel } from './OwnerModel';", $modelOutput);
        $this->assertStringContainsString('export class LegacyUserAccountsModel extends LegacyUserAccountsModelAbstract', $modelOutput);
        $this->assertStringContainsString('  @Type(() => OwnerModel)', $modelOutput);
        $this->assertStringContainsString('  Owner!: OwnerModel;', $modelOutput);
        $this->assertStringContainsString('  OwnerList!: OwnerModel[];', $modelOutput);

        $serviceOutput = $task->createServiceOutput($definitions);
        $this->assertStringContainsString('export class LegacyUserAccountsService extends AbstractService', $serviceOutput);
        $this->assertStringContainsString("    modelUrl = 'legacy-user-accounts';", $serviceOutput);
        $this->assertStringContainsString('    model = LegacyUserAccountsModel;', $serviceOutput);
    }

    public function testGenerateExportsWritesIndexFileForTypescriptDirectory(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            $this->assertIsInt(file_put_contents($directory . '/Alpha.ts', 'export class Alpha {}'));
            $this->assertIsInt(file_put_contents($directory . '/Beta.ts', "class Beta {}\nexport { Beta };\n"));
            $task = $this->createTsScaffoldTask([
                'directory' => $directory . '/',
            ]);

            $result = $task->generateExportsAction();

            $expectedExports = [
                "export {Alpha} from './Alpha'",
                "export {Beta} from './Beta'",
            ];
            $this->assertSame($expectedExports, $result['exports']);
            $this->assertSame($directory . '/index.ts', $result['filePath']);
            $this->assertTrue($result['saved']);
            $this->assertSame(implode("\n", $expectedExports), file_get_contents($directory . '/index.ts'));
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testRunWritesIntoTheRequestedDirectory(): void
    {
        $directory = $this->createTemporaryDirectory();
        $this->useTables(['project_notes']);

        try {
            $task = $this->createTsScaffoldTask(['directory' => $directory, 'namespace' => 'App']);
            $task->runAction();

            $this->assertFileExists($directory . '/models/ProjectNotesModel.ts');
            $this->assertFileExists($directory . '/models/abstracts/ProjectNotesModelAbstract.ts');
            $this->assertFileExists($directory . '/models/abstracts/interfaces/ProjectNotesModelInterface.ts');
            $this->assertFileExists($directory . '/services/ProjectNotesService.ts');
            $this->assertFileExists($directory . '/services/index.ts');
            $this->assertFileDoesNotExist('./sdk/models/ProjectNotesModel.ts');
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testGenerateExportsAppendsMissingExportsAndForceRewritesTheIndex(): void
    {
        $directory = $this->createTemporaryDirectory();
        $index = $directory . '/index.ts';

        try {
            $this->assertIsInt(file_put_contents($directory . '/Alpha.ts', 'export class Alpha {}'));
            $this->assertIsInt(file_put_contents($directory . '/Beta.ts', "class Beta {}\nexport { Beta };\n"));
            $this->assertIsInt(file_put_contents($directory . '/BetaInterface.ts', 'export interface BetaInterface {}'));
            $this->assertIsInt(file_put_contents($index, "export * from \"./Alpha\"\nexport * from '../custom'\n"));

            // No trailing slash: the option accepts both forms.
            $task = $this->createTsScaffoldTask(['directory' => $directory]);
            $this->assertTrue($task->generateExportsAction()['saved']);
            $expected = <<<TS
            export * from "./Alpha"
            export * from '../custom'
            export {Beta} from './Beta'
            export type {BetaInterface} from './BetaInterface'
            TS;
            $this->assertStringEqualsFile($index, $expected);

            $this->assertFalse($task->generateExportsAction()['saved']);
            $this->assertStringEqualsFile($index, $expected);

            $task = $this->createTsScaffoldTask(['directory' => $directory, 'force' => true]);
            $this->assertTrue($task->generateExportsAction()['saved']);
            $this->assertStringEqualsFile($index, <<<TS
            export {Alpha} from './Alpha'
            export {Beta} from './Beta'
            export type {BetaInterface} from './BetaInterface'
            TS);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testExportsListOnlyFilesThatExportTheirOwnName(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            foreach ([
                'http.ts' => 'export const client = {};',
                'client.ts' => 'export const client = {};',
                'UserService.ts' => 'export class UserService extends AbstractService {}',
                'UserServiceHelper.ts' => 'export class UserServiceHelperBase {}',
                'UserService.spec.ts' => "import { UserService } from './UserService';",
                'Settings.ts' => 'export type Settings = { theme: string };',
                'types.d.ts' => 'export declare const types: string;',
            ] as $name => $source) {
                $this->assertIsInt(file_put_contents($directory . '/' . $name, $source));
            }

            $this->createTsScaffoldTask(['directory' => $directory])->generateExportsAction();
            $lines = explode("\n", (string)file_get_contents($directory . '/index.ts'));
            sort($lines);

            $this->assertSame([
                "export type {Settings} from './Settings'",
                "export {UserService} from './UserService'",
                "export {client} from './client'",
            ], $lines);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testGenerateExportsCorrectsInterfaceExportsFromEarlierVersions(): void
    {
        $directory = $this->createTemporaryDirectory();
        $index = $directory . '/index.ts';

        try {
            $this->assertIsInt(file_put_contents($directory . '/NoteInterface.ts', 'export interface NoteInterface {}'));
            $this->assertIsInt(file_put_contents($index, "export {NoteInterface} from './NoteInterface'\nexport * from '../custom'"));

            $task = $this->createTsScaffoldTask(['directory' => $directory]);
            $this->assertTrue($task->generateExportsAction()['saved']);
            $this->assertStringEqualsFile(
                $index,
                "export type {NoteInterface} from './NoteInterface'\nexport * from '../custom'"
            );
            $this->assertFalse($task->generateExportsAction()['saved']);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testRunSkipsATableNamedLikeTheBaseClasses(): void
    {
        $directory = $this->createTemporaryDirectory();
        $this->useTables(['abstract', 'project_notes']);

        try {
            $this->createTsScaffoldTask(['directory' => $directory])->runAction();
            $files = [$directory . '/models/AbstractModel.ts', $directory . '/services/AbstractService.ts'];
            foreach ($files as $file) {
                $this->assertIsInt(file_put_contents($file, '// edited'));
            }

            $result = $this->createTsScaffoldTask(['directory' => $directory, 'force' => true])->runAction();

            $this->assertContains('Table `abstract` skipped: its files would replace the base classes', $result);
            foreach ($files as $file) {
                $this->assertStringEqualsFile($file, '// edited');
            }
            $this->assertFileExists($directory . '/models/ProjectNotesModel.ts');
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testFailedWriteKeepsTheExistingFile(): void
    {
        $directory = $this->createTemporaryDirectory();
        $file = $directory . '/index.ts';

        try {
            $this->assertTrue(mkdir($file));
            $this->assertTrue(touch($file . '/kept'));
            set_error_handler(static fn(): bool => true);
            try {
                $this->createTsScaffoldTask()->saveFile($file, 'new', true);
                $this->fail('The failed write must be reported.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString($file, $exception->getMessage());
            } finally {
                restore_error_handler();
            }
            $this->assertFileExists($file . '/kept');
            $this->assertSame([], glob($directory . '/*.tmp'));
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testRunCreatesTheBaseClassesTheGeneratedCodeImports(): void
    {
        $directory = $this->createTemporaryDirectory();
        $this->useTables(['project_notes']);

        try {
            $result = $this->createTsScaffoldTask(['directory' => $directory])->runAction();

            $this->assertContains('Base model `AbstractModel.ts` created', $result);
            $this->assertContains('Base service `AbstractService.ts` created', $result);
            $this->assertStringContainsString(
                'export abstract class AbstractModel {',
                (string)file_get_contents($directory . '/models/AbstractModel.ts')
            );

            $service = (string)file_get_contents($directory . '/services/AbstractService.ts');
            $this->assertStringContainsString("import type { AbstractModel } from '../models/AbstractModel';", $service);
            $this->assertStringContainsString('export abstract class AbstractService {', $service);
            $this->assertStringContainsString("part.replace(/\\/+$/, '')", $service);

            $this->assertStringEqualsFile($directory . '/models/index.ts', <<<TS
            export {AbstractModel} from './AbstractModel'
            export {ProjectNotesModel} from './ProjectNotesModel'
            TS);
            $this->assertStringEqualsFile($directory . '/services/index.ts', <<<TS
            export {AbstractService} from './AbstractService'
            export {ProjectNotesService} from './ProjectNotesService'
            TS);
            $this->assertStringEqualsFile(
                $directory . '/models/abstracts/interfaces/index.ts',
                "export type {ProjectNotesModelInterface} from './ProjectNotesModelInterface'"
            );
            $this->assertRelativeImportsResolve($directory);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testRunNeverOverwritesTheBaseClassesEvenWithForce(): void
    {
        $directory = $this->createTemporaryDirectory();
        $this->useTables(['project_notes']);

        try {
            $this->createTsScaffoldTask(['directory' => $directory])->runAction();
            $edited = [$directory . '/models/AbstractModel.ts', $directory . '/services/AbstractService.ts'];
            $regenerated = $directory . '/services/ProjectNotesService.ts';
            foreach ([...$edited, $regenerated] as $file) {
                $this->assertIsInt(file_put_contents($file, '// edited'));
            }

            $result = $this->createTsScaffoldTask(['directory' => $directory, 'force' => true])->runAction();

            foreach ($edited as $file) {
                $this->assertStringEqualsFile($file, '// edited');
            }
            $this->assertNotContains('Base model `AbstractModel.ts` created', $result);
            $this->assertNotContains('Base service `AbstractService.ts` created', $result);
            $this->assertStringContainsString('extends AbstractService', (string)file_get_contents($regenerated));
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testRunExportsTablesAddedAfterTheFirstRun(): void
    {
        $directory = $this->createTemporaryDirectory();

        try {
            $this->useTables(['project_notes']);
            $this->createTsScaffoldTask(['directory' => $directory])->runAction();
            $this->useTables(['project_notes', 'project_tags']);
            $this->createTsScaffoldTask(['directory' => $directory])->runAction();

            $this->assertStringEqualsFile($directory . '/models/index.ts', <<<TS
            export {AbstractModel} from './AbstractModel'
            export {ProjectNotesModel} from './ProjectNotesModel'
            export {ProjectTagsModel} from './ProjectTagsModel'
            TS);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testModelsNamespaceDefaultsToCoreAndAcceptsTheApplicationNamespace(): void
    {
        $this->assertSame('PhalconKit\\Models', $this->createTsScaffoldTask(['namespace' => null])->getModelsNamespace());
        $task = $this->createTsScaffoldTask(['namespace' => '\\App\\']);
        $this->assertSame('App\\Models', $task->getModelsNamespace());
        $this->assertSame('App\\Models\\ProjectNotes', $task->getDefinitionsAction('project_notes')['backend']);
    }

    public function testSaveFileRespectsForceForTypescriptOutput(): void
    {
        $directory = $this->createTemporaryDirectory();
        $file = $directory . '/models/Output.ts';

        try {
            $task = $this->createTsScaffoldTask();

            $this->assertTrue($task->saveFile($file, 'first'));
            $this->assertFalse($task->saveFile($file, 'second'));
            $this->assertSame('first', file_get_contents($file));
            $this->assertTrue($task->saveFile($file, 'second', true));
            $this->assertSame('second', file_get_contents($file));
        } finally {
            $this->removeDirectory($directory);
        }
    }

    /**
     * Replace the database with one that lists these tables, each with an `id` column.
     */
    private function useTables(array $tables): void
    {
        $this->di?->remove('db');
        $this->di?->set('db', new class ($tables, [$this->createColumn('id', Column::TYPE_INTEGER)]) {
            public function __construct(private readonly array $tables, private readonly array $columns)
            {
            }

            public function listTables(): array
            {
                return $this->tables;
            }

            public function describeColumns(string $table): array
            {
                return $this->columns;
            }
        });
    }

    /**
     * Assert that every relative import or export of the generated files targets a generated file.
     */
    private function assertRelativeImportsResolve(string $directory): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($files as $file) {
            preg_match_all("/ from '(\.[^']+)'/", (string)file_get_contents($file->getPathname()), $matches);
            foreach ($matches[1] as $import) {
                $this->assertFileExists($file->getPath() . '/' . $import . '.ts', $file->getFilename());
            }
        }
    }

    private function createTsScaffoldTask(array $params = []): TsScaffoldTask
    {
        $dispatcher = new Dispatcher();
        $dispatcher->setParameters(array_merge([
            'directory' => './sdk/',
            'force' => false,
            'table' => '',
        ], $params));
        // getShared() caches the first dispatcher; drop it so each task reads its own parameters.
        $this->di?->remove('dispatcher');
        $this->di?->set('dispatcher', $dispatcher);

        $task = new TsScaffoldTask();
        $task->setDI($this->di);

        return $task;
    }

    private function createColumn(string $name, int $type): Column
    {
        return new Column($name, [
            'type' => $type,
            'notNull' => true,
        ]);
    }

    private function createTemporaryDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/phalconkit-ts-scaffold-' . bin2hex(random_bytes(8));

        $this->assertTrue(mkdir($directory, 0755, true));

        return $directory;
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
                continue;
            }

            unlink($item->getPathname());
        }

        rmdir($directory);
    }
}
