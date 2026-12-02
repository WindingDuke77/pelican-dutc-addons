<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Each mod's download address becomes the same download in bash, then the old columns go. */
    public function up(): void
    {
        $quote = fn (string $value): string => "'" . str_replace("'", "'\\''", $value) . "'";
        // Version 1.0.5 had its own step words; they are kept as notes for the admin to write again in bash.
        $notes = fn (?string $steps): string => trim((string) $steps) === '' ? '' : "\n# Steps from DUTC Games 1.0.5, write them again in bash:\n" . preg_replace('/^/m', '# ', trim(str_replace("\r", '', $steps))) . "\n";
        $head = "#!/bin/bash\nset -euo pipefail\ncd /mnt/server\n\n";

        foreach (DB::table('dutc_mods')->get() as $mod) {
            $file = './' . trim($mod->folder, '/') . '/' . $mod->file_name;
            DB::table('dutc_mods')->where('id', $mod->id)->update([
                'install_script' => $head . 'mkdir -p ' . $quote(dirname($file)) . "\ncurl -fsSL -o " . $quote($file) . ' ' . $quote($mod->download_url) . "\n" . $notes($mod->install_script),
                'uninstall_script' => $head . 'rm -f ' . $quote($file) . "\n" . $notes($mod->uninstall_script),
            ]);
        }

        Schema::table('dutc_mods', fn (Blueprint $table) => $table->dropColumn(['download_url', 'file_name', 'folder']));
    }

    public function down(): void
    {
        Schema::table('dutc_mods', function (Blueprint $table) {
            $table->string('download_url', 1024)->default('');
            $table->string('file_name')->default('');
            $table->string('folder')->default('mods');
        });
    }
};
