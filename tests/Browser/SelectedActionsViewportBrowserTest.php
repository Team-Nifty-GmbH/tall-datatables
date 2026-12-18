<?php

/**
 * The actions for the selected rows open in a menu anchored to the button in
 * the filter row. With many actions the menu is taller than the room above or
 * below that button, it got cut off at the edge of the window and the actions
 * there could not be reached. The menu has to stay inside the window and
 * scroll instead.
 */

use Tests\Fixtures\Livewire\ManySelectedActionsPostDataTable;

beforeEach(function (): void {
    $manifestPath = dirname(__DIR__, 2) . '/dist/build/manifest.json';
    if (! file_exists($manifestPath)) {
        $this->markTestSkipped('Browser tests require built assets. Run: npm run build');
    }

    $this->user = createTestUser(['name' => 'Actions User', 'email' => 'actions@example.com']);
    createTestPost(['user_id' => $this->user->getKey(), 'title' => 'Actions Post']);
});

it('keeps the selected actions menu inside the window', function (): void {
    $page = visitLivewire(ManySelectedActionsPostDataTable::class);
    $page->wait(3);

    $result = $page->script('() => new Promise((resolve) => {
        const comp = document.querySelector("[wire\\\\:id]");
        const wire = window.Livewire.find(comp.getAttribute("wire:id"));
        const row = document.querySelector("tbody tr[wire\\\\:key^=\\"row-\\"]");
        wire.$set("selected", [parseInt(row.getAttribute("wire:key").replace("row-", ""))], false);

        const start = Date.now();
        const open = () => {
            const button = document.querySelector("thead [x-ref=selectedActionsButton]");
            if (! button || ! button.offsetParent) {
                return Date.now() - start > 10000 ? resolve({ error: "no button" }) : setTimeout(open, 100);
            }
            button.click();
            setTimeout(() => {
                const last = Array.from(document.querySelectorAll("button")).find((b) => b.textContent.trim() === "Action 30");
                const menu = last?.closest("[x-anchor\\\\.bottom-start]");
                if (! menu) return resolve({ error: "no menu" });
                const rect = menu.getBoundingClientRect();
                resolve({
                    top: Math.floor(rect.top),
                    bottom: Math.ceil(rect.bottom),
                    viewport: window.innerHeight,
                    scrollable: menu.scrollHeight > menu.clientHeight,
                });
            }, 600);
        };
        setTimeout(open, 300);
    })');

    $menu = isset($result[0]) && is_array($result[0]) ? $result[0] : $result;

    expect($menu)->not->toHaveKey('error')
        ->and($menu['top'])->toBeGreaterThanOrEqual(0)
        ->and($menu['bottom'])->toBeLessThanOrEqual($menu['viewport'])
        ->and($menu['scrollable'])->toBeTrue();
});
