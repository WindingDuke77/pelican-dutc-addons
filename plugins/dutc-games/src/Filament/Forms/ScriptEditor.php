<?php

namespace WindingDuke77\DutcGames\Filament\Forms;

use App\Filament\Components\Forms\Fields\MonacoEditor;

/** Pelican's code editor, small, and safe to show more than once: two of its own on one page freeze it. */
class ScriptEditor extends MonacoEditor
{
    protected string $view = 'dutc-games::script-editor';
}
