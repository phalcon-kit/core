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

namespace PhalconKit\Tests\Unit\Support;

use Phalcon\Db\Adapter\Pdo\Mysql;
use Phalcon\Di\Di;
use Phalcon\Mvc\Model\MetaData\Memory;
use PhalconKit\Bootstrap\Config;
use PhalconKit\Exception\InvalidArgumentException;
use PhalconKit\Support\Helper;
use PhalconKit\Support\HelperFactory;
use PhalconKit\Tests\Unit\Mvc\Model\Fixtures\RelationshipGraphProject;
use PhalconKit\Tests\Unit\Mvc\Model\Fixtures\RelationshipSecurityChild;
use PhalconKit\Tests\Unit\Support\Fixtures\CompositeUniqueRecord;
use PhalconKit\Tests\Unit\Support\Fixtures\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Phalcon 5.24/5.25 save rollback and combined-field validation against a real database. */
final class Phalcon525ModelCompatibilityDatabaseTest extends DatabaseTestCase
{
    private ?Mysql $connection = null;
    private ?\Phalcon\Di\DiInterface $previousDi = null;
    private ?\Phalcon\Support\HelperFactory $previousHelperFactory = null;
    private string $database = '';

    #[\Override]
    protected function setUp(): void
    {
        $this->connection = $this->connectTestDatabase();
        $this->previousDi = Di::getDefault();
        $this->previousHelperFactory = Helper::$helperFactory;
        $this->database = 'phalconkit_p525_' . bin2hex(random_bytes(8));
        $this->connection->execute('CREATE DATABASE `' . $this->database . '`');
        $this->connection->execute('USE `' . $this->database . '`');
        $this->connection->execute('CREATE TABLE graph_projects (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255) NOT NULL) ENGINE=InnoDB');
        $this->connection->execute("INSERT INTO graph_projects VALUES (1, 'Garden')");
        $this->connection->execute('CREATE TABLE composite_unique (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(50) NULL, deleted INT NULL, UNIQUE KEY email_deleted (email, deleted)) ENGINE=InnoDB');
        $this->connection->execute("INSERT INTO composite_unique (email, deleted) VALUES ('a@example.com', 0), ('a@example.com', NULL), ('', 1)");

        $di = new \PhalconKit\Di\Di();
        Di::setDefault($di);
        Helper::$helperFactory = null;
        $di->setShared('config', new Config());
        $di->setShared('helper', new HelperFactory());
        $di->setShared('filter', (new \Phalcon\Filter\FilterFactory())->newInstance());
        $di->setShared('db', $this->connection);
        $di->setShared('modelsManager', new \PhalconKit\Mvc\Model\Manager());
        $di->setShared('modelsMetadata', new Memory());
    }

    #[\Override]
    protected function tearDown(): void
    {
        if ($this->connection === null) {
            return;
        }
        while ($this->connection->isUnderTransaction()) {
            $this->connection->rollback(false);
        }
        $this->connection->execute('DROP DATABASE `' . $this->database . '`');
        $this->connection->close();
        Helper::$helperFactory = $this->previousHelperFactory;
        Di::reset();
        if ($this->previousDi !== null) {
            Di::setDefault($this->previousDi);
        }
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function rejectedRelatedValues(): iterable
    {
        yield 'scalar instead of related records' => ['tasks', 'not a record'];
        yield 'array for an undefined relation' => ['undefinedrelation', [['label' => 'Water plants']]];
    }

    /**
     * Since Phalcon 5.24 the native save rolls back its own transaction when an
     * exception leaves it. A second rollback here would undo the caller's work.
     */
    #[DataProvider('rejectedRelatedValues')]
    public function testRejectedRelatedValueKeepsTheCallersTransaction(string $alias, mixed $value): void
    {
        $this->connection->begin();
        $this->connection->execute("INSERT INTO graph_projects VALUES (2, 'Written by the caller')");

        $project = RelationshipGraphProject::findFirst(1);
        self::assertInstanceOf(RelationshipGraphProject::class, $project);
        $project->setDirtyRelatedAlias($alias, $value);

        try {
            $project->save();
            self::fail('Expected the related value to be rejected.');
        } catch (InvalidArgumentException) {
        }

        self::assertSame(1, $this->connection->getTransactionLevel());
        self::assertTrue($this->connection->isUnderTransaction());
        $this->connection->commit();
        self::assertSame(2, RelationshipGraphProject::count());
    }

    public function testRejectedParentKeepsTheCallersTransaction(): void
    {
        $this->connection->begin();
        $this->connection->execute("INSERT INTO graph_projects VALUES (2, 'Written by the caller')");

        $child = new RelationshipSecurityChild();
        $child->setDirtyRelatedAlias('owner', 'not a record');

        try {
            $child->save();
            self::fail('Expected the parent value to be rejected.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('Instance of `string`', $exception->getMessage());
        }

        self::assertSame(1, $this->connection->getTransactionLevel());
        $this->connection->commit();
        self::assertSame(2, RelationshipGraphProject::count());
    }

    #[DataProvider('rejectedRelatedValues')]
    public function testRejectedRelatedValueLeavesNoOpenTransaction(string $alias, mixed $value): void
    {
        $project = RelationshipGraphProject::findFirst(1);
        self::assertInstanceOf(RelationshipGraphProject::class, $project);
        $project->name = 'Renamed garden';
        $project->setDirtyRelatedAlias($alias, $value);

        try {
            $project->save();
            self::fail('Expected the related value to be rejected.');
        } catch (InvalidArgumentException) {
        }

        self::assertFalse($this->connection->isUnderTransaction());
        self::assertSame(0, $this->connection->getTransactionLevel());
        self::assertSame('Garden', RelationshipGraphProject::findFirst(1)->name);
    }

    /** @return iterable<string, array{mixed, mixed, bool}> */
    public static function compositeKeys(): iterable
    {
        yield 'integer zero is compared' => ['a@example.com', 0, false];
        yield 'string zero is compared' => ['a@example.com', '0', false];
        yield 'empty string is compared' => ['', 1, false];
        yield 'free combination passes' => ['a@example.com', 1, true];
        yield 'other email passes with zero' => ['b@example.com', 0, true];
        yield 'null never conflicts, as in the unique index' => ['a@example.com', null, true];
    }

    #[DataProvider('compositeKeys')]
    public function testCompositeUniquenessMatchesTheUniqueIndex(mixed $email, mixed $deleted, bool $valid): void
    {
        $record = new CompositeUniqueRecord();
        $record->email = $email;
        $record->deleted = $deleted;

        self::assertSame($valid, $record->validation());
    }
}
