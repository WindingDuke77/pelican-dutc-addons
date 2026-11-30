<?php

namespace WindingDuke77\DutcNetwork\Filament\Admin\Pages;

use App\Filament\Admin\Resources\Nodes\NodeResource;
use App\Models\Egg;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use WindingDuke77\DutcNetwork\Services\FirewallCheck;

class FirewallHealth extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'firewall-health';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-shield-check';

    protected string $view = 'dutc-network::firewall-health';

    public static function getNavigationLabel(): string
    {
        return 'Firewall Health';
    }

    public static function getNavigationGroup(): ?string
    {
        return NodeResource::getNavigationGroup();
    }

    public function getTitle(): string
    {
        return 'Firewall Health';
    }

    public function getSubheading(): ?string
    {
        return 'Does each node\'s Wings API, SFTP and every port given to a server accept a TCP connection from the panel? Checked every hour, or now with the button.';
    }

    public static function canAccess(): bool
    {
        return (bool) user()?->can('viewList dutc_firewall');
    }

    private static function canCheck(): bool
    {
        return (bool) user()?->can('update dutc_firewall');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('check')
                ->label('Check now')
                ->tooltip('Check now')
                ->icon('tabler-refresh')
                ->authorize(fn (): bool => self::canCheck())
                ->action(function (): void {
                    app(FirewallCheck::class)->run();
                    Notification::make()->title('Checked')->success()->send();
                }),
            Action::make('udp')
                ->label('UDP-only games')
                ->tooltip('UDP-only games')
                ->icon('tabler-settings')
                ->authorize(fn (): bool => self::canCheck())
                ->fillForm(fn (): array => ['eggs' => FirewallCheck::udpEggs()])
                ->schema([
                    Select::make('eggs')
                        ->label('Eggs whose ports are not checked')
                        ->helperText('A TCP check says nothing about a game that only uses UDP, such as Minecraft Bedrock, so the ports of these eggs show as not checked.')
                        ->multiple()
                        ->searchable()
                        ->options(fn () => Egg::query()->orderBy('name')->pluck('name', 'id')),
                ])
                ->action(function (array $data): void {
                    FirewallCheck::saveUdpEggs($data['eggs'] ?? []);
                    app(FirewallCheck::class)->run();
                    Notification::make()->title('Saved and checked again')->success()->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => FirewallCheck::latest()['rows'] ?? [])
            ->paginated(false)
            ->description(fn (): ?string => ($at = FirewallCheck::latest()['checked_at'] ?? null) ? 'Last checked ' . Carbon::parse($at)->diffForHumans() . '.' : null)
            ->columns([
                TextColumn::make('node'),
                TextColumn::make('what')->label('Port'),
                TextColumn::make('address')->fontFamily('mono'),
                TextColumn::make('state')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'open' => 'Open',
                        'closed' => 'Closed or filtered',
                        default => 'Not checked (UDP game)',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'open' => 'success',
                        'closed' => 'danger',
                        default => 'gray',
                    }),
            ])
            ->emptyStateHeading('Not checked yet')
            ->emptyStateDescription('Press Check now, or wait for the hourly check.');
    }
}
