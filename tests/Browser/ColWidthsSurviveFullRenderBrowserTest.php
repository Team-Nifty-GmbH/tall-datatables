<?php

/**
 * A stored column width is put on the cells by script, not by the server.
 *
 * A full render of the component morphs the table back to the markup the
 * server knows, which carries no widths. Nothing the width effect watches has
 * changed at that point, so unless the morph itself is a reason to lay the
 * table out again, every column falls back to an even share until the page is
 * reloaded.
 */

use Tests\Fixtures\Livewire\ResizablePostDataTable;

beforeEach(function (): void {
    $manifestPath = dirname(__DIR__, 2) . '/dist/build/manifest.json';
    if (! file_exists($manifestPath)) {
        $this->markTestSkipped('Browser tests require built assets. Run: npm run build');
    }

    $this->user = createTestUser(['name' => 'Test User', 'email' => 'full-render@example.com']);

    for ($i = 1; $i <= 5; $i++) {
        createTestPost([
            'user_id' => $this->user->getKey(),
            'title' => "Post Title {$i}",
            'content' => "Content {$i}",
            'is_published' => true,
        ]);
    }
});

it('keeps the stored column widths when the whole component renders again', function (): void {
    $page = visitLivewire(ResizablePostDataTable::class);

    $page->wait(2);

    $result = $page->script('() => {
        const widths = () => Array.from(
            document.querySelectorAll("thead > tr:first-child > th[data-column]")
        ).map((th) => th.offsetWidth);

        const handle = document.querySelectorAll(".cursor-col-resize")[0];
        const rect = handle.getBoundingClientRect();
        const x = rect.left + rect.width / 2;
        const y = rect.top + rect.height / 2;

        handle.dispatchEvent(new MouseEvent("mousedown", { clientX: x, clientY: y, bubbles: true }));
        document.dispatchEvent(new MouseEvent("mousemove", { clientX: x + 120, clientY: y, bubbles: true }));
        document.dispatchEvent(new MouseEvent("mouseup", { clientX: x + 120, clientY: y, bubbles: true }));

        const wire = window.Livewire.find(
            document.querySelector("[wire\\\\:id]").getAttribute("wire:id")
        );

        return new Promise((resolve) => {
            // Long enough for the round trip that stores the widths.
            setTimeout(() => {
                const dragged = widths();

                wire.loadData(true).then(() => {
                    setTimeout(() => resolve({ dragged, rendered: widths() }), 500);
                });
            }, 1500);
        });
    }');

    $data = is_array($result) && isset($result[0]) ? $result[0] : $result;

    expect($data['dragged'])->not->toBeEmpty()
        ->and($data['rendered'])->toBe($data['dragged']);
});
