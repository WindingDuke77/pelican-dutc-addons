<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use WindingDuke77\DutcAdmin\Models\RedactionRule;

return new class extends Migration
{
    public function up(): void
    {
        // A rule an admin already has under the same name is left as it is.
        $have = DB::table('dutc_redaction_rules')->pluck('name')->all();

        foreach (RedactionRule::BASIC as $rule) {
            if (!in_array($rule['name'], $have, true)) {
                DB::table('dutc_redaction_rules')->insert($rule + ['created_at' => now(), 'updated_at' => now()]);
            }
        }

        cache()->forget('dutc-admin.redaction-rules');
    }

    public function down(): void
    {
        DB::table('dutc_redaction_rules')->whereIn('name', array_column(RedactionRule::BASIC, 'name'))->delete();
    }
};
