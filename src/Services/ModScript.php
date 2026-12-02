<?php

namespace WindingDuke77\DutcGames\Services;

use App\Enums\ContainerStatus;
use App\Enums\SubuserPermission;
use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use App\Repositories\Daemon\DaemonServerRepository;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WindingDuke77\DutcGames\Games;

/**
 * The install and uninstall steps of a library mod, one step per line. Wings cannot run a shell script inside a
 * server, so the panel does each step itself through the node's file and console calls.
 */
final class ModScript
{
    public const MAX_STEPS = 50;

    /** Step => how many values it takes and the permission the user needs for it. */
    private const STEPS = [
        'download' => [2, SubuserPermission::FileCreate],
        'mkdir' => [1, SubuserPermission::FileCreate],
        'unzip' => [1, SubuserPermission::FileArchive],
        'move' => [2, SubuserPermission::FileUpdate],
        'delete' => [1, SubuserPermission::FileDelete],
        'command' => [1, SubuserPermission::ControlConsole],
    ];

    public const HELP = 'One step per line: download <https address> <path>, unzip <path>, move <from> <to>, mkdir <path>, delete <path>, command <console command>. Paths start in the server folder. Lines starting with # are notes.';

    /**
     * shortcut: values are split on spaces, so a path cannot hold one; add quoting when a mod needs it.
     *
     * @return list<array{step: string, values: list<string>}>
     *
     * @throws InvalidArgumentException naming the line that is wrong
     */
    public static function parse(?string $script): array
    {
        $steps = [];
        foreach (preg_split('/\R/', (string) $script) as $number => $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }

            $fail = fn (string $why) => throw new InvalidArgumentException('Line ' . ($number + 1) . ": $why");
            [$step, $rest] = array_pad(preg_split('/\s+/', $line, 2), 2, '');
            $step = strtolower($step);
            if (!isset(self::STEPS[$step])) {
                $fail("\"$step\" is not a step. Use " . implode(', ', array_keys(self::STEPS)) . '.');
            }

            // A console command is the rest of the line, spaces and all.
            $values = $step === 'command' ? ($rest === '' ? [] : [$rest]) :preg_split('/\s+/', $rest, -1, PREG_SPLIT_NO_EMPTY);
            if (count($values) !== self::STEPS[$step][0]) {
                $fail("$step takes " . self::STEPS[$step][0] . (self::STEPS[$step][0] === 1 ? ' value.' : ' values.'));
            }

            if ($step === 'command') {
                if (preg_match('/[\x00-\x1f]/', $values[0])) {
                    $fail('the command has a character that cannot be sent.');
                }
            } else {
                $paths = $values;
                if ($step === 'download') {
                    $url = array_shift($paths);
                    if (!str_starts_with($url, 'https://') || !filter_var($url, FILTER_VALIDATE_URL)) {
                        $fail('the download address must start with https://');
                    }
                }
                foreach ($paths as $path) {
                    if (!Games::safePath($path)) {
                        $fail("\"$path\" must be a plain path inside the server folder, without \"..\" or a leading slash.");
                    }
                }
            }

            $steps[] = ['step' => $step, 'values' => array_values($values)];
        }

        if (count($steps) > self::MAX_STEPS) {
            throw new InvalidArgumentException('A script can have up to ' . self::MAX_STEPS . ' steps.');
        }

        return $steps;
    }

    /**
     * @param  list<array{step: string, values: list<string>}>  $steps
     * @return list<SubuserPermission>
     */
    public static function permissions(array $steps): array
    {
        $needed = [];
        foreach ($steps as $step) {
            $permission = self::STEPS[$step['step']][1];
            $needed[$permission->value] = $permission;
        }

        return array_values($needed);
    }

    /**
     * shortcut: runs inside the web request, so many big downloads can outlast it; move to a queued job (see Run)
     * when a script needs more than a few minutes.
     *
     * @param  list<array{step: string, values: list<string>}>  $steps
     * @return string a note for the user, empty when there is nothing to add
     *
     * @throws RuntimeException naming the step that failed; the steps before it stay done
     */
    public static function run(Server $server, array $steps): string
    {
        $daemon = Games::daemon($server);
        $running = null;
        $skipped = 0;

        foreach ($steps as $index => ['step' => $step, 'values' => $values]) {
            try {
                if ($step === 'command') {
                    // Only a running server reads its console.
                    $running ??= app(DaemonServerRepository::class)->setServer($server)->getState() === ContainerStatus::Running;
                    if (!$running) {
                        $skipped++;

                        continue;
                    }
                    if ($server->send($values[0])->getStatusCode() >= 400) {
                        throw new RuntimeException('The node refused the command.');
                    }

                    continue;
                }

                self::file($daemon, $step, $values);
            } catch (Throwable $exception) {
                report($exception);

                throw new RuntimeException('Step ' . ($index + 1) . " ($step " . implode(' ', $values) . ') failed.', 0, $exception);
            }
        }

        return $skipped ? ($skipped === 1 ? ' 1 console command was' : " $skipped console commands were") . ' skipped because the server is not running.' : '';
    }

    /** @param list<string> $values */
    private static function file(DaemonFileRepository $daemon, string $step, array $values): void
    {
        $split = fn (string $path) => [dirname($path) === '.' ? '' : dirname($path), basename($path)];

        switch ($step) {
            case 'download':
                [$folder, $name] = $split($values[1]);
                if ($folder !== '') {
                    Games::makeFolders($daemon, $folder);
                }
                $daemon->pull($values[0], "/$folder", ['filename' => $name, 'foreground' => true]);
                break;
            case 'mkdir':
                Games::makeFolders($daemon, $values[0]);
                break;
            case 'unzip':
                [$folder, $name] = $split($values[0]);
                $daemon->decompressFile("/$folder", $name);
                break;
            case 'move':
                $daemon->renameFiles('/', [['from' => $values[0], 'to' => $values[1]]]);
                break;
            case 'delete':
                [$folder, $name] = $split($values[0]);
                $daemon->deleteFiles("/$folder", [$name]);
                break;
        }
    }
}
