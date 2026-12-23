<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use yii\sphinx\ColumnSchema;

#[Group('sphinx')]
class ColumnSchemaTest extends TestCase
{
    /**
     * Data provider for [[testTypeCast]]
     * @return array<mixed> test data.
     */
    public static function dataProviderTypeCast(): array
    {
        return [
            ['integer', 'integer', '', null],
            ['boolean', 'boolean', '0', false],
            ['boolean', 'boolean', '1', true],
            ['json', 'array', '{"id":1}', '{"id":1}'],
            [
                'integer',
                'integer',
                5,
                5
            ],
            [
                'integer',
                'integer',
                '5',
                5
            ],
            [
                'string',
                'string',
                5,
                '5'
            ],
        ];
    }

    #[DataProvider('dataProviderTypeCast')]
    public function testTypeCast(string $type, string $phpType, mixed $value, mixed $expectedResult): void
    {
        $columnSchema = new ColumnSchema();
        $columnSchema->type = $type;
        $columnSchema->phpType = $phpType;
        $this->assertSame($expectedResult, $columnSchema->phpTypecast($value));
    }
}
