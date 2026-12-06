<?php

namespace WindingDuke77\DutcStatus\Filament;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use WindingDuke77\DutcStatus\Access;
use WindingDuke77\DutcStatus\Alerts;
use WindingDuke77\DutcStatus\Domains;
use WindingDuke77\DutcStatus\Jobs\SendAlerts;
use WindingDuke77\DutcStatus\Models\Page;
use WindingDuke77\DutcStatus\Pin;

/** A page's own settings: how it looks, its lock, its domain and its alerts. */
final class PageForm
{
    private const PARTS = [
        'machines' => 'Processor, memory and disk of each location',
        'certificates' => 'Certificates',
        'backups' => 'Backups of the shown servers',
        'players' => 'How many people are playing',
    ];

    // No SVG: an uploaded SVG can carry script.
    private const IMAGES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];

    public static function tabs(): Tabs
    {
        return Tabs::make()->columnSpanFull()->persistTabInQueryString('settings')->tabs([
            Tab::make('Look')->icon('tabler-palette')->columns()->schema(self::look()),
            Tab::make('Lock')->icon('tabler-lock')->schema(self::lock()),
            // A person's own domain is served once a TXT record proves it is theirs.
            Tab::make('Domain')->icon('tabler-world')->schema(self::domain())
                ->visible(fn (Page $record): bool => $record->isMain() || (bool) config('dutc-status.own_domains')),
            Tab::make('Alerts')->icon('tabler-bell')->schema(self::alerts())->visible(fn (): bool => (bool) config('dutc-status.alerts')),
        ]);
    }

    private static function alerts(): array
    {
        return [
            TextInput::make('alerts.discord')->label('Discord webhook')->password()->revealable()->maxLength(255)
                ->placeholder('https://discord.com/api/webhooks/...')
                ->helperText('Optional. In Discord: Server Settings, Integrations, Webhooks, New Webhook, Copy Webhook URL. Kept encrypted. Nobody is pinged.')
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (filled($value) && !preg_match(Alerts::DISCORD, (string) $value)) {
                        $fail('Paste the whole address of a Discord webhook.');
                    }
                }),
            TagsInput::make('alerts.emails')->label('E-mail addresses')->placeholder('Add an address')->helperText('Up to 5. Press Enter after each.')
                ->nestedRecursiveRules(['email', 'max:191'])->rules(['array', 'max:5'])
                ->visible(fn (Page $record): bool => $record->isMain()),
            Toggle::make('alerts.email')->label("E-mail to the owner's address")
                ->helperText(fn (Page $record): ?string => $record->user?->email)
                ->visible(fn (Page $record): bool => !$record->isMain()),
            Toggle::make('alerts.panel')->label('A notification in the panel')
                ->helperText(fn (Page $record): string => $record->isMain() ? 'To every admin who may change status pages.' : 'To the owner of the page.'),
            Select::make('alerts.wait')->label('Wait before telling')->selectablePlaceholder(false)
                ->options([0 => 'Tell at once', 1 => '1 minute', 2 => '2 minutes', 5 => '5 minutes', 10 => '10 minutes', 15 => '15 minutes', 30 => '30 minutes', 60 => '1 hour'])
                ->formatStateUsing(fn (mixed $state): int => (int) ($state ?? 2))
                ->helperText('A problem over by then sends nothing. Things that go down together make one message, and another when they work again.'),
            Actions::make([
                Action::make('test')->label('Send a test')->icon('tabler-send')->color('gray')
                    ->disabled(fn (Page $record): bool => !Alerts::targets($record))
                    ->tooltip(fn (Page $record): ?string => Alerts::targets($record) ? 'Uses what is saved.' : 'Save where to send first.')
                    ->action(function (Page $record): void {
                        $done = RateLimiter::attempt("dutc-status-test:$record->id", 3, fn () => (new SendAlerts($record->id))->handle(), 600);
                        if ($done === false) {
                            Notification::make()->title('Please wait a few minutes before the next test.')->warning()->send();

                            return;
                        }
                        $went = array_filter([
                            $done['discord'] === true ? 'Discord' : null,
                            $done['emails'] ? ($done['emails'] === 1 ? 'one e-mail' : "{$done['emails']} e-mails") : null,
                            $done['panel'] ? 'the panel' : null,
                        ]);
                        Notification::make()->title($went ? 'Sent to ' . implode(', ', $went) : 'Nothing was sent')
                            ->body($done['discord'] === false ? 'Discord did not take it. Check the webhook address.' : null)
                            ->status($done['discord'] === false || !$went ? 'warning' : 'success')->send();
                    }),
            ]),
        ];
    }

    private static function look(): array
    {
        return [
            TextInput::make('title')->label('Title')->required()->maxLength(60),
            Select::make('scheme')->label('Light or dark')->options(['auto' => 'As the visitor\'s device is set', 'light' => 'Light', 'dark' => 'Dark'])
                ->selectablePlaceholder(false)->required()->helperText('With a background colour of its own, the page picks light or dark to suit it.'),
            Textarea::make('intro')->label('Text under the title')->maxLength(500)->rows(2)->columnSpanFull()
                ->helperText('Optional. Only shown once the page is open, after the PIN.'),
            ColorPicker::make('accent')->label('Accent colour')->hex()->regex('/^#[0-9a-fA-F]{6}$/')->helperText('Empty keeps the blue and pink.'),
            ColorPicker::make('background')->label('Background colour')->hex()->regex('/^#[0-9a-fA-F]{6}$/')->helperText('Empty keeps the page\'s own.'),
            Radio::make('logo')->label('Logo and browser tab icon')->live()->required()->options([
                'panel' => 'The panel\'s logo and icon', 'own' => 'Upload one', 'none' => 'None, a small heartbeat instead',
            ]),
            FileUpload::make('logo_file')->label('Logo')
                ->image()->acceptedFileTypes(self::IMAGES)->maxSize(1024)
                ->disk(Page::DISK)->directory(fn (Page $record): string => $record->logoFolder())->visibility('private')
                ->preventFilePathTampering()
                ->requiredIf('logo', 'own')
                ->helperText('PNG, JPG, WebP or GIF, up to 1 MB. Also used as the browser tab icon.')
                // Kept where the web cannot reach it, so the form shows it from here.
                ->getUploadedFileUsing(function (string $file): ?array {
                    $disk = Storage::disk(Page::DISK);
                    $type = $disk->exists($file) ? (string) $disk->mimeType($file) : '';

                    return in_array($type, self::IMAGES, true)
                        ? ['name' => basename($file), 'size' => $disk->size($file), 'type' => $type, 'url' => "data:$type;base64," . base64_encode((string) $disk->get($file))]
                        : null;
                })
                ->visible(fn (Get $get): bool => $get('logo') === 'own'),
            TextInput::make('footer')->label('Footer text')->maxLength(191)->placeholder('Example Hosting'),
            TextInput::make('footer_url')->label('Footer link')->url()->rule('starts_with:https://,http://')->maxLength(255)->placeholder('https://example.com'),
            CheckboxList::make('parts')->label('What it shows besides the rows')->columnSpanFull()->columns()
                ->options(fn (Page $record): array => $record->isMain() ? self::PARTS : array_diff_key(self::PARTS, ['machines' => 1, 'certificates' => 1]))
                // From the record: Filament's options cast has already made a null state [], and null means everything.
                ->formatStateUsing(fn (Page $record): array => array_values(array_intersect($record->parts ?? array_keys(self::PARTS), array_keys($record->isMain() ? self::PARTS : array_diff_key(self::PARTS, ['machines' => 1, 'certificates' => 1]))))),
        ];
    }

    private static function lock(): array
    {
        return [
            Toggle::make('locked')->label('Ask for a PIN')->live()
                ->formatStateUsing(fn (?bool $state, Page $record): bool => (bool) $state || Access::pinForced($record))
                ->disabled(fn (Page $record): bool => Access::pinForced($record))
                ->helperText(fn (Page $record): string => Access::pinForced($record) ? 'The panel asks for a PIN on every person\'s page.' : 'Off: anyone with the address sees the page'
                    . (config('dutc-status.feeds') ? ', and it has a badge at ' . rtrim($record->url(), '/') . '/badge.svg and a news feed at ' . rtrim($record->url(), '/') . '/feed.xml.' : '.')),
            TextInput::make('new_pin')->label('PIN')
                ->password()->revealable()->autocomplete('new-password')->maxLength(12)
                ->placeholder(fn (Page $record): string => $record->pin ? 'Saved. Leave empty to keep it.' : 'Not set: the page stays locked until you set one.')
                ->helperText('6 to 12 digits. Each device enters it once. A new PIN signs every device out.')
                ->visible(fn (Get $get): bool => (bool) $get('locked'))
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (filled($value) && ($error = Pin::error((string) $value))) {
                        $fail($error);
                    }
                }),
        ];
    }

    private static function domain(): array
    {
        return [
            TextInput::make('domain')->label('Own domain')->placeholder('status.example.com')->maxLength(253)
                ->helperText(fn (Page $record): string => 'Optional. The page is always at ' . url($record->path()) . ' too.')
                ->dehydrateStateUsing(fn (?string $state): ?string => Domains::normalise($state))
                ->rules(fn (Page $record): array => [
                    Rule::unique('dutc_status_pages', 'verified_domain')->ignore($record->id),
                    fn (string $attribute, mixed $value, Closure $fail) => match (true) {
                        blank($value) => null,
                        Domains::normalise($value) === null => $fail('Enter a name such as status.example.com, without http:// or a path.'),
                        ($why = Domains::refused(Domains::normalise($value))) !== null => $fail($why),
                        default => null,
                    },
                ]),
            View::make('dutc-status::filament.domain')->visible(fn (Page $record): bool => filled($record->domain)),
            Actions::make([
                Action::make('check')->label('I have added them')->icon('tabler-refresh')
                    ->action(function (Page $record): void {
                        // Each press asks the DNS and the page itself, so only a few a minute.
                        if (!RateLimiter::attempt("dutc-status-domain:$record->id", 5, fn () => Domains::check($record))) {
                            Notification::make()->title('Please wait a minute, then press again.')->warning()->send();

                            return;
                        }
                        $ok = collect($record->domain_state)->only(['dns', 'proof', 'cert', 'opens'])->every(fn (array $light) => $light[0] === true);
                        Notification::make()->title($ok ? 'All working' : 'Not working yet')->body($ok ? null : 'The lights say what is missing.')
                            ->status($ok ? 'success' : 'warning')->send();
                    }),
            ])->visible(fn (Page $record): bool => filled($record->domain)),
        ];
    }
}
