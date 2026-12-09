<?php

namespace WindingDuke77\DutcNetwork\Filament\Server\Resources\CustomDomains;

use App\Models\Allocation;
use App\Models\Node;
use App\Models\Server;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use WindingDuke77\DutcNetwork\Filament\Server\Resources\CustomDomains\Pages\ListCustomDomains;
use WindingDuke77\DutcNetwork\Models\CustomDomain;
use WindingDuke77\DutcNetwork\Models\Gateway;
use WindingDuke77\DutcNetwork\Services\Caddy;

class CustomDomainResource extends Resource
{
    protected static ?string $model = CustomDomain::class;

    protected static ?string $tenantRelationshipName = 'dutcNetworkDomains';

    protected static ?string $slug = 'custom-domains';

    protected static ?int $navigationSort = 31;

    protected static string|BackedEnum|null $navigationIcon = 'tabler-world-share';

    public static function getNavigationLabel(): string
    {
        return 'Custom Domains';
    }

    public static function getModelLabel(): string
    {
        return 'custom domain';
    }

    /** Only once an admin has added a gateway, and not while the server is installing, suspended or moving. */
    public static function canAccess(): bool
    {
        $server = Filament::getTenant();

        return $server instanceof Server && !$server->isInConflictState() && once(fn () => Gateway::query()->exists()) && parent::canAccess();
    }

