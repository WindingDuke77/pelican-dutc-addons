<?php

namespace WindingDuke77\DutcPanel\Filament\Admin\Resources\Emails;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use WindingDuke77\DutcPanel\Filament\Admin\Resources\Emails\Pages\ListEmails;
use WindingDuke77\DutcPanel\Models\Email;

/** Every email the panel tried to send, with whether it went. Read only. */
class EmailResource extends Resource
{
    protected static ?string $model = Email::class;

    protected static ?string $slug = 'emails';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-mail';

    public static function getNavigationLabel(): string
    {
        return 'Emails';
    }

    public static function getModelLabel(): string
    {
        return 'email';
    }

    public static function getNavigationGroup(): ?string
    {
        return trans('admin/dashboard.user');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->since()->dateTimeTooltip()->sortable(),
                TextColumn::make('to')->searchable(),
                TextColumn::make('subject')->searchable()->limit(60),
                TextColumn::make('notification')->label('Type')->placeholder('Other')
                    ->formatStateUsing(fn (?string $state) => $state ? Str::headline(class_basename($state)) : null),
                IconColumn::make('templated')->label('Template')->boolean()->tooltip(fn (bool $state) => $state ? 'Sent with your template' : 'The panel\'s own wording'),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (Email $record) => $record->state())
                    ->formatStateUsing(fn (string $state) => ['sent' => 'Sent', 'sending' => 'Sending', 'failed' => 'Not confirmed'][$state])
                    ->color(fn (string $state) => ['sent' => 'success', 'sending' => 'warning', 'failed' => 'danger'][$state])
                    ->tooltip(fn (Email $record) => $record->state() === 'failed' ? 'The mail server never confirmed it. Check the mail settings and the panel log.' : $record->sent_at?->toDayDateTimeString()),
            ])
            ->emptyStateHeading('No emails sent yet')
            ->emptyStateDescription('Emails the panel sends show up here with their delivery status.');
    }

    public static function getPages(): array
    {
        return ['index' => ListEmails::route('/')];
    }
}
