<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx;

use PHPUnit\Framework\Attributes\Group;
use yiiunit\extensions\sphinx\data\ar\ActiveRecord;
use yiiunit\extensions\sphinx\data\ar\ActiveRecordDb;
use yiiunit\extensions\sphinx\data\ar\ArticleIndex;
use yiiunit\extensions\sphinx\data\ar\ArticleDb;

#[Group('sphinx')]
class ActiveRelationTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        ActiveRecord::$db = $this->getConnection();
        ActiveRecordDb::$db = $this->getDbConnection();
    }

    // Tests :

    public function testFindLazy(): void
    {
        $article = ArticleDb::findOne(['id' => 2]);
        $this->assertNotNull($article);
        $this->assertFalse($article->isRelationPopulated('index'));
        $index = $article->index;
        $this->assertTrue($article->isRelationPopulated('index'));
        $this->assertInstanceOf(ArticleIndex::class, $index);
        $this->assertEquals(1, count($article->relatedRecords));
        $this->assertEquals($article->id, $index->id);
    }

    public function testFindEager(): void
    {
        $articles = ArticleDb::find()->with('index')->all();
        $this->assertEquals(1002, count($articles));
        $this->assertTrue($articles[0]->isRelationPopulated('index'));
        $this->assertTrue($articles[1]->isRelationPopulated('index'));
        $this->assertInstanceOf(ArticleIndex::class, $articles[0]->index);
        $this->assertInstanceOf(ArticleIndex::class, $articles[1]->index);
    }

    /**
     * @see https://github.com/yiisoft/yii2/issues/4018
     */
    public function testFindCompositeLink(): void
    {
        $articles = ArticleIndex::find()->with('sourceCompositeLink')->all();
        $this->assertContainsOnlyInstancesOf(ArticleIndex::class, $articles);
        $this->assertEquals(20, count($articles));
        $this->assertTrue($articles[0]->isRelationPopulated('sourceCompositeLink'));
        $this->assertNotEmpty($articles[0]->sourceCompositeLink);
        $this->assertTrue($articles[1]->isRelationPopulated('sourceCompositeLink'));
        $this->assertNotEmpty($articles[1]->sourceCompositeLink);
    }

    public function testRelatedArticlesViaSource(): void
    {
        $article = ArticleIndex::findOne(2);
        $this->assertInstanceOf(ArticleIndex::class, $article);
        $related = ArticleIndex::find();
        $related->primaryModel = $article;
        $related->link = ['author_id' => 'author_id'];
        $related->via('source');
        $rows = $related->all();
        $this->assertTrue($article->isRelationPopulated('source'));
        $this->assertContains(2, array_column($rows, 'id'));
        $this->assertEquals([2], array_values(array_unique(array_column($rows, 'author_id'))));
    }

    public function testArticlesViaTags(): void
    {
        $article = ArticleIndex::findOne(2);
        $this->assertInstanceOf(ArticleIndex::class, $article);
        $related = ArticleIndex::find();
        $related->primaryModel = $article;
        $related->link = ['tag' => 'id'];
        $related->via('tags');
        $this->assertEqualsCanonicalizing([1, 2], $related->select('id')->column());
        $this->assertTrue($article->isRelationPopulated('tags'));
        $this->assertCount(2, $article->tags);
    }

    public function testArticlesViaJunctionIndex(): void
    {
        $article = ArticleIndex::findOne(2);
        $this->assertInstanceOf(ArticleIndex::class, $article);
        $junction = ArticleIndex::find();
        $junction->link = ['id' => 'id'];
        $junction->select('author_id');
        $related = ArticleIndex::find();
        $related->primaryModel = $article;
        $related->link = ['author_id' => 'author_id'];
        $related->via = $junction;
        $this->assertEquals([2], array_values(array_unique($related->select('author_id')->column())));
    }
}
