<?php

use Illuminate\Support\Facades\File;

it('sends every visible string of the package views through the translator with one wording', function (): void {
    $views = collect(File::allFiles(__DIR__ . '/../../resources/views'))
        ->map(fn (SplFileInfo $file): string => $file->getContents())
        ->implode("\n");

    expect($views)
        ->not->toContain('aria-label="Breadcrumb"')
        ->not->toContain("__('Add Filter')")
        ->toContain("__('Breadcrumb')")
        ->toContain("__('Add filter')");
});
