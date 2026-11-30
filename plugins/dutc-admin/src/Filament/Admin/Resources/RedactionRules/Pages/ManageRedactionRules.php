<?php

namespace WindingDuke77\DutcAdmin\Filament\Admin\Resources\RedactionRules\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use WindingDuke77\DutcAdmin\Filament\Admin\Resources\RedactionRules\RedactionRuleResource;

class ManageRedactionRules extends ManageRecords
{
    protected static string $resource = RedactionRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New rule')->icon('tabler-plus')];
    }
}
