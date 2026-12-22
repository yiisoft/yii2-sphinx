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
}
