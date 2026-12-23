<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx\data\ar;

use yii\sphinx\ActiveQuery;

/**
 * @property int $id
 * @property string $title
 * @property string $content
 * @property string $author_id
 * @property string $create_date
 * @property-read mixed $index
 */
class ArticleDb extends ActiveRecordDb
{
    #[\Override]
    public static function tableName()
    {
        return 'yii2_test_article';
    }

    public function getIndex(): ActiveQuery
    {
        return new ActiveQuery(ArticleIndex::class, [
            'primaryModel' => $this,
            'link' => ['id' => 'id'],
            'multiple' => false,
        ]);
    }
}
