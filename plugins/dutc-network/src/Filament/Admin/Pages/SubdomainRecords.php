<?php

namespace WindingDuke77\DutcNetwork\Filament\Admin\Pages;

use App\Filament\Admin\Resources\Eggs\EggResource;
use App\Models\Egg;
use BackedEnum;
use Boy132\Subdomains\Enums\SRVServiceType;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use WindingDuke77\DutcNetwork\Models\SubdomainRule;
use WindingDuke77\DutcNetwork\Subdomains\PairedRecords;

/** One dropdown per egg for the DNS records its subdomains get, so users never have to pick a record type. */
class SubdomainRecords extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'subdomain-records';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-world-www';

    protected string $view = 'dutc-network::table-page';

    public static function getNavigationLabel(): string
    {
        return 'Subdomain Records';
    }

    public static function getNavigationGroup(): ?string
    {
        return EggResource::getNavigationGroup();
    }

    public function getTitle(): string
    {
        return 'Subdomain Records';
    }

    public function getSubheading(): ?string
    {
        return 'The DNS records a new subdomain gets, by egg. Users only type a name. Existing subdomains change the next time they are saved.';
    }

    /** Only with the official Subdomains plugin installed, for admins who may edit eggs. */
    public static function canAccess(): bool
    {
        return PairedRecords::subdomainsEnabled() && (bool) user()?->can('update egg');
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [
            SubdomainRule::AUTO => 'Automatic: A, plus SRV when the egg has an SRV feature',
            'address' => 'A only (players add the port themselves)',
        ];

        foreach (SRVServiceType::cases() as $service) {
            $options["srv:{$service->value}"] = "A + SRV for {$service->getLabel()} ({$service->value})";
        }

        $options['cname'] = 'CNAME to the node\'s subdomain target';

        return $options;
    }

    /** @var Collection<int, string>|null saved rules by egg id, read once per request and again after a change */
    private ?Collection $rules = null;

    private function rule(Egg $egg): string
    {
        $this->rules ??= SubdomainRule::query()->pluck('records', 'egg_id');

        return $this->rules[$egg->id] ?? SubdomainRule::AUTO;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Egg::query())
            ->defaultSort('name')
            ->paginated([25, 50, 100])
            ->columns([
                TextColumn::make('name')->label('Egg')->searchable()->sortable(),
                TextColumn::make('dutc_srv_feature')
                    ->label('SRV feature on the egg')
                    ->state(fn (Egg $egg): string => collect(SRVServiceType::cases())
                        ->first(fn (SRVServiceType $service) => in_array('srv-' . strtolower($service->name), $egg->features ?? [], true))
                        ?->getLabel() ?? 'None')
                    ->color('gray'),
                SelectColumn::make('dutc_records')
                    ->label('Records for new subdomains')
                    ->options(self::options())
                    ->selectablePlaceholder(false)
                    ->state(fn (Egg $egg): string => $this->rule($egg))
                    ->disabled(fn (): bool => !user()?->can('update egg'))
                    ->updateStateUsing(function (Egg $egg, ?string $state): string {
                        abort_unless(user()?->can('update egg'), 403);
                        $state = array_key_exists((string) $state, self::options()) ? $state : SubdomainRule::AUTO;

                        if ($state === SubdomainRule::AUTO) {
                            SubdomainRule::query()->where('egg_id', $egg->id)->delete();
                        } else {
                            SubdomainRule::query()->updateOrCreate(['egg_id' => $egg->id], ['records' => $state]);
                        }

                        $this->rules = null;

                        Notification::make()->title("Saved for {$egg->name}")->success()->send();

                        return $state;
                    }),
            ]);
    }
}
