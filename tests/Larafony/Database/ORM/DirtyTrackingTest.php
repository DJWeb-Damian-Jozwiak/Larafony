<?php

declare(strict_types=1);

namespace Larafony\Framework\Tests\Database\ORM;

use Larafony\Framework\Database\Base\Query\QueryBuilder;
use Larafony\Framework\Database\DatabaseManager;
use Larafony\Framework\Database\ORM\DB;
use Larafony\Framework\Database\ORM\Model;
use PHPUnit\Framework\TestCase;

class DirtyTrackingArticle extends Model
{
    public string $title {
        get => $this->title;
        set {
            $this->title = $value;
            $this->markPropertyAsChanged('title');
        }
    }

    public ?string $body = null {
        get => $this->body;
        set {
            $this->body = $value;
            $this->markPropertyAsChanged('body');
        }
    }

    public int $views = 0 {
        get => $this->views;
        set {
            $this->views = $value;
            $this->markPropertyAsChanged('views');
        }
    }
}

/**
 * save() writes only the columns that differ from the row the model was loaded from or last saved as
 */
class DirtyTrackingTest extends TestCase
{
    /**
     * @var array<int, array<string, mixed>>
     */
    private array $updates = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    private array $inserts = [];

    /**
     * @var array<int, array{0: string, 1: string, 2: mixed}>
     */
    private array $wheres = [];

    /**
     * @var array<string, mixed>|null
     */
    private ?array $row = null;

    protected function setUp(): void
    {
        $builder = $this->createStub(QueryBuilder::class);
        $builder->method('select')->willReturnSelf();
        $builder->method('where')->willReturnCallback(function (string $column, string $operator, mixed $value) use ($builder) {
            $this->wheres[] = [$column, $operator, $value];

            return $builder;
        });
        $builder->method('first')->willReturnCallback(fn () => $this->row);
        $builder->method('get')->willReturnCallback(fn () => $this->row === null ? [] : [$this->row]);
        $builder->method('update')->willReturnCallback(function (array $values): int {
            $this->updates[] = $values;

            return 1;
        });
        $builder->method('insertGetId')->willReturnCallback(function (array $values): string {
            $this->inserts[] = $values;

            return '7';
        });
        $manager = $this->createStub(DatabaseManager::class);
        $manager->method('table')->willReturn($builder);
        DB::withManager($manager);
    }

    private function loaded(): DirtyTrackingArticle
    {
        // native prepared statements return integers as integers
        $this->row = ['id' => 3, 'title' => 'Old title', 'body' => 'Text', 'views' => 10];
        $article = DirtyTrackingArticle::query()->where('id', '=', 3)->first();
        $this->assertInstanceOf(DirtyTrackingArticle::class, $article);
        $this->wheres = [];

        return $article;
    }

    public function testLoadedModelUpdatesOnlyChangedColumns(): void
    {
        $article = $this->loaded();
        $article->title = 'New title';

        $article->save();

        $this->assertSame([['title' => 'New title']], $this->updates);
        $this->assertSame([['id', '=', 3]], $this->wheres);
    }

    public function testSavingUnchangedModelRunsNoQuery(): void
    {
        $article = $this->loaded();
        $article->title = 'Old title';
        $article->views = 10;

        $article->save();

        $this->assertSame([], $this->updates);
        $this->assertSame([], $this->wheres);
    }

    public function testModelsFromGetAreTrackedToo(): void
    {
        $this->row = ['id' => 3, 'title' => 'Old title', 'body' => null, 'views' => 10];
        $article = DirtyTrackingArticle::query()->get()[0];
        $article->body = 'Now with text';

        $article->save();

        $this->assertSame([['body' => 'Now with text']], $this->updates);
    }

    public function testNullAndValueAreDifferent(): void
    {
        $article = $this->loaded();
        $article->body = null;

        $article->save();

        $this->assertSame([['body' => null]], $this->updates);
    }

    public function testSecondSaveWritesOnlyWhatChangedSinceTheFirst(): void
    {
        $article = $this->loaded();
        $article->title = 'New title';
        $article->save();
        $article->views = 11;
        $article->save();
        $article->save();

        $this->assertSame([['title' => 'New title'], ['views' => 11]], $this->updates);
    }

    public function testInsertedModelIsTrackedFromThenOn(): void
    {
        $article = new DirtyTrackingArticle()->fill(['title' => 'Fresh', 'views' => 1]);
        $article->save();
        $article->views = 2;
        $article->save();

        $this->assertSame([['title' => 'Fresh', 'views' => 1]], $this->inserts);
        $this->assertSame([['views' => 2]], $this->updates);
        $this->assertSame([['id', '=', '7']], $this->wheres);
    }

    public function testModelBuiltByHandStillWritesEverythingItHoldsExceptTheKey(): void
    {
        $article = new DirtyTrackingArticle()->forceFill(['id' => 3, 'title' => 'Title', 'views' => 5]);

        $article->save();

        $this->assertSame([['title' => 'Title', 'views' => 5]], $this->updates);
    }

    public function testToArrayStillReturnsAllProperties(): void
    {
        $article = $this->loaded();

        $this->assertSame(['id' => 3, 'title' => 'Old title', 'body' => 'Text', 'views' => 10], $article->toArray());
    }
}
