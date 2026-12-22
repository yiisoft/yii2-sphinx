<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx;

use yiiunit\extensions\sphinx\data\ar\ActiveRecord;
use yiiunit\extensions\sphinx\data\ar\RtIndex;
use yiiunit\extensions\sphinx\data\fixture\MySphinxTestCase;
use yiiunit\extensions\sphinx\data\fixture\RtIndexFixture;

class ActiveFixtureTest extends TestCase
{
    #[\Override]
    public function setUp(): void
    {
        parent::setUp();
        $this->assertNotNull(\Yii::$app);
        \Yii::$app->set('sphinx', $this->getConnection());
        ActiveRecord::$db = $this->getConnection();
    }

    public function testGetData(): void
    {
        $test = new MySphinxTestCase($this->name());
        $test->setUp();
        $fixture = $test->getFixture('runtimeIndex');
        $this->assertInstanceOf(RtIndexFixture::class, $fixture);
        $this->assertEquals(2, count($fixture));
        $this->assertEquals(1, $fixture['row1']['id']);
        $this->assertEquals('title1', $fixture['row1']['title']);
        $this->assertEquals(2, $fixture['row2']['id']);
        $this->assertEquals('title2', $fixture['row2']['title']);
        $test->tearDown();
    }

    public function testGetModel(): void
    {
        $test = new MySphinxTestCase($this->name());
        $test->setUp();
        $fixture = $test->getFixture('runtimeIndex');
        $this->assertInstanceOf(RtIndexFixture::class, $fixture);
        foreach (['row1' => 1, 'row2' => 2] as $alias => $id) {
            /** @var \yii\db\BaseActiveRecord|null $model */
            $model = $fixture->getModel($alias);
            $this->assertInstanceOf(RtIndex::class, $model);
            $this->assertEquals($id, $model->id);
            $this->assertEquals($id, $model->type_id);
        }
        $test->tearDown();
    }
}
