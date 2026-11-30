<?php

namespace WindingDuke77\DutcPanel\Filament\Admin\Resources\Emails\Pages;

use Filament\Resources\Pages\ManageRecords;
use WindingDuke77\DutcPanel\Filament\Admin\Resources\Emails\EmailResource;

class ListEmails extends ManageRecords
{
    protected static string $resource = EmailResource::class;

    public function getSubheading(): ?string
    {
        return 'Kept for ' . (int) config('dutc-panel.email_log_days', 30) . ' days. Only who, what and whether it went: the text is not kept, as it can hold password links.';
    }
}
