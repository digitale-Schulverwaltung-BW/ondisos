<?php
declare(strict_types=1);

namespace Tests\Unit\Utils;

use App\Utils\CodeEditorPhrases;
use PHPUnit\Framework\TestCase;

/**
 * Texts of the code editor's search panel (App\Utils\CodeEditorPhrases).
 */
class CodeEditorPhrasesTest extends TestCase
{
    public function testSearchPanelTextsAreTranslated(): void
    {
        $phrases = CodeEditorPhrases::search();

        $this->assertSame('Suchen', $phrases['Find']);
        $this->assertSame('Alle ersetzen', $phrases['replace all']);
    }

    public function testEveryTextHasAMessage(): void
    {
        foreach (CodeEditorPhrases::search() as $original => $text) {
            $this->assertNotSame($original, $text, "No message for \"$original\"");
        }
    }

    public function testCountPlaceholderIsKept(): void
    {
        $phrases = CodeEditorPhrases::search();

        $this->assertStringContainsString('$', $phrases['replaced $ matches']);
        $this->assertStringContainsString('$', $phrases['replaced match on line $']);
    }
}
