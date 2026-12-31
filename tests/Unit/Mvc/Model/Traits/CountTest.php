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

namespace PhalconKit\Tests\Unit\Mvc\Model\Traits;

use Phalcon\Contracts\Db\Adapter\Adapter;
use Phalcon\Db\ResultInterface;
use Phalcon\Mvc\Model\Query;
use Phalcon\Mvc\Model\Query\BuilderInterface;
use PhalconKit\Exception\RuntimeException;
use PhalconKit\Mvc\Model\ManagerInterface;
use PhalconKit\Mvc\Model\Traits\Count;
use PhalconKit\Tests\Unit\AbstractUnit;

class CountTest extends AbstractUnit
{
    public function testSubCountReturnsTheDatabaseTotal(): void
    {
        $result = $this->createStub(ResultInterface::class);
        $result->method('fetch')->willReturn(['total_count' => '3']);

        $this->assertSame(3, $this->subCount($result));
    }

    public function testSubCountReportsMissingDatabaseResult(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The database returned no result for the count query.');

        $this->subCount(false);
    }

    private function subCount(ResultInterface|bool $result): int
    {
        $query = $this->createStub(Query::class);
        $query->method('getSQL')->willReturn(['sql' => 'SELECT 1', 'bind' => [], 'bindTypes' => []]);
        $builder = $this->createStub(BuilderInterface::class);
        $builder->method('from')->willReturnSelf();
        $builder->method('getQuery')->willReturn($query);
        $manager = $this->createStub(ManagerInterface::class);
        $manager->method('createBuilder')->willReturn($builder);
        $db = $this->createStub(Adapter::class);
        $db->method('query')->willReturn($result);

        $this->di->setShared('modelsManager', $manager);
        $this->di->setShared('db', $db);

        $model = new class {
            use Count;
        };

        return $model::subCount([]);
    }
}
