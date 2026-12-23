<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\extensions\sphinx;

use PHPUnit\Framework\Attributes\DataProvider;
use Yii;
use yii\sphinx\gii\model\Generator;
use yii\sphinx\ColumnSchema;
use yii\sphinx\IndexSchema;
use yii\sphinx\Schema;
use yii\widgets\ActiveForm;

class GeneratorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertNotNull(Yii::$app);
        Yii::$app->set('sphinx', $this->getConnection());
    }

    public function testGenerateModelFromRuntimeIndex(): void
    {
        $this->assertNotNull(Yii::$app);
        Yii::$app->set('search', $this->getConnection());
        $generator = new Generator([
            'db' => 'search',
            'indexName' => 'yii2_test_rt_index',
            'modelClass' => 'Document',
            'ns' => '\\app\\models\\',
        ]);
        $this->assertTrue($generator->validate(), print_r($generator->errors, true));
        $files = $generator->generate();
        $this->assertCount(1, $files);
        $this->assertStringEndsWith('/models/Document.php', $files[0]->path);
        $code = $files[0]->content;
        $this->assertNotEmpty(token_get_all($code, TOKEN_PARSE));
        $this->assertStringContainsString('namespace app\models;', $code);
        $this->assertStringContainsString('class Document extends \yii\sphinx\ActiveRecord', $code);
        $this->assertStringContainsString("return Yii::\$app->get('search');", $code);
        $this->assertStringContainsString("'type_id' => 'Type ID'", $code);
        $this->assertStringContainsString("[['category'], 'safe']", $code);
        $this->assertStringContainsString('@property array $category', $code);

        $file = tempnam(sys_get_temp_dir(), 'sphinx-model-');
        $this->assertNotFalse($file);
        try {
            file_put_contents($file, $code);
            require $file;
        } finally {
            unlink($file);
        }

        /** @var class-string<\yii\sphinx\ActiveRecord> $class */
        $class = $generator->ns . '\\' . $generator->modelClass;
        $record = new $class(['id' => 741, 'title' => 'Generated document', 'category' => [3, 5]]);
        $this->assertSame($this->getConnection(), $class::getDb());
        $this->assertTrue($record->insert(), print_r($record->errors, true));
        try {
            $saved = $class::findOne(741);
            $this->assertInstanceOf($class, $saved);
            $this->assertSame('Generated document', $saved->getAttribute('title'));
            $this->assertEquals([3, 5], $saved->getAttribute('category'));
        } finally {
            $record->delete();
        }
    }

    public function testWildcardOnlyGeneratesMatchingIndexes(): void
    {
        $generator = new Generator(['indexName' => 'yii2_test_item_*']);
        $this->assertTrue($generator->validate(), print_r($generator->errors, true));
        $files = $generator->generate();
        $this->assertEqualsCanonicalizing(['Index.php', 'DeltaIndex.php'], array_map(
            static fn ($file) => basename($file->path),
            $files
        ));
    }

    public function testIndexPrefix(): void
    {
        $generator = new Generator(['useIndexPrefix' => true]);
        $this->getConnection()->tablePrefix = 'idx_';
        $this->assertSame('{{%post}}', $generator->generateIndexName('idx_post'));
        $this->getConnection()->tablePrefix = '_idx';
        $this->assertSame('{{post%}}', $generator->generateIndexName('post_idx'));
        $this->assertSame('post', $generator->generateIndexName('post'));
    }

    public function testNumericAndTemporalRules(): void
    {
        $schema = new IndexSchema();
        foreach (['published' => Schema::TYPE_BOOLEAN, 'price' => Schema::TYPE_FLOAT, 'created' => Schema::TYPE_TIMESTAMP] as $name => $type) {
            $schema->columns[$name] = new ColumnSchema(['name' => $name, 'type' => $type]);
        }
        $this->assertSame(["[['published'], 'boolean']", "[['price'], 'number']", "[['created'], 'safe']"], (new Generator())->generateRules($schema));
    }

    public function testGeneratorForm(): void
    {
        $generator = new Generator();
        $this->assertStringContainsString('Sphinx', $generator->getName());
        $this->assertStringContainsString('ActiveRecord', $generator->getDescription());
        $this->assertContains('db', $generator->stickyAttributes());
        $this->assertArrayHasKey('indexName', $generator->hints());
        $autocomplete = $generator->autoCompleteData()['indexName'];
        $this->assertIsCallable($autocomplete);
        $this->assertContains('yii2_test_rt_index', $autocomplete());
        $form = new ActiveForm(['enableClientScript' => false, 'action' => '/generate', 'method' => 'get']);
        $html = (new \yii\web\View())->renderFile($generator->formView(), compact('generator', 'form'));
        $form->run();
        foreach (['indexName', 'modelClass', 'db', 'ns', 'baseClass', 'useIndexPrefix', 'enableI18N', 'messageCategory'] as $name) {
            $this->assertStringContainsString("Generator[$name]", $html);
        }
    }

    /** @return array<string, array{string,string}> */
    public static function invalidSettings(): array
    {
        return [
            'missing component' => ['db', 'unknown'],
            'wrong component' => ['db', 'request'],
            'unknown namespace' => ['ns', 'unknownnamespace'],
            'reserved class' => ['modelClass', 'class'],
            'missing class' => ['modelClass', ''],
            'invalid wildcard' => ['indexName', 'test*index'],
            'unknown index' => ['indexName', 'unknown_index'],
        ];
    }

    #[DataProvider('invalidSettings')]
    public function testInvalidSettings(string $attribute, string $value): void
    {
        $generator = new Generator(['indexName' => 'yii2_test_rt_index', 'modelClass' => 'Document']);
        $generator->$attribute = $value;
        $this->assertFalse($generator->validate());
        $this->assertTrue($generator->hasErrors($attribute));
        if ($attribute === 'db') {
            $this->assertSame([], $generator->autoCompleteData());
        }
    }

    public function testQualifiedClassNames(): void
    {
        $generator = new class extends Generator {
            public function generateClassName($indexName)
            {
                return parent::generateClassName($indexName);
            }
        };
        $generator->indexName = 'catalog.idx_*';
        $this->assertSame('BookReview', $generator->generateClassName('catalog.idx_book_review'));
        $this->getConnection()->tablePrefix = 'yii2_test_';
        $this->assertSame('ArticleIndex', $generator->generateClassName('catalog.yii2_test_article_index'));
    }
}
