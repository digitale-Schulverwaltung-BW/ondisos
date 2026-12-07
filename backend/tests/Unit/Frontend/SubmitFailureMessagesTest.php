<?php
declare(strict_types=1);

namespace Tests\Unit\Frontend;

use Frontend\Services\MessageService;
use PHPUnit\Framework\TestCase;

/**
 * Texts of the failure box (submission stopped by a WAF, proxy or missing connection): messages.php,
 * the defaults in survey-handler-base.js and what the WordPress shortcode passes to the browser.
 */
class SubmitFailureMessagesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../../';

    protected function setUp(): void
    {
        parent::setUp();
        require_once self::ROOT . 'frontend/src/Services/MessageService.php';
    }

    public function testShortcodeTextsContainTheFailureTextsAndTheContactLine(): void
    {
        $texts = MessageService::forSubmitFailure();

        $this->assertSame('Erneut senden', $texts['submit']['retry']);
        $this->assertArrayHasKey('blocked', $texts['submit']);
        $this->assertIsString($texts['contact']['support_text']);
    }

    public function testShortcodeTextsCarryNothingElse(): void
    {
        $this->assertSame(['submit', 'contact'], array_keys(MessageService::forSubmitFailure()));
    }

    public function testEveryTextHasADefaultInTheBrowserCode(): void
    {
        $js = (string)file_get_contents(self::ROOT . 'frontend/public/js/survey-handler-base.js');

        foreach (array_keys(MessageService::forSubmitFailure()['submit']) as $name) {
            $this->assertMatchesRegularExpression('/^\s+' . preg_quote($name, '/') . ': \'/m', $js, "submit.$name");
        }
    }
}
