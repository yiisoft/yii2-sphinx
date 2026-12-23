<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx\data\ar;

/**
 * @property int $id
 * @property string $title
 * @property string $content
 * @property int $type_id
 * @property array<mixed> $category
 */
class RtIndex extends ActiveRecord
{
    #[\Override]
    public static function indexName()
    {
        return 'yii2_test_rt_index';
    }
}
