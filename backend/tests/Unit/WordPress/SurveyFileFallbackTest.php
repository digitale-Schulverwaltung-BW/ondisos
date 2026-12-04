<?php
declare(strict_types=1);

namespace Tests\Unit\WordPress;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The plugin loads a form like the shortcode does (Form_Config_Loader::ensure_with_survey, then SurveySource) and
 * logs the deprecated file fallback with the tenant slug from the plugin settings.
 *
 * The backend is unreachable (refused port), so the bundle comes from the plugin's cache in the uploads folder.
 * Runs in separate processes: WordPress functions and environment variables are global.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class SurveyFileFallbackTest extends TestCase
{
    /** @var array<string, mixed> WordPress options returned by the get_option() stub */
    public static array $options = [];

    public static string $uploads = '';

    private string $dir;
    private string $log;

    protected function setUp(): void
    {
        parent::setUp();
        if (!defined('ABSPATH')) {
            define('ABSPATH', sys_get_temp_dir() . '/');
        }
        require_once __DIR__ . '/wordpress-stubs.php';

        $src = __DIR__ . '/../../../../frontend/src/';
        foreach (['Config/FormConfig', 'Services/BackendApiClient', 'Config/FormBundleCache', 'Config/FormConfigLoader',
                  'Utils/JsonEmbed', 'Config/SurveySource'] as $file) {
            require_once $src . $file . '.php';
        }
        require_once __DIR__ . '/../../../../wordpress-plugin/includes/class-form-config-loader.php';

        $this->dir = sys_get_temp_dir() . '/ondisos-wp-fallback-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        self::$uploads = $this->dir . '/uploads';
        self::$options = ['ondisos_tenant_slug' => 'schule-wp'];
        putenv('BACKEND_API_URL=http://127.0.0.1:9');
        putenv('TENANT_SLUG');

        $this->log = $this->dir . '/php-error.log';
        ini_set('error_log', $this->log);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    /** Put a bundle into the plugin's cache, as an earlier request would have. */
    private function cached(?string $survey, ?string $theme): void
    {
        $cache = new \Frontend\Config\FormBundleCache(self::$uploads . '/ondisos-cache');
        $cache->put('schule-wp', 'bs', 'etag', ['form' => 'bs.json', 'theme' => 'survey_theme.json', 'db' => true], $survey, $theme);
        file_put_contents($this->dir . '/bs.json', '{"from":"file"}');
        file_put_contents($this->dir . '/survey_theme.json', '{"theme":"file"}');
    }

    /** @return list<string> */
    private function fallbackWarnings(): array
    {
        $lines = is_file($this->log) ? file($this->log, FILE_IGNORE_NEW_LINES) : [];
        return array_values(array_filter($lines ?: [], fn(string $l): bool => str_contains($l, 'DEPRECATED file fallback')));
    }

    public function testFileFallbackIsLoggedWithTheTenantSlugOfThePluginSettings(): void
    {
        $this->cached(null, null);

        $this->assertTrue(\Ondisos\Form_Config_Loader::ensure_with_survey('bs'));
        $this->assertSame('{"from":"file"}', \Frontend\Config\SurveySource::survey('bs', $this->dir));
        \Frontend\Config\SurveySource::theme('bs', $this->dir);

        $warnings = $this->fallbackWarnings();
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('form "bs" (tenant "schule-wp")', $warnings[0]);
    }

    public function testNoWarningWhenTheBackendDeliversTheSurvey(): void
    {
        $this->cached('{"from":"backend"}', '{"theme":"backend"}');

        $this->assertTrue(\Ondisos\Form_Config_Loader::ensure_with_survey('bs'));
        $this->assertSame('{"from":"backend"}', \Frontend\Config\SurveySource::survey('bs', $this->dir));
        \Frontend\Config\SurveySource::theme('bs', $this->dir);

        $this->assertSame([], $this->fallbackWarnings());
    }
}
