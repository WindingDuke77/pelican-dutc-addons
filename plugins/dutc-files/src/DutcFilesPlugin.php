<?php

namespace WindingDuke77\DutcFiles;

use App\Contracts\Plugins\HasPluginSettings;
use App\Helpers\ProcessEnv;
use App\Traits\EnvironmentWriterTrait;
use Filament\Contracts\Plugin;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use WindingDuke77\DutcFiles\Filament\Server\Pages\DiskUsePage;
use WindingDuke77\DutcFiles\Filament\Server\Pages\SearchText;
use WindingDuke77\DutcFiles\Filament\Server\Pages\TrashPage;

class DutcFilesPlugin implements HasPluginSettings, Plugin
{
    use EnvironmentWriterTrait;

    /** Settings form field => the .env key config/dutc-files.php reads it from. */
    private const SETTINGS = [
        'trash' => 'DUTC_FILES_TRASH',
        'trash_days' => 'DUTC_FILES_TRASH_DAYS',
        'git' => 'DUTC_FILES_GIT',
        'quick_access' => 'DUTC_FILES_QUICK_ACCESS',
        'folder_tree' => 'DUTC_FILES_FOLDER_TREE',
        'upload_folder' => 'DUTC_FILES_UPLOAD_FOLDER',
        'hidden_files' => 'DUTC_FILES_HIDDEN_FILES',
        'sftp_details' => 'DUTC_FILES_SFTP_DETAILS',
        'text_search' => 'DUTC_FILES_TEXT_SEARCH',
        'save_check' => 'DUTC_FILES_SAVE_CHECK',
        'history' => 'DUTC_FILES_HISTORY',
        'disk_use' => 'DUTC_FILES_DISK_USE',
    ];

    public function getId(): string
    {
        return 'dutc-files';
    }

    public function register(Panel $panel): void
    {
        if ($panel->getId() === 'server') {
            $panel->pages([TrashPage::class, SearchText::class, DiskUsePage::class]);
        }
    }

    public function boot(Panel $panel): void {}

    public function getSettingsFormData(): array
    {
        return collect(self::SETTINGS)->mapWithKeys(fn (string $env, string $key) => [$key => config("dutc-files.$key")])->all();
    }

    public function getSettingsForm(): array
    {
        return [
            Section::make('Trash')
                ->columns()
                ->schema([
                    Toggle::make('trash')->label('Deleting moves files to a trash first')->live()
                        ->helperText('Off: the file manager deletes straight away, as Pelican does. Files already in the trash can still be restored.'),
                    TextInput::make('trash_days')->label('Days files stay in the trash')->numeric()->integer()->minValue(1)->maxValue(90)->required()
                        ->visible(fn (Get $get): bool => (bool) $get('trash')),
                ]),
            Section::make('File manager extras')
                ->description('A part that is off is not shown; the rest of the file manager works as usual.')
                ->columns()
                ->schema([
                    Toggle::make('git')->label('Git clone and pull'),
                    Toggle::make('quick_access')->label('Stars and the Quick Access box'),
                    Toggle::make('folder_tree')->label('Folder tree'),
                    Toggle::make('upload_folder')->label('Upload folder'),
                    Toggle::make('hidden_files')->label('Hidden files switch'),
                    Toggle::make('sftp_details')->label('SFTP Details'),
                    Toggle::make('text_search')->label('Search text inside files'),
                    Toggle::make('save_check')->label('Check before save')
                        ->helperText('Saving a .json, .yml or .yaml file that does not parse asks first, and names the mistake.'),
                    Toggle::make('history')->label('File history')
                        ->helperText('Keeps the last 10 versions of each file saved in the editor, with Restore.'),
                    Toggle::make('disk_use')->label('Disk use')
                        ->helperText('Lists the biggest folders and files under a folder.'),
                ]),
        ];
    }

    public function saveSettings(array $data): void
    {
        $values = [];
        foreach (self::SETTINGS as $field => $env) {
            $value = $data[$field] ?? null;
            $values[$env] = $field === 'trash_days'
                ? (string) max(1, min(90, (int) ($value ?: config('dutc-files.trash_days', 7))))
                : ($value ? 'true' : 'false');
        }

        // A value the server environment sets (Docker) cannot be changed in .env, so it is named instead.
        $locked = array_keys(array_diff_key($values, ProcessEnv::except($values)));
        if ($writable = ProcessEnv::except($values)) {
            $this->writeToEnvironment($writable);
        }

        Notification::make()
            ->title('Settings saved')
            ->body($locked ? 'Set by the server environment, so not changed here: ' . implode(', ', $locked) : null)
            ->status($locked ? 'warning' : 'success')
            ->send();
    }
}
