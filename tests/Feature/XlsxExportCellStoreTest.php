<?php

use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Settings;
use Psr\SimpleCache\CacheInterface;
use TeamNiftyGmbH\DataTable\Exports\DataTableExport;
use Tests\Fixtures\Models\Post;

beforeEach(function (): void {
    $this->user = createTestUser();

    foreach (['Alpha', 'Bravo', 'Charlie'] as $title) {
        createTestPost(['user_id' => $this->user->getKey(), 'title' => $title, 'content' => 'Text of ' . $title]);
    }

    Storage::fake('local');

    // Stands in for the cell store an application has configured, which is where the
    // cells of a sheet built in memory go. It counts what passes through.
    $this->cells = new class() implements CacheInterface
    {
        public int $writes = 0;

        private array $items = [];

        public function clear(): bool
        {
            $this->items = [];

            return true;
        }

        public function delete(string $key): bool
        {
            unset($this->items[$key]);

            return true;
        }

        public function deleteMultiple(iterable $keys): bool
        {
            foreach ($keys as $key) {
                $this->delete($key);
            }

            return true;
        }

        public function get(string $key, mixed $default = null): mixed
        {
            return $this->items[$key] ?? $default;
        }

        public function getMultiple(iterable $keys, mixed $default = null): iterable
        {
            $values = [];
            foreach ($keys as $key) {
                $values[$key] = $this->get($key, $default);
            }

            return $values;
        }

        public function has(string $key): bool
        {
            return isset($this->items[$key]);
        }

        public function set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool
        {
            $this->writes++;
            $this->items[$key] = $value;

            return true;
        }

        public function setMultiple(iterable $values, DateInterval|int|null $ttl = null): bool
        {
            foreach ($values as $key => $value) {
                $this->set($key, $value);
            }

            return true;
        }
    };

    $this->previousCache = Settings::getCache();
    Settings::setCache($this->cells);
});

afterEach(function (): void {
    Settings::setCache($this->previousCache);
});

function exportedTitles(): array
{
    $sheet = IOFactory::load(Storage::disk('local')->path('posts.xlsx'))->getActiveSheet();

    return array_column($sheet->toArray(), 0);
}

it('builds a small sheet without spooling its cells to disk', function (): void {
    $export = new DataTableExport(Post::query()->orderBy('id'), ['title', 'content']);

    expect($export->store('posts.xlsx', 'local'))->toBeTrue()
        ->and($this->cells->writes)->toBeGreaterThan(0)
        ->and(exportedTitles())->toBe(['Title', 'Alpha', 'Bravo', 'Charlie'])
        ->and(Settings::getCache())->toBe($this->cells);
});

it('spools the cells of a sheet above the limit to disk and writes the same file', function (): void {
    $export = new class(Post::query()->orderBy('id'), ['title', 'content']) extends DataTableExport
    {
        protected const IN_MEMORY_CELL_LIMIT = 5;
    };

    expect($export->store('posts.xlsx', 'local'))->toBeTrue()
        ->and($this->cells->writes)->toBe(0)
        ->and(exportedTitles())->toBe(['Title', 'Alpha', 'Bravo', 'Charlie'])
        ->and(Settings::getCache())->toBe($this->cells);
});