    public static function form(Schema $schema): Schema
    {
        /** @var Server $server */
        $server = Filament::getTenant();
        $gateways = Gateway::query()->orderBy('name')->get();
        $ports = $server->allocations->sortBy('port')
            ->mapWithKeys(fn (Allocation $allocation) => [$allocation->port => $allocation->address . ($allocation->notes ? " ({$allocation->notes})" : '')])
            ->all();

        return $schema->components([
            TextInput::make('domain')
                ->required()
                ->maxLength(253)
                ->disabledOn('edit')
                ->placeholder('play.example.com')
                ->helperText('A domain or subdomain you own. You create its DNS record afterwards. For a domain without a subdomain part (example.com), your DNS host must allow a CNAME there (often called ALIAS or flattening), or use the gateway\'s IP address.')
                ->dehydrateStateUsing(fn (?string $state): ?string => CustomDomain::normalise($state))
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail): void {
                    $domain = CustomDomain::normalise((string) $value);
                    if ($domain === null) {
                        $fail('Enter a full domain such as play.example.com, without http:// or a port. Use the xn-- form for international names.');

                        return;
                    }

                    // The gateway must never take over the panel's or a node's own name.
                    $reserved = array_map('strtolower', array_filter([
                        parse_url((string) config('app.url'), PHP_URL_HOST),
                        ...Gateway::query()->pluck('address')->all(),
                        ...Node::query()->pluck('fqdn')->all(),
                    ]));
                    if (in_array($domain, $reserved, true)) {
                        $fail('That name belongs to the panel itself.');
                    } elseif (CustomDomain::query()->where('domain', $domain)->exists()) {
                        $fail('That domain is already used on this panel.');
                    }
                }),
            Select::make('gateway_id')
                ->label('Gateway')
                ->required()
                ->disabledOn('edit')
                ->selectablePlaceholder(false)
                ->options($gateways->mapWithKeys(fn (Gateway $gateway) => [$gateway->id => "{$gateway->name} ({$gateway->address})"])->all())
                ->default($gateways->first()?->id)
                ->in($gateways->pluck('id')->all()),
            Select::make('port')
                ->label('Forwards to')
                ->required()
                ->selectablePlaceholder(false)
                ->options($ports)
                ->default($server->allocation?->port)
                ->in(array_keys($ports))
                ->helperText('The server port that visitors reach. It must serve a website (HTTP), such as a live map or a web panel; the gateway adds HTTPS in front of it.'),
        ]);
    }

    /** Checks the DNS, pushes the gateway, and tells the user what is left to do. */
    public static function checkAndPush(CustomDomain $domain): void
    {
        $dnsOk = $domain->checkDns();
        $error = app(Caddy::class)->push($domain->gateway);
        $record = Gateway::dnsRecord($domain->gateway->address);

        $notification = match (true) {
            !$dnsOk => Notification::make()->warning()->title("Waiting for DNS for {$domain->domain}")
                ->body("Create a {$record['type']} record for {$domain->domain} with the value {$record['value']}" . ($domain->verified_at ? '' : ', and a TXT record ' . CustomDomain::TXT . ".{$domain->domain} with the value {$domain->token}, which proves the domain is yours") . '. The domain goes live within ten minutes of the records showing up, or press Check DNS.'),
            $error !== null => Notification::make()->danger()->title('The gateway could not be updated')
                ->body('Your domain is saved. The panel admin can see what went wrong on the Central Gateways page.'),
            $domain->targetAllocation() === null => Notification::make()->danger()->title("Port {$domain->port} is no longer on this server")
                ->body('Edit the domain and pick another port.'),
            default => Notification::make()->success()->title("{$domain->domain} is live")
                ->body('The gateway is getting its HTTPS certificate, which can take a minute.'),
        };

        $notification->send();
    }

    private static function status(CustomDomain $domain): string
    {
        return match (true) {
            !$domain->dns_ok => 'Waiting for DNS',
            $domain->targetAllocation() === null => 'Port missing',
            filled($domain->gateway->push_error) => 'Gateway not updated',
            default => 'Live',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['gateway', 'server.allocations']))
            ->columns([
                TextColumn::make('domain')->fontFamily('mono'),
                TextColumn::make('port')
                    ->label('Forwards to')
                    ->state(fn (CustomDomain $domain): string => $domain->targetAllocation()?->address ?? "Port {$domain->port}"),
                TextColumn::make('dns_record')
                    ->label('DNS record to create')
                    ->state(fn (CustomDomain $domain): string => implode(' ', Gateway::dnsRecord($domain->gateway->address)))
                    ->description(fn (CustomDomain $domain): string => "Name: {$domain->domain}")
                    ->fontFamily('mono')
                    ->copyable()
                    ->copyableState(fn (CustomDomain $domain): string => $domain->gateway->address),
                TextColumn::make('token')
                    ->label('TXT record to create')
                    ->description(fn (CustomDomain $domain): string => 'Name: ' . CustomDomain::TXT . ".{$domain->domain}")
                    ->fontFamily('mono')
                    ->copyable(),
                TextColumn::make('status')
                    ->badge()
                    ->state(fn (CustomDomain $domain): string => self::status($domain))
                    ->color(fn (string $state): string => match ($state) {
                        'Live' => 'success',
                        'Waiting for DNS' => 'warning',
                        default => 'danger',
                    })
                    ->description(fn (CustomDomain $domain): ?string => match (self::status($domain)) {
                        'Waiting for DNS' => ($domain->verified_at ? '' : 'TXT record not seen yet. ') . 'Checked ' . $domain->dns_checked_at?->diffForHumans(),
                        'Port missing' => "Port {$domain->port} is no longer on this server; edit the domain",
                        'Gateway not updated' => 'The panel admin can see why',
                        default => null,
                    }),
            ])
            ->recordActions([
                Action::make('check')
                    ->label('Check DNS')
                    ->tooltip('Check the DNS record again')
                    ->icon('tabler-refresh')
                    ->authorize(fn (CustomDomain $record): bool => (bool) user()?->can('update', $record))
                    ->action(fn (CustomDomain $record) => self::checkAndPush($record)),
                EditAction::make()->after(fn (CustomDomain $record) => self::checkAndPush($record)),
                DeleteAction::make()->after(fn (CustomDomain $record) => app(Caddy::class)->push($record->gateway)),
            ])
            ->toolbarActions([
                CreateAction::make('new')
                    ->hiddenLabel()
                    ->icon('tabler-world-plus')
                    ->tooltip('Add a custom domain')
                    ->createAnother(false)
                    ->successNotificationTitle(null)
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'server_id' => Filament::getTenant()->getKey()])
                    ->after(fn (CustomDomain $record) => self::checkAndPush($record)),
            ])
            ->emptyStateHeading('No custom domains')
            ->emptyStateDescription('Use your own domain for a website this server runs, such as a live map. Point its DNS at the gateway once, and add a TXT record that proves it is yours; it keeps working if the server moves to another node.');
    }

    public static function getPages(): array
    {
        return ['index' => ListCustomDomains::route('/')];
    }
}
