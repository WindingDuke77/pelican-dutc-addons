<?php

namespace WindingDuke77\DutcStatus\Filament\App\Resources\StatusPages\Pages;

use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Cache;
use WindingDuke77\DutcStatus\Access;
use WindingDuke77\DutcStatus\Filament\App\Resources\StatusPages\StatusPageResource;
use WindingDuke77\DutcStatus\Models\Page;

class ListStatusPages extends ListRecords
{
    protected static string $resource = StatusPageResource::class;

    public function getSubheading(): ?string
    {
        $limits = Access::limits(user());

        return "You may have {$limits['pages']} " . str('page')->plural($limits['pages']) . ", each showing up to {$limits['servers']} " . str('server')->plural($limits['servers']) . '.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New status page')->modalHeading('New status page')->createAnother(false)
                // The policy's "create" is for admins; here the person's own limit decides.
                ->authorize(fn (): bool => StatusPageResource::canCreate())
                ->schema([
                    TextInput::make('slug')->label('Short name')->required()->minLength(3)->maxLength(32)
                        ->prefix(fn (): string => rtrim(Page::main()->url(), '/') . '/')
                        ->regex('/^' . Page::SLUG . '$/D')->notIn(Page::RESERVED)->unique(Page::class, 'slug')
                        ->validationMessages(['regex' => 'Use small letters, numbers and dashes, starting and ending with a letter or number.', 'not_in' => 'That name is kept for the panel.', 'unique' => 'Someone has that name already.'])
                        ->helperText('Your page\'s address. Small letters, numbers and dashes.'),
                    TextInput::make('title')->label('Title')->required()->maxLength(60)->default('Status'),
                ])
                // A PIN until its owner chooses otherwise: nobody sees the page before it is ready.
                ->mutateDataUsing(fn (array $data): array => ['user_id' => user()->id, 'locked' => true, 'logo' => 'panel'] + $data)
                // One at a time per person, counted again inside: requests sent together cannot pass the limit.
                ->using(fn (array $data): Page => Cache::lock('dutc-status.add.' . user()->id, 10)->block(5, function () use ($data): Page {
                    abort_unless(Access::mayAdd(user()), 403);

                    return Page::query()->create($data);
                }))
                ->successRedirectUrl(fn (Page $record): string => StatusPageResource::getUrl('edit', ['record' => $record])),
        ];
    }
}
