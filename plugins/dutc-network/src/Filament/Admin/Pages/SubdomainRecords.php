<?php

namespace WindingDuke77\DutcNetwork\Filament\Admin\Pages;

use App\Filament\Admin\Resources\Eggs\EggResource;
use App\Models\Egg;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use WindingDuke77\DutcNetwork\Models\SubdomainRule;
use WindingDuke77\DutcNetwork\Subdomains\Records;

/**
 * One dropdown per egg for the DNS records its subdomains get, so users never have to pick a record type, and an
 * editor for an egg's own records with placeholders such as {$host_ip} and {$port}.
 */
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
        return 'The DNS records a subdomain gets, by egg. Users only type a name. Pick a preset, or Edit records to set each record yourself with placeholders such as {$host_ip} and {$port}.';
    }

    /** For admins who may edit eggs. */
    public static function canAccess(): bool
    {
        return (bool) user()?->can('update egg');
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [
            SubdomainRule::AUTO => 'Automatic: A, plus SRV when the egg has an SRV feature',
            'address' => 'A only (players add the port themselves)',
        ];

        foreach (Records::SERVICES as [$service, $game]) {
            $options["srv:$service"] = "A + SRV for $game ($service)";
        }

        $options['cname'] = 'CNAME to the node\'s address';
        $options[SubdomainRule::CUSTOM] = 'Custom records (Edit records)';

        return $options;
    }

    /** @var Collection<int, SubdomainRule>|null saved rules by egg id, read once per request and again after a change */
    private ?Collection $rules = null;

    private function rule(Egg $egg): string
    {
        return $this->saved($egg)?->records ?? SubdomainRule::AUTO;
    }

    private function saved(Egg $egg): ?SubdomainRule
    {
        $this->rules ??= SubdomainRule::query()->get()->keyBy('egg_id');

        return $this->rules->get($egg->id);
    }

    /** @return list<array<string, mixed>> the egg's custom records, or what its current choice makes, to start editing from */
    private function templatesFor(Egg $egg): array
    {
        $saved = array_values((array) ($this->saved($egg)?->templates ?? []));
        $rule = $this->rule($egg);

        return $saved ?: Records::presetTemplates($rule === SubdomainRule::CUSTOM ? SubdomainRule::AUTO : $rule, Records::serviceFor($egg));
    }

    private static function placeholderHelp(): HtmlString
    {
        $rows = collect(Records::PLACEHOLDERS)
            ->put('port_2', 'the server\'s other ports, lowest first: {$port_2}, {$port_3}...')
            ->put('env.NAME', 'a startup variable, for example {$env.QUERY_PORT}')
            ->map(fn (string $what, string $key) => '<li><code>' . e('{$' . $key . '}') . '</code> ' . e($what) . '</li>')
            ->implode('');

        return new HtmlString(
            '<p>' . e('Every name must be {$subdomain} or end in .{$subdomain}. Existing subdomains change when Write records again is pressed in Admin, Subdomains, or when the server\'s port or egg changes.') . '</p>'
            . '<ul style="margin-top: 0.5rem; columns: 2; column-gap: 2rem; list-style: none; padding: 0;">' . $rows . '</ul>'
        );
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
                    ->state(fn (Egg $egg): string => collect(Records::SERVICES)->first(fn (array $s, string $feature) => in_array($feature, $egg->features ?? [], true))[1] ?? 'None')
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

                        $templates = $this->saved($egg)?->templates;
                        if ($state === SubdomainRule::CUSTOM && !$templates) {
                            // Custom starts as a copy of what the egg makes now, ready to edit.
                            $templates = $this->templatesFor($egg);
                        }

                        // Custom records are kept when switching to a preset, so switching back restores them.
                        if ($state === SubdomainRule::AUTO && !$templates) {
                            SubdomainRule::query()->where('egg_id', $egg->id)->delete();
                        } else {
                            SubdomainRule::query()->updateOrCreate(['egg_id' => $egg->id], ['records' => $state, 'templates' => $templates]);
                        }

                        $this->rules = null;

                        Notification::make()->title("Saved for {$egg->name}")->success()->send();

                        return $state;
                    }),
            ])
            ->recordActions([
                Action::make('dutc_edit_records')
                    ->label('Edit records')
                    ->icon('tabler-edit')
                    ->visible(fn (): bool => (bool) user()?->can('update egg'))
                    ->modalHeading(fn (Egg $egg): string => "DNS records for {$egg->name}")
                    ->modalDescription(self::placeholderHelp())
                    ->modalWidth('5xl')
                    ->fillForm(fn (Egg $egg): array => ['records' => $this->templatesFor($egg)])
                    ->schema([
                        Repeater::make('records')
                            ->hiddenLabel()
                            ->columns(6)
                            ->addActionLabel('Add record')
                            ->reorderable(false)
                            ->itemLabel(fn (array $state): string => trim(($state['type'] ?? '') . ' ' . ($state['name'] ?? '')))
                            ->schema([
                                Select::make('type')
                                    ->options(array_combine(Records::TYPES, Records::TYPES))
                                    ->required()
                                    ->live()
                                    ->columnSpan(1),
                                TextInput::make('name')
                                    ->default('{$subdomain}')
                                    ->required()
                                    ->columnSpan(5),
                                TextInput::make('content')
                                    ->placeholder('{$host_ip}')
                                    ->helperText('A: an IPv4 address, AAAA: an IPv6 address, CNAME: a host name, TXT: any text.')
                                    ->visible(fn (Get $get): bool => $get('type') !== 'SRV')
                                    ->columnSpan(6),
                                TextInput::make('priority')->numeric()->default(0)->minValue(0)->maxValue(65535)
                                    ->visible(fn (Get $get): bool => $get('type') === 'SRV')->columnSpan(1),
                                TextInput::make('weight')->numeric()->default(0)->minValue(0)->maxValue(65535)
                                    ->visible(fn (Get $get): bool => $get('type') === 'SRV')->columnSpan(1),
                                TextInput::make('port')->default('{$port}')
                                    ->visible(fn (Get $get): bool => $get('type') === 'SRV')->columnSpan(1),
                                TextInput::make('target')->default('{$subdomain}')
                                    ->visible(fn (Get $get): bool => $get('type') === 'SRV')->columnSpan(3),
                            ]),
                    ])
                    ->action(function (Egg $egg, array $data, Action $action): void {
                        abort_unless(user()?->can('update egg'), 403);

                        // Only the fields each type uses, so a type changed halfway leaves nothing behind.
                        $templates = array_map(fn (array $record): array => array_intersect_key($record, array_flip(
                            ($record['type'] ?? '') === 'SRV' ? ['type', 'name', 'priority', 'weight', 'port', 'target'] : ['type', 'name', 'content']
                        )), array_values($data['records'] ?? []));

                        if ($errors = Records::templateErrors($templates)) {
                            Notification::make()->title('Not saved')->body(implode(' ', $errors))->danger()->persistent()->send();
                            $action->halt();
                        }

                        SubdomainRule::query()->updateOrCreate(['egg_id' => $egg->id], ['records' => SubdomainRule::CUSTOM, 'templates' => $templates]);
                        $this->rules = null;

                        Notification::make()->title("Custom records saved for {$egg->name}")->body('New subdomains get them now; existing ones when Write records again is pressed in Admin, Subdomains.')->success()->send();
                    }),
            ]);
    }
}
