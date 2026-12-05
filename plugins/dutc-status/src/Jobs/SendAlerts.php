<?php

namespace WindingDuke77\DutcStatus\Jobs;

use App\Models\Role;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Mail\Message;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification as Notifications;
use Illuminate\Support\Str;
use Throwable;
use WindingDuke77\DutcStatus\Alerts;
use WindingDuke77\DutcStatus\Models\Page;

/**
 * One message about one page: what went down and what works again. Only the page's id and row labels go on the queue;
 * where to send is read from the page when it runs, so the Discord address is never stored in the queue.
 */
class SendAlerts implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /**
     * @param  list<array{label: string, since: int}>  $down
     * @param  list<array{label: string, for: int}>  $back
     */
    public function __construct(public int $page, public array $down = [], public array $back = []) {}

    /** @return array{discord: ?bool, emails: int, panel: int} what went out, for the test button */
    public function handle(): array
    {
        $page = Page::query()->with('user')->find($this->page);
        $alerts = $page?->alerts ?? [];
        $done = ['discord' => null, 'emails' => 0, 'panel' => 0];
        if (!$page) {
            return $done;
        }
        [$title, $lines, $bad] = $this->message();
        $text = implode("\n", $lines) . "\n" . $page->url();

        $hook = (string) ($alerts['discord'] ?? '');
        if (preg_match(Alerts::DISCORD, $hook)) {
            try {
                // Nobody is pinged, whatever a label says, and a redirect is not followed anywhere else.
                Http::withoutRedirecting()->timeout(8)->post($hook, [
                    'content' => Str::limit("**$page->title: $title**\n$text", 1900),
                    'allowed_mentions' => ['parse' => []],
                ])->throw();
                $done['discord'] = true;
            } catch (Throwable $e) {
                // The error would hold the address, which is a key, so only the answer's number is written down.
                logger()->warning('DUTC Status: a Discord alert was not taken.', ['page' => $page->id, 'status' => $e instanceof RequestException ? $e->response->status() : null]);
                $done['discord'] = false;
            }
        }

        foreach ($this->emails($page, $alerts) as $address) {
            try {
                Mail::raw($text, fn (Message $mail) => $mail->to($address)->subject("$page->title: $title"));
                $done['emails']++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        if (!empty($alerts['panel'])) {
            $people = $this->people($page);
            // Now, not queued: this may be the alert that the queue is down.
            $note = Notification::make()->title("$page->title: $title")->body(implode("\n", $lines))->status($bad ? 'danger' : 'success');
            Notifications::sendNow($people, $note->toDatabase());
            $done['panel'] = $people->count();
        }

        return $done;
    }

    /** @return array{string, list<string>, bool} title, lines and whether something is down */
    private function message(): array
    {
        if (!$this->down && !$this->back) {
            return ['Test', ['A test from the status page. Alerts reach you here.'], false];
        }
        $lines = [
            ...array_map(fn (array $row) => "Down: {$row['label']}", $this->down),
            ...array_map(fn (array $row) => "Working again: {$row['label']}, after " . self::span($row['for']), $this->back),
        ];
        $title = match (true) {
            count($this->down) === 1 && !$this->back => "{$this->down[0]['label']} is down",
            $this->down !== [] => count($this->down) . ' down' . ($this->back ? ', ' . count($this->back) . ' working again' : ''),
            count($this->back) === 1 => "{$this->back[0]['label']} works again",
            default => count($this->back) . ' working again',
        };

        return [$title, $lines, $this->down !== []];
    }

    /** @return list<string> the main page's own list; on a person's page, their account's address if they want it */
    private function emails(Page $page, array $alerts): array
    {
        if ($page->isMain()) {
            return array_values(array_filter((array) ($alerts['emails'] ?? []), fn ($address) => filter_var($address, FILTER_VALIDATE_EMAIL)));
        }

        return !empty($alerts['email']) && $page->user?->email ? [$page->user->email] : [];
    }

    /** The owner, or for the main page every admin who may change status pages. */
    private function people(Page $page): Collection
    {
        if (!$page->isMain()) {
            return collect([$page->user])->filter();
        }

        return User::query()->whereHas('roles', fn ($roles) => $roles->where('name', Role::ROOT_ADMIN)
            ->orWhereHas('permissions', fn ($permissions) => $permissions->where('name', 'update dutc_status')))->get();
    }

    private static function span(int $seconds): string
    {
        $minutes = max(1, (int) round($seconds / 60));

        return match (true) {
            $minutes < 60 => $minutes . ' minute' . ($minutes === 1 ? '' : 's'),
            $minutes < 2880 => ($hours = round($minutes / 60, 1)) . ($hours == 1 ? ' hour' : ' hours'),
            default => round($minutes / 1440) . ' days',
        };
    }
}
