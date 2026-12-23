<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx;

use PHPUnit\Framework\Attributes\DataProvider;
use yii\db\Expression;
use yii\sphinx\Query;
use yii\sphinx\QueryBuilder;

class QueryBuilderTest extends TestCase
{
    /**
     * @return QueryBuilder query builder instance.
     */
    protected function createQueryBuilder(): QueryBuilder
    {
        return new QueryBuilder($this->getConnection());
    }

    public function testBuildFromString(): void
    {
        $builder = $this->createQueryBuilder();
        $params = [];
        $this->assertSame('FROM `articles`', $builder->buildFrom('articles', $params));
        $this->assertSame('FROM `articles` `a`', $builder->buildFrom('articles AS a', $params));
    }

    /**
     * @return array<mixed> test data.
     */
    public static function dataProviderBuildCondition(): array
    {
        $conditions = [
            [['and', [], ['not', []]], '', []],
            [['in', [], [1]], '', []],
            [['not in', 'id', []], '', []],
            [['in', 'id', [['id' => 1], []]], '`id` IN (:qp0, NULL)', [':qp0' => 1]],
            [['in', ['id', 'name'], [['id' => 1]]], '(`id`, `name`) IN ((:qp0, NULL))', [':qp0' => 1]],
            [['YEAR(created)' => null], 'YEAR(created) IS NULL', []],
            [['between', 'YEAR(created)', 2020, 2022], 'YEAR(created) BETWEEN :qp0 AND :qp1', [':qp0' => 2020, ':qp1' => 2022]],
            [['like', 'name', '50%_off'], '`name` LIKE :qp0', [':qp0' => '%50\%\_off%']],
            [['or like', 'name', ['cat', new Expression(':term', [':term' => 'dog%'])]], '`name` LIKE :qp0 OR `name` LIKE :term', [':qp0' => '%cat%', ':term' => 'dog%']],
            // empty values
            [['like', 'name', []], '0=1', []],
            [['not like', 'name', []], '', []],
            [['or like', 'name', []], '0=1', []],
            [['or not like', 'name', []], '', []],

            // not
            [['not', 'name'], 'NOT (name)', []],

            // and
            [['and', 'id=1', 'id=2'], '(id=1) AND (id=2)', []],
            [['and', 'type=1', ['or', 'id=1', 'id=2']], '(type=1) AND ((id=1) OR (id=2))', []],
            [['and', 'id=1', new Expression('id=:qp0', [':qp0' => 2])], '(id=1) AND (id=:qp0)', [':qp0' => 2]],

            // or
            [['or', 'id=1', 'id=2'], '(id=1) OR (id=2)', []],
            [['or', 'type=1', ['or', 'id=1', 'id=2']], '(type=1) OR ((id=1) OR (id=2))', []],
            [['or', 'type=1', new Expression('id=:qp0', [':qp0' => 1])], '(type=1) OR (id=:qp0)', [':qp0' => 1]],

            // between
            [['between', 'id', 1, 10], '`id` BETWEEN :qp0 AND :qp1', [':qp0' => 1, ':qp1' => 10]],
            [['not between', 'id', 1, 10], '`id` NOT BETWEEN :qp0 AND :qp1', [':qp0' => 1, ':qp1' => 10]],
            [['between', 'date', new Expression('(NOW() - INTERVAL 1 MONTH)'), new Expression('NOW()')], '`date` BETWEEN (NOW() - INTERVAL 1 MONTH) AND NOW()', []],
            [['between', 'date', new Expression('(NOW() - INTERVAL 1 MONTH)'), 123], '`date` BETWEEN (NOW() - INTERVAL 1 MONTH) AND :qp0', [':qp0' => 123]],
            [['not between', 'date', new Expression('(NOW() - INTERVAL 1 MONTH)'), new Expression('NOW()')], '`date` NOT BETWEEN (NOW() - INTERVAL 1 MONTH) AND NOW()', []],
            [['not between', 'date', new Expression('(NOW() - INTERVAL 1 MONTH)'), 123], '`date` NOT BETWEEN (NOW() - INTERVAL 1 MONTH) AND :qp0', [':qp0' => 123]],

            // in
            [['in', 'id', [1, 2, 3]], '`id` IN (:qp0, :qp1, :qp2)', [':qp0' => 1, ':qp1' => 2, ':qp2' => 3]],
            [['not in', 'id', [1, 2, 3]], '`id` NOT IN (:qp0, :qp1, :qp2)', [':qp0' => 1, ':qp1' => 2, ':qp2' => 3]],

            [['in', 'id', 1],   '`id`=:qp0', [':qp0' => 1]],
            [['in', 'id', [1]], '`id`=:qp0', [':qp0' => 1]],
            [['in', 'id', new \ArrayIterator([1])], '`id`=:qp0', [':qp0' => 1]],
            'composite in' => [
                ['in', ['id', 'name'], [['id' => 1, 'name' => 'oy']]],
                '(`id`, `name`) IN ((:qp0, :qp1))',
                [':qp0' => 1, ':qp1' => 'oy'],
            ],

            // in using array objects.
            [['id' => new \ArrayIterator([1, 2])], '`id` IN (:qp0, :qp1)', [':qp0' => 1, ':qp1' => 2]],

            [['in', 'id', new \ArrayIterator([1, 2, 3])], '`id` IN (:qp0, :qp1, :qp2)', [':qp0' => 1, ':qp1' => 2, ':qp2' => 3]],

            'composite in using array objects' => [
                ['in', new \ArrayIterator(['id', 'name']), new \ArrayIterator([
                    ['id' => 1, 'name' => 'oy'],
                    ['id' => 2, 'name' => 'yo'],
                ])],
                '(`id`, `name`) IN ((:qp0, :qp1), (:qp2, :qp3))',
                [':qp0' => 1, ':qp1' => 'oy', ':qp2' => 2, ':qp3' => 'yo'],
            ],

            // simple conditions
            [['=', 'a', 'b'], '`a` = :qp0', [':qp0' => 'b']],
            [['>', 'a', 1], '`a` > :qp0', [':qp0' => 1]],
            [['>=', 'a', 'b'], '`a` >= :qp0', [':qp0' => 'b']],
            [['<', 'a', 2], '`a` < :qp0', [':qp0' => 2]],
            [['<=', 'a', 'b'], '`a` <= :qp0', [':qp0' => 'b']],
            [['<>', 'a', 3], '`a` <> :qp0', [':qp0' => 3]],
            [['!=', 'a', 'b'], '`a` != :qp0', [':qp0' => 'b']],
            [['>=', 'date', new Expression('DATE_SUB(NOW(), INTERVAL 1 MONTH)')], '`date` >= DATE_SUB(NOW(), INTERVAL 1 MONTH)', []],
            [['>=', 'date', new Expression('DATE_SUB(NOW(), INTERVAL :month MONTH)', [':month' => 2])], '`date` >= DATE_SUB(NOW(), INTERVAL :month MONTH)', [':month' => 2]],

            // hash condition
            [['a' => 1, 'b' => 2], '(`a`=:qp0) AND (`b`=:qp1)', [':qp0' => 1, ':qp1' => 2]],
            [['a' => new Expression('CONCAT(col1, col2)'), 'b' => 2], '(`a`=CONCAT(col1, col2)) AND (`b`=:qp0)', [':qp0' => 2]],

            // direct conditions
            ['a = CONCAT(col1, col2)', 'a = CONCAT(col1, col2)', []],
            [new Expression('a = CONCAT(col1, :param1)', ['param1' => 'value1']), 'a = CONCAT(col1, :param1)', ['param1' => 'value1']],

            // Expression with params as operand of 'not'
            [['not', new Expression('any_expression(:a)', [':a' => 1])], 'NOT (any_expression(:a))', [':a' => 1]],
            [new Expression('NOT (any_expression(:a))', [':a' => 1]), 'NOT (any_expression(:a))', [':a' => 1]],
        ];

        return $conditions;
    }

