<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx;

use PHPUnit\Framework\Attributes\Depends;
use yii\db\Expression;
use yii\sphinx\MatchBuilder;
use yii\sphinx\MatchExpression;

class MatchBuilderTest extends TestCase
{
    /**
     * @return MatchBuilder match builder instance.
     */
    protected function createMatchBuilder()
    {
        return new MatchBuilder($this->getConnection());
    }

    // Tests :

    public function testPlainString(): void
    {
        $builder = $this->createMatchBuilder();

        $match = (new MatchExpression())
            ->match('@name :name')
            ->params(['name' => 'foo']);

        $this->assertEquals('@name "foo"', $builder->build($match));
    }

    public function testHash(): void
    {
        $builder = $this->createMatchBuilder();

        $match = (new MatchExpression())
            ->match(['name' => 'apple']);

        $this->assertEquals('@name "apple"', $builder->build($match));
    }

    #[Depends('testHash')]
    public function testAndMatch(): void
    {
        $builder = $this->createMatchBuilder();

        $match = (new MatchExpression())
            ->andMatch(['tags' => ['fruits', 'berries']])
            ->andMatch(['name,title' => new Expression(':kind', [':kind' => 'red'])]);

        $this->assertEquals('(@tags "fruits" | "berries") (@(name,title) "red")', $builder->build($match));
    }

    #[Depends('testHash')]
    public function testOrMatch(): void
    {
        $builder = $this->createMatchBuilder();

        $match = (new MatchExpression())
            ->match(['name' => 'foo'])
            ->orMatch(['tag' => 'always']);

        $this->assertEquals('(@name "foo") | (@tag "always")', $builder->build($match));
    }

    #[Depends('testAndMatch')]
    public function testEscapeParams(): void
    {
        $builder = $this->createMatchBuilder();

        $match = (new MatchExpression())
            ->andMatch([
                'name' => 'special@char',
                'tag' => 'special"char',
            ]);

        $this->assertEquals('(@name "special\@char") (@tag "special\\"char")', $builder->build($match));
    }

    public function testParameterWithTrailingBackslash(): void
    {
        $match = new MatchExpression(['title' => '543524\\']);

        $this->assertSame('@title "543524\\\\"', $this->createMatchBuilder()->build($match));
    }

    #[Depends('testAndMatch')]
    public function testNotMatch(): void
    {
        $builder = $this->createMatchBuilder();

        $match = (new MatchExpression())
            ->andMatch([
                'not',
                'name',
                'apple',
            ]);
        $this->assertEquals('@name !"apple"', $builder->build($match));
    }

    #[Depends('testAndMatch')]
    public function testIgnoreMatch(): void
    {
        $builder = $this->createMatchBuilder();

        $match = (new MatchExpression())
            ->andMatch([
                'ignore',
                'name',
                'apple',
            ]);
        $this->assertEquals('@!name "apple"', $builder->build($match));
    }

    #[Depends('testAndMatch')]
    public function testProximityMatch(): void
    {
        $builder = $this->createMatchBuilder();

        $match = (new MatchExpression())
            ->andMatch([
                'proximity',
                'name',
                'apple',
                5
            ]);
        $this->assertEquals('@name "apple"~5', $builder->build($match));
    }

    #[Depends('testAndMatch')]
    public function testMaybeMatch(): void
    {
        $builder = $this->createMatchBuilder();

        $match = (new MatchExpression())
            ->andMatch([
                'maybe',
                'name',
                'apple',
                'banana',
            ]);
        $this->assertEquals('@name "apple" MAYBE "banana"', $builder->build($match));
    }

    #[Depends('testAndMatch')]
    public function testSentenceMatch(): void
    {
        $builder = $this->createMatchBuilder();

        $match = (new MatchExpression())
            ->andMatch([
                'sentence',
                'content',
                'all',
                'words',
                'in one sentence',
            ]);
        $this->assertEquals('@content "all" SENTENCE "words" SENTENCE "in one sentence"', $builder->build($match));
    }

    #[Depends('testAndMatch')]
    public function testParagraphMatch(): void
    {
        $builder = $this->createMatchBuilder();

        $match = (new MatchExpression())
            ->andMatch([
                'paragraph',
                'title',
                'Bill Gates',
                'Steve Jobs',
            ]);
        $this->assertEquals('@title "Bill Gates" PARAGRAPH "Steve Jobs"', $builder->build($match));
    }

    #[Depends('testAndMatch')]
    public function testZoneMatch(): void
    {
        $builder = $this->createMatchBuilder();

        $match = (new MatchExpression())
            ->andMatch([
                'zone',
                'name',
            ]);
        $this->assertEquals('ZONE: (name)', $builder->build($match));

        $match = (new MatchExpression())
            ->andMatch([
                'zone',
                ['h3', 'h4'],
            ]);
        $this->assertEquals('ZONE: (h3,h4)', $builder->build($match));
    }

    #[Depends('testAndMatch')]
    public function testZoneSpanMatch(): void
    {
        $builder = $this->createMatchBuilder();

        $match = (new MatchExpression())
            ->andMatch([
                'zonespan',
                'name',
            ]);
        $this->assertEquals('ZONESPAN: (name)', $builder->build($match));
    }

    public function testNestedExpressionsAndNumberedParameters(): void
    {
        $builder = $this->createMatchBuilder();
        $match = new MatchExpression(['and', new Expression(':0'), ['*' => [new Expression(':1'), 'fox']]], ['dogs']);
        $match->addParams(['cats']);
        $this->assertSame('("dogs") (@* "cats" | "fox")', $builder->build($match));
    }

    public function testEmptyOperands(): void
    {
        $builder = $this->createMatchBuilder();
        $this->assertSame('', $builder->build(new MatchExpression(['or', [], ''])));
        $this->assertSame(' ""', $builder->build(new MatchExpression(['' => ''])));
    }

    /** @return array<string,array{string}> */
    public static function incompleteOperators(): array
    {
        return [
            'multiple' => ['MAYBE'],
            'zone' => ['ZONE'],
            'proximity' => ['PROXIMITY'],
            'ignore' => ['IGNORE'],
            'simple' => ['='],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('incompleteOperators')]
    public function testIncompleteOperator(string $operator): void
    {
        $this->expectException(\yii\base\InvalidParamException::class);
        $this->expectExceptionMessage("Operator '$operator'");
        $this->createMatchBuilder()->build(new MatchExpression([$operator]));
    }
}
