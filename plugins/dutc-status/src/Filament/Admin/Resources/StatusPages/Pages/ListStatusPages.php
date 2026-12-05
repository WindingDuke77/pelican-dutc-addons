<?php

namespace WindingDuke77\DutcStatus\Filament\Admin\Resources\StatusPages\Pages;

use Filament\Resources\Pages\ListRecords;
use WindingDuke77\DutcStatus\Filament\Admin\Resources\StatusPages\StatusPageResource;
use WindingDuke77\DutcStatus\Models\Page;

class ListStatusPages extends ListRecords
{
    protected static string $resource = StatusPageResource::class;

    public function mount(): void
    {
        parent::mount();
        Page::main(); // there from the first visit, even on a fresh install
    }
}