    /**
     * @param array<mixed>|string|Expression $condition
     * @param string $expected
     * @param array<mixed> $expectedParams
     */
    #[DataProvider('dataProviderBuildCondition')]
    public function testBuildCondition(array|string|Expression $condition, string $expected, array $expectedParams): void
    {
        $query = (new Query())->where($condition);
        list($sql, $params) = $this->createQueryBuilder()->build($query);
        $this->assertEquals('SELECT *' . (empty($expected) ? '' : ' WHERE ' . $expected), $sql);
        $this->assertEquals($expectedParams, $params);
    }

    public function testSelectAliasesAndSubqueryBindings(): void
    {
        $inner = (new Query())->select('id')->from(['a' => 'articles'])->where(['author_id' => 7]);
        $query = (new Query())->select(['id as document'], 'DISTINCT')->from(['recent' => $inner]);
        [$sql, $params] = $this->createQueryBuilder()->build($query);
        $this->assertSame('SELECT DISTINCT `id` AS `document` FROM (SELECT `id` FROM `articles` `a` WHERE `author_id`=:qp0) `recent`', $sql);
        $this->assertSame([':qp0' => 7], $params);
        $params = [];
        $this->assertSame('(`id`) IN (SELECT `id` FROM `articles` `a` WHERE `author_id`=:qp0)', $this->createQueryBuilder()->buildCondition([], ['in', 'id', $inner], $params));
        $this->assertSame([':qp0' => 7], $params);
    }

