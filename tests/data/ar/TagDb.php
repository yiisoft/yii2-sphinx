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
 * @property string $name
 */
class TagDb extends ActiveRecordDb
{
    #[\Override]
    public static function tableName()
    {
        return 'yii2_test_tag';
    }
}
