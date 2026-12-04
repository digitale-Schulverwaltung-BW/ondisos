<?php
declare(strict_types=1);

namespace App\Utils;

use App\Services\MessageService as M;

/**
 * Texts of the code editor's search panel (CodeMirror, @codemirror/search) in the user's language.
 * CodeMirror looks texts up by their English original (EditorState.phrases); this maps each original to a
 * message, so they stay customisable in messages.local.php. Used by form_survey.php and theme_edit.php.
 */
final class CodeEditorPhrases
{
    /** English original in @codemirror/search 6.7 => message key under survey_editor.search */
    private const SEARCH = [
        'Find' => 'find',
        'Replace' => 'replace_field',
        'next' => 'next',
        'previous' => 'previous',
        'all' => 'all',
        'match case' => 'match_case',
        'regexp' => 'regexp',
        'by word' => 'by_word',
        'replace' => 'replace',
        'replace all' => 'replace_all',
        'close' => 'close',
        'current match' => 'current_match',
        'on line' => 'on_line',
        'replaced match on line $' => 'replaced_one',
        'replaced $ matches' => 'replaced_many',
        'Go to line' => 'goto_line',
        'go' => 'go',
    ];

    /**
     * @return array<string, string> English original => translated text
     */
    public static function search(): array
    {
        $phrases = [];
        foreach (self::SEARCH as $original => $key) {
            $phrases[$original] = M::get('survey_editor.search.' . $key, $original);
        }

        return $phrases;
    }
}
