<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx;

use PHPUnit\Framework\Attributes\Group;
use yiiunit\extensions\sphinx\data\ar\ArticleIndex;
use yiiunit\extensions\sphinx\data\ar\ActiveRecord;

#[Group('sphinx')]
class ActiveQueryTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        ActiveRecord::$db = $this->getConnection();
    }

    // Tests :

    public function testFacet(): void
    {
        $results = ArticleIndex::find()
            ->match('about')
            ->facets([
                'author_id'
            ])
            ->search();
        $this->assertNotEmpty($results['hits'], 'Unable to query with facet');
        $this->assertNotEmpty($results['facets']['author_id'], 'Unable to fill up facet');
        $this->assertTrue($results['hits'][0] instanceof ArticleIndex, 'Unable to populate results as AR object');
    }

    public function testIndexBy(): void
    {
        $results = ArticleIndex::find()->indexBy('id')->all();
        $result = reset($results);
        $this->assertInstanceOf(ArticleIndex::class, $result);
        $this->assertTrue($result->id == key($results), 'Unable to index results by column');
    }
}
