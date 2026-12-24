<?php

/**
 * With a password input on the page, Chrome fills the saved user name into the text input before
 * it, which used to be the last filter input. autocomplete="off" does not stop that, only
 * one-time-code does. The headless browser of the suite has no saved logins, so this checks the
 * attribute. A computed column must not offer an input at all.
 */

use Tests\Fixtures\Livewire\ComputedColumnPostDataTable;

beforeEach(function (): void {
    if (! file_exists(dirname(__DIR__, 2) . '/dist/build/manifest.json')) {
        $this->markTestSkipped('Browser tests require built assets. Run: npm run build');
    }

    $user = createTestUser();
    createTestPost(['user_id' => $user->getKey(), 'title' => 'First post', 'content' => 'Text']);
});

it('keeps saved user names out of the search and filter inputs', function (): void {
    $page = visitLivewire(ComputedColumnPostDataTable::class)->wait(2);

    expect($page->script('() => [...document.querySelectorAll("input[type=search]")].map((input) => input.getAttribute("autocomplete"))'))
        ->toHaveCount(4)
        ->each->toBe('one-time-code');
});

it('offers no filter input for a computed column', function (): void {
    $page = visitLivewire(ComputedColumnPostDataTable::class)->wait(2);

    // selection cell, title, has_content, comments_count, user.name
    expect($page->script('() => [...document.querySelectorAll("thead tr:nth-of-type(2) td")].slice(1, 5).map((cell) => cell.querySelectorAll("input").length)'))
        ->toBe([1, 0, 1, 1]);
});
