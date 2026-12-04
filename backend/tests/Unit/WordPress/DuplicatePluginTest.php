<?php
declare(strict_types=1);

namespace Tests\Unit\WordPress;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Two copies of the WordPress plugin (ZIP install plus a symlink to a Git checkout) loaded in one request.
 * Runs in separate processes: the plugin file defines global constants and functions.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class DuplicatePluginTest extends TestCase
{
    private const PLUGIN = __DIR__ . '/../../../../wordpress-plugin/ondisos.php';

    /** @var array<string, list<mixed>> hooks registered by the plugin file, by hook name */
    public static array $hooks = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::$hooks = [];
        if (!defined('ABSPATH')) {
            define('ABSPATH', sys_get_temp_dir() . '/');
        }
        require_once __DIR__ . '/wordpress-stubs.php';
    }

    /** Second copy in another folder, as a symlinked Git checkout would be. */
    private function secondCopy(): string
    {
        $dir = realpath(sys_get_temp_dir()) . '/ondisos-duplicate-' . bin2hex(random_bytes(4));
        mkdir($dir);
        copy(self::PLUGIN, $dir . '/ondisos.php');

        return $dir . '/ondisos.php';
    }

    public function testSecondCopyLoadsWithoutFatalError(): void
    {
        include self::PLUGIN;
        include $this->secondCopy();

        $this->assertSame(realpath(self::PLUGIN), realpath(ONDISOS_PLUGIN_FILE));
    }

    public function testSecondCopyRefusesActivation(): void
    {
        include self::PLUGIN;
        $second = $this->secondCopy();
        include $second;

        $this->assertArrayHasKey('activation:' . $second, self::$hooks);
        try {
            (self::$hooks['activation:' . $second][0])();
            $this->fail('Activation of the second copy was not refused');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('doppelt installiert', $e->getMessage());
        }
    }

    public function testNoticeNamesBothFolders(): void
    {
        include self::PLUGIN;
        $second = $this->secondCopy();
        include $second;

        ob_start();
        foreach (self::$hooks['admin_notices'] ?? [] as $callback) {
            $callback();
        }
        $html = (string)ob_get_clean();

        $this->assertStringContainsString(dirname(ONDISOS_PLUGIN_FILE), $html);
        $this->assertStringContainsString(dirname($second), $html);
    }

    public function testSingleCopyRegistersNoDuplicateNotice(): void
    {
        include self::PLUGIN;

        $this->assertArrayNotHasKey('admin_notices', self::$hooks);
    }
}