    public function testOrderAndLimitOnRawQuery(): void
    {
        $sql = $this->createQueryBuilder()->buildOrderByAndLimit('SELECT id FROM yii2_test_article_index', ['id' => SORT_ASC], 2, 1);
        $this->assertEquals([2, 3], $this->getConnection()->createCommand($sql)->queryColumn());
    }

    public function testColumnListsAndOptionExpressions(): void
    {
        $builder = $this->createQueryBuilder();
        $this->assertSame('YEAR(created)', $builder->buildColumns('YEAR(created)'));
        $this->assertSame('`id`, `title`', $builder->buildColumns('id, title'));
        $this->assertSame('WEIGHT()', $builder->buildColumns([new Expression('WEIGHT()')]));
        $params = [];
        $this->assertSame('OPTION weights = (10, :qp0)', $builder->buildOption(['weights' => [new Expression('10'), 2]], $params));
        $this->assertSame([':qp0' => 2], $params);
    }

    /** @return array<string,array{array<mixed>,class-string<\Throwable>}> */
    public static function invalidConditions(): array
    {
        return [
            'missing negation' => [['not'], \yii\base\InvalidParamException::class],
            'missing upper bound' => [['between', 'id', 1], \yii\db\Exception::class],
            'missing values' => [['in', 'id'], \yii\db\Exception::class],
            'missing pattern' => [['like', 'title'], \yii\base\InvalidParamException::class],
            'missing operand' => [['>', 'price'], \yii\base\InvalidParamException::class],
            'missing column' => [['in', '', []], \yii\db\Exception::class],
        ];
    }

    /** @param array<mixed> $condition
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('invalidConditions')]
    public function testInvalidConditions(array $condition, string $exception): void
    {
        $this->expectException($exception);
        $this->expectExceptionMessage('Operator');
        $this->createQueryBuilder()->build((new Query())->where($condition));
    }

    public function testUnsupportedExpression(): void
    {
        $this->expectException(\yii\base\NotSupportedException::class);
        $this->createQueryBuilder()->build((new Query())->where(new \yii\db\conditions\SimpleCondition('id', '=', 1)));
    }

    public function testInvalidFacet(): void
    {
        $this->expectException(\yii\base\InvalidConfigException::class);
        $this->createQueryBuilder()->build((new Query())->facets(['author' => 'author_id']));
    }

    public function testImplicitSelectAlias(): void
    {
        $params = [];
        $this->assertSame('SELECT `id` AS `document`', $this->createQueryBuilder()->buildSelect(['id document'], $params));
    }
}
