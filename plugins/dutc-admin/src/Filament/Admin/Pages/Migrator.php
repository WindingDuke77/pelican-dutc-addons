<?php

namespace WindingDuke77\DutcAdmin\Filament\Admin\Pages;

use App\Facades\Activity;
use App\Filament\Admin\Resources\ApiKeys\ApiKeyResource;
use App\Models\Egg;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use WindingDuke77\DutcAdmin\Migrator\Importer;
use WindingDuke77\DutcAdmin\Models\Import;

/** Brings users, nodes, eggs and servers over from Pterodactyl or another Pelican panel. */
class Migrator extends Page implements HasSchemas
{
    use InteractsWithForms;

    protected static ?string $slug = 'migrator';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-transfer-in';

    protected string $view = 'dutc-admin::migrator';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<string, int> what the checked file holds */
    public array $preview = [];

    /** @var list<array{id: int, name: string}> */
    public array $eggs = [];

    public static function getNavigationGroup(): ?string
    {
        return ApiKeyResource::getNavigationGroup();
    }

    public static function canAccess(): bool
    {
        // Root Admins only: an import file can make Root Admins and add eggs with any install script.
        return (bool) user()?->isRootAdmin();
    }

    public function getSubheading(): ?string
    {
        return 'Bring users, nodes, eggs and servers over from Pterodactyl (0.7 or 1.x) or another Pelican panel.';
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        $eggOptions = fn () => ['import' => 'Import it from the file'] + Egg::query()->orderBy('name')->pluck('name', 'id')->all();

        return $schema->statePath('data')->components([
            Section::make('1. Export from the old panel')
                ->description('Download the export script, copy it to the old panel\'s machine and run: php dutc-export.php /var/www/pterodactyl > dutc-export.json (use the old panel\'s folder). It only reads. The file holds password hashes: delete every copy once imported.'),
            Section::make('2. Upload the export')->schema([
                FileUpload::make('file')->hiddenLabel()->disk('local')->directory('dutc-migrator')->visibility('private')
                    ->acceptedFileTypes(['application/json', 'text/plain'])->maxSize(51200)
                    ->afterStateUpdated(fn () => [$this->preview, $this->eggs] = [[], []]),
            ]),
            Section::make('3. Match the eggs')
                ->description('Each old egg becomes an egg here. Servers on an egg left empty are skipped.')
                ->visible(fn () => $this->eggs !== [])
                ->columns()
                ->schema(fn () => collect($this->eggs)->map(fn (array $egg) => Select::make('eggs.' . $egg['id'])->label($egg['name'])->options($eggOptions)->placeholder('Leave out')->native(false))->all()),
        ]);
    }

    protected function getHeaderActions(): array
    {
        $ready = fn () => $this->preview !== [];

        return [
            Action::make('script')
                ->label('Download export script')
                ->tooltip('Download export script')
                ->icon('tabler-download')
                ->action(fn (): BinaryFileResponse => response()->download(plugin_path('dutc-admin', 'resources', 'export', 'dutc-export.php'), 'dutc-export.php')),
            Action::make('check')
                ->label('Check file')
                ->tooltip('Check the uploaded file')
                ->icon('tabler-file-search')
                ->action(fn () => $this->check()),
            Action::make('test')
                ->label('Test import')
                ->tooltip('Run the import and undo it, to see what would happen')
                ->icon('tabler-flask')
                ->visible($ready)
                ->action(fn () => $this->import(true)),
            Action::make('import')
                ->label('Import')
                ->tooltip('Import into this panel')
                ->icon('tabler-transfer-in')
                ->color('primary')
                ->visible($ready)
                ->requiresConfirmation()
                ->modalDescription('Users, nodes, ports, eggs and servers are added to this panel. Anything already here is reused or skipped. Nothing is sent to the nodes until you point their Wings at this panel.')
                ->action(fn () => $this->import(false)),
        ];
    }

    public function check(): void
    {
        try {
            // Stores the upload under dutc-migrator/ on the private local disk.
            $file = $this->form->getState()['file'] ?? null;
            $data = $this->load();
        } catch (Throwable $exception) {
            Notification::make()->title('That file cannot be used')->body($exception->getMessage())->danger()->send();

            return;
        }

        $this->preview = Importer::preview($data);
        $this->eggs = collect($data['eggs'])->map(fn (array $egg) => ['id' => (int) $egg['id'], 'name' => (string) $egg['name']])->all();
        $this->form->fill(['file' => $file, 'eggs' => Importer::suggestEggs($data)]);
    }

    public function import(bool $dryRun): void
    {
        abort_unless(static::canAccess(), 403);

        try {
            $data = $this->load();
            $report = (new Importer())->run($data, $this->data['eggs'] ?? [], $dryRun);
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->title($dryRun ? 'The test import failed' : 'The import failed, nothing was changed')->body($exception->getMessage())->danger()->persistent()->send();

            return;
        }

        $summary = collect($report['counts'])->map(fn ($n, $what) => "$n $what")->implode(', ') ?: 'Nothing to import';
        $warnings = array_slice($report['warnings'], 0, 8);

        if (!$dryRun) {
            Import::query()->create(['user_id' => user()?->id, 'source' => (string) ($data['source'] ?? 'unknown'), 'counts' => $report['counts']]);
            Activity::event('admin:migrator.import')->property(['source' => $data['source'] ?? null, 'counts' => $report['counts']])->log();
            // The upload holds password hashes; it is not needed any more.
            Storage::disk('local')->delete($this->path());
            $this->preview = [];
            $this->eggs = [];
            $this->form->fill();
        }

        Notification::make()
            ->title($dryRun ? 'Test import: nothing was kept' : 'Imported')
            ->body($summary . ($warnings ? "\n\n" . implode("\n", $warnings) : ''))
            ->status($warnings ? 'warning' : 'success')
            ->persistent()
            ->send();
    }

    /** @return array<string, mixed> */
    private function load(): array
    {
        $path = $this->path();
        if ($path === '' || !Storage::disk('local')->exists($path)) {
            throw new \RuntimeException('Upload the export file first.');
        }

        return Importer::read((string) Storage::disk('local')->get($path));
    }

    private function path(): string
    {
        $file = $this->form->getRawState()['file'] ?? $this->data['file'] ?? null;
        $file = is_array($file) ? (string) (array_values($file)[0] ?? '') : (string) $file;

        // Only files this page uploaded can be read.
        return str_starts_with($file, 'dutc-migrator/') && !str_contains($file, '..') ? $file : '';
    }

    /** @return \Illuminate\Support\Collection<int, Import> */
    public function imports(): \Illuminate\Support\Collection
    {
        return Import::query()->with('user')->latest()->limit(10)->get();
    }
}
