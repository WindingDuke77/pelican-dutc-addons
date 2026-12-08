<?php

namespace WindingDuke77\DutcAdmin\Filament\Admin;

use App\Models\ActivityLog;
use App\Models\ActivityLogSubject;
use Filament\Actions\Action;
use Filament\Tables\Contracts\HasTable;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** "Export to CSV" on Admin, Activity: the rows the table shows, with its filters and sort. */
class AuditExport
{
    public const MAX_ROWS = 50000;

    public static function make(): Action
    {
        return Action::make('dutc-audit-export')
            ->label('Export to CSV')
            ->icon('tabler-file-spreadsheet')
            ->color('gray')
            ->tooltip('Downloads the entries the table shows now, with its filters, up to ' . number_format(self::MAX_ROWS))
            ->action(fn (HasTable $livewire): StreamedResponse => response()->streamDownload(function () use ($livewire) {
                // A byte order mark, so spreadsheet apps read the file as UTF-8.
                echo "\xEF\xBB\xBF" . self::csvLine(['Time', 'Event', 'User', 'Email', 'IP', 'Subjects', 'Details']);

                $livewire->getFilteredSortedTableQuery()->with('subjects')->lazy(500)->take(self::MAX_ROWS)
                    ->each(function (ActivityLog $log): void {
                        // The IP is in the details too; Pelican hides both from roles that may not see IPs.
                        $details = collect($log->properties)->when($log->getIp() === null, fn ($properties) => $properties->except('ip'));

                        echo self::csvLine([
                            $log->timestamp?->toIso8601String(),
                            $log->event,
                            $log->actor?->username ?? ($log->actor_id ? '#' . $log->actor_id : 'System'),
                            $log->actor?->email,
                            $log->getIp(), // null unless the viewer may see IPs
                            $log->subjects->map(fn (ActivityLogSubject $s) => class_basename($s->subject_type) . ' #' . $s->subject_id)->unique()->join(', '),
                            json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                        ]);
                    });
            }, 'audit-log-' . now()->format('Y-m-d-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']));
    }

    /** One CSV row. Text a spreadsheet would run as a formula is kept as text. */
    public static function csvLine(array $cells): string
    {
        return implode(',', array_map(function (mixed $cell): string {
            $cell = (string) $cell;
            if ($cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                $cell = "'" . $cell;
            }

            return preg_match('/[",\r\n]/', $cell) ? '"' . str_replace('"', '""', $cell) . '"' : $cell;
        }, $cells)) . "\r\n";
    }
}
