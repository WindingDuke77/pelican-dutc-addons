<?php

namespace WindingDuke77\DutcGames\Filament\Server\Pages;

use App\Enums\SubuserPermission;
use App\Facades\Activity;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Throwable;
use WindingDuke77\DutcGames\Models\Run;
use WindingDuke77\DutcGames\Services\FiveM;

/** FiveM: pick an FXServer build and install it in place of the current one. */
class FiveMVersions extends GamePage
{
    protected static string $tool = 'fivem';

    protected static ?string $slug = 'fivem-versions';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-versions';

    protected static ?string $navigationLabel = 'FiveM Version';

    public function getTitle(): string
    {
        return 'FiveM Version';
    }

    public function getSubheading(): string
    {
        $run = Run::for($this->server()->id, 'fivem');
        $current = $run?->data['build'] ?? null;

        return 'Stop the server, then pick a build to install. Only the ' . config('dutc-games.fivem.folder', 'alpine') . ' folder is replaced; resources, server.cfg and txData stay as they are.'
            . ($current ? " Installed from this page: build {$current}, " . $run->finished_at?->diffForHumans() . '.' : '')
            . ' Reinstalling the server goes back to the version set on the Startup page.';
    }

    private function canInstall(): bool
    {
        return $this->can(SubuserPermission::FileCreate, SubuserPermission::FileDelete);
    }

    private function install(string $url, int $build = 0): string
    {
        app(FiveM::class)->install($this->server(), $url);
        $url = (string) FiveM::buildUrl($url);
        $build = $build ?: FiveM::buildNumber($url);
        Run::finish($this->server()->id, 'fivem', ['build' => $build ?: null, 'url' => $url]);
        Activity::event('server:file.pull')->property(['directory' => '/', 'url' => $url, 'fivem_build' => $build])->log();

        return 'Installed ' . ($build ? "build $build" : 'the build') . '. Start the server to use it.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('specific')
                ->label('Install a build by name')
                ->tooltip('Install a build by name')
                ->icon('tabler-download')
                ->modalHeading('Install a specific build')
                ->modalDescription('For a build that is not in the list. Stop the server first.')
                ->authorize(fn () => $this->canInstall())
                ->schema([
                    TextInput::make('build')
                        ->label('Build')
                        ->placeholder('38435-5c3065c261fb3ba82032fee6803f247198fec221')
                        ->helperText('The full link to its fx.tar.xz from Cfx.re, or the folder name of an older build (number, dash, 40 letters and digits).')
                        ->required()
                        ->rule(fn () => function (string $attribute, $value, $fail) {
                            if (!FiveM::buildUrl((string) $value)) {
                                $fail('That is not a FiveM Linux build from Cfx.re.');
                            }
                        }),
                ])
                ->action(fn (array $data) => $this->attempt(fn () => $this->install((string) $data['build']), 'Could not install that build')),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (int|string $page, int|string $recordsPerPage) {
                try {
                    $rows = app(FiveM::class)->builds();
                } catch (Throwable $exception) {
                    report($exception);
                    $rows = [];
                }

                return static::page(collect($rows)->keyBy('build')->all(), $page, $recordsPerPage);
            })
            ->columns([
                TextColumn::make('build')->label('Build'),
                TextColumn::make('labels')->label('Channel')->badge()->placeholder('Older build'),
            ])
            ->recordActions([
                Action::make('install')
                    ->label('Install')
                    ->icon('tabler-download')
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record) => "Install build {$record['build']}?")
                    ->modalDescription('The server must be stopped. The download can take a minute or two.')
                    ->authorize(fn () => $this->canInstall())
                    ->action(fn (array $record) => $this->attempt(fn () => $this->install($record['url'], (int) $record['build']), 'Could not install that build')),
            ])
            ->emptyStateHeading('Could not get the list of builds')
            ->emptyStateDescription('Cfx.re did not answer. Try again in a minute, or install a build by name.')
            ->emptyStateIcon('tabler-versions');
    }
}
