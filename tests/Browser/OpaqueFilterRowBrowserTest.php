<?php

/**
 * The filter row travels along with the column labels when the host lets the
 * table head float. A see-through background would then show the rows
 * scrolling underneath it, so every cell of that row has to be opaque.
 */

use Tests\Fixtures\Livewire\PostDataTable;

beforeEach(function (): void {
    $manifestPath = dirname(__DIR__, 2) . '/dist/build/manifest.json';
    if (! file_exists($manifestPath)) {
        $this->markTestSkipped('Browser tests require built assets. Run: npm run build');
    }

    $this->user = createTestUser(['name' => 'Opaque User', 'email' => 'opaque@example.com']);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Opaque Post']);
});

it('paints every cell of the filter row opaque', function (): void {
    $page = visitLivewire(PostDataTable::class);
    $page->wait(3);

    $result = $page->script('() => {
        const row = document.querySelector("thead")?.rows[1];
        if (!row) return ["no filter row"];

        // Chrome reports a background without alpha as rgb() and one with
        // alpha as rgba() or with a "/ a" part for the newer color spaces.
        const alpha = (color) => {
            const match = color.match(/rgba\\((?:[^,]+,){3}\\s*([\\d.]+)\\)|\\/\\s*([\\d.]+)\\)/);
            return match ? parseFloat(match[1] ?? match[2]) : 1;
        };

        return Array.from(row.cells)
            .map((cell) => getComputedStyle(cell).backgroundColor)
            .filter((color) => alpha(color) < 1);
    }');

    $translucent = is_array($result[0] ?? null) ? $result[0] : $result;

    expect($translucent)->toBe([]);
});
