<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx;

use PHPUnit\Framework\Attributes\Group;
use yii\caching\FileCache;

#[Group('sphinx')]
class SchemaTest extends TestCase
{
    public function testFindIndexNames(): void
    {
        $schema = $this->getConnection()->getSchema();

        $indexes = $schema->getIndexNames();
        $this->assertContains('yii2_test_article_index', $indexes);
        $this->assertContains('yii2_test_item_index', $indexes);
        $this->assertContains('yii2_test_rt_index', $indexes);
    }

    public function testRealTimeFieldProperties(): void
    {
        $index = $this->getConnection()->getIndexSchema('yii2_test_rt_index');
        $this->assertNotNull($index);
        $this->assertTrue($index->columns['title']->isField);
        $this->assertTrue($index->columns['title']->isAttribute);
        $this->assertTrue($index->columns['content']->isField);
        $this->assertFalse($index->columns['content']->isAttribute);
    }

    public function testGetIndexSchemas(): void
    {
        $schema = $this->getConnection()->getSchema();

        $indexes = $schema->getIndexSchemas();
        $this->assertEquals(count($schema->getIndexNames()), count($indexes));
        foreach ($indexes as $index) {
            $this->assertNotEmpty($index->name);
        }
    }

    public function testGetNonExistingIndexSchema(): void
    {
        $this->assertNull($this->getConnection()->getSchema()->getIndexSchema('non_existing_index'));
    }

    public function testSchemaRefresh(): void
    {
        $schema = $this->getConnection()->getSchema();

        $schema->db->enableSchemaCache = true;
        $schema->db->schemaCache = new FileCache();
        $noCacheIndex = $schema->getIndexSchema('yii2_test_rt_index', true);
        $cachedIndex = $schema->getIndexSchema('yii2_test_rt_index', true);
        $this->assertEquals($noCacheIndex, $cachedIndex);
    }

    public function testGetPDOType(): void
    {
        $values = [
            [null, \PDO::PARAM_NULL],
            ['', \PDO::PARAM_STR],
            ['hello', \PDO::PARAM_STR],
            [0, \PDO::PARAM_INT],
            [1, \PDO::PARAM_INT],
            [1337, \PDO::PARAM_INT],
            [true, \PDO::PARAM_BOOL],
            [false, \PDO::PARAM_BOOL],
            [$fp = fopen(__FILE__, 'rb'), \PDO::PARAM_LOB],
        ];

        $schema = $this->getConnection()->getSchema();

        foreach ($values as $value) {
            $this->assertEquals($value[1], $schema->getPdoType($value[0]));
        }
        $this->assertIsResource($fp);
        fclose($fp);
    }

    public function testIndexType(): void
    {
        $schema = $this->getConnection()->getSchema();

        $index = $schema->getIndexSchema('yii2_test_article_index');
        $this->assertNotNull($index);
        $this->assertEquals('local', $index->type);
        $this->assertFalse($index->isRt);

        $index = $schema->getIndexSchema('yii2_test_rt_index');
        $this->assertNotNull($index);
        $this->assertEquals('rt', $index->type);
        $this->assertTrue($index->isRt);
    }

    /**
     * @see https://github.com/yiisoft/yii2-sphinx/issues/45
     */
    public function testGetSchemaPrimaryKey(): void
    {
        $indexSchema = $this->getConnection()->getSchema()->getIndexSchema('yii2_test_item_index');
        $this->assertNotNull($indexSchema);
        $this->assertEquals('id', $indexSchema->primaryKey);

        $indexSchema = $this->getConnection()->getSchema()->getIndexSchema('yii2_test_rt_index');
        $this->assertNotNull($indexSchema);
        $this->assertEquals('id', $indexSchema->primaryKey);

        $indexSchema = $this->getConnection()->getSchema()->getIndexSchema('yii2_test_distributed');
        $this->assertNotNull($indexSchema);
        $this->assertEquals('id', $indexSchema->primaryKey);
    }

    public function testRefreshReloadsNamesAndColumns(): void
    {
        $db = $this->getConnection();
        $db->enableSchemaCache = true;
        $db->schemaCache = new \yii\caching\ArrayCache();
        $db->tablePrefix = 'yii2_test_';
        $schema = $db->getSchema();
        $this->assertSame(7, $schema->quoteValue(7));
        $this->assertSame('{{%rt_index}}', $schema->quoteIndexName('{{%rt_index}}'));
        $index = $schema->getIndexSchema('{{%rt_index}}');
        $this->assertNotNull($index);
        $this->assertSame('yii2_test_rt_index', $index->name);
        $this->assertContains('category', $index->getColumnNames());
        $this->assertTrue($index->isIsRuntime());
        $index->setIsRuntime(false);
        $this->assertFalse($index->isRt);
        $schema->refresh();
        $this->assertContains($index->name, $schema->getIndexNames());
        $fresh = $schema->getIndexSchema('{{%rt_index}}');
        $this->assertNotSame($index, $fresh);
        $this->assertTrue($fresh?->isRt);
    }

    /**
     * Simulate DESCRIBE responses from other Sphinx configurations.
     * @param array<mixed>|\yii\db\Exception $response
     */
    private function describe(array|\yii\db\Exception $response): ?\yii\sphinx\IndexSchema
    {
        $command = $this->createStub(\yii\sphinx\Command::class);
        if ($response instanceof \yii\db\Exception) {
            $command->method('queryAll')->willThrowException($response);
        } else {
            $command->method('queryAll')->willReturn($response);
        }
        $db = $this->createMock(\yii\sphinx\Connection::class);
        $db->expects($this->once())->method('createCommand')->with('DESCRIBE `documents`')->willReturn($command);
        $schema = $this->createPartialMock(\yii\sphinx\Schema::class, ['getIndexTypes']);
        $schema->db = $db;
        $schema->expects($this->once())->method('getIndexTypes')->willReturn(['documents' => 'distributed']);
        return $schema->getIndexSchema('documents');
    }

    public function testRemoteOnlyIndexHasPrimaryKey(): void
    {
        $index = $this->describe([['Type' => 'agent', 'Agent' => 'search:9312:documents']]);
        $this->assertNotNull($index);
        $this->assertSame(['id'], $index->getColumnNames());
        $this->assertSame('id', $index->primaryKey);
        $this->assertTrue($index->columns['id']->isPrimaryKey);
    }

    public function testFieldAndAttributeMetadataInEitherOrder(): void
    {
        $index = $this->describe([
            ['Field' => 'tags', 'Type' => 'field'],
            ['Field' => 'tags', 'Type' => 'uint_set'],
            ['Field' => 'title', 'Type' => 'string'],
            ['Field' => 'title', 'Type' => 'field'],
            ['Field' => 'extra', 'Type' => 'json'],
        ]);
        $this->assertNotNull($index);
        $this->assertTrue($index->columns['tags']->isMva);
        $this->assertTrue($index->columns['tags']->isField);
        $this->assertTrue($index->columns['title']->isField);
        $this->assertTrue($index->columns['title']->isAttribute);
        $this->assertSame('string', $index->columns['extra']->phpType);
    }

    public function testDescribeFailureIsNotAMissingIndex(): void
    {
        $error = new \yii\db\Exception('Connection lost');
        $this->expectExceptionObject($error);
        $this->describe($error);
    }
}
