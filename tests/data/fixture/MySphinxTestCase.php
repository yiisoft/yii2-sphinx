<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx\data\fixture;

use yii\test\FixtureTrait;
use yiiunit\extensions\sphinx\TestCase;

class MySphinxTestCase extends TestCase
{
    use FixtureTrait;

    #[\Override]
    public function setUp(): void
    {
        $this->unloadFixtures();
        $this->loadFixtures();
    }

    #[\Override]
    public function tearDown(): void
    {
    }

    /** @return array<string, class-string> */
    public function fixtures(): array
    {
        return [
            'runtimeIndex' => RtIndexFixture::class,
        ];
    }
}
