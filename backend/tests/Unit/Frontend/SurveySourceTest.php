<?php
declare(strict_types=1);

namespace Tests\Unit\Frontend;

use PHPUnit\Framework\TestCase;

class SurveySourceTest extends TestCase
{
    private string $dir;
    private string $log;
    private string|false $previousLog = false;

    protected function setUp(): void
    {
        $base = __DIR__ . '/../../../../frontend/src/';
        require_once $base . 'Config/FormConfig.php';
        require_once $base . 'Services/BackendApiClient.php';
        require_once $base . 'Config/FormBundleCache.php';
        require_once $base . 'Config/FormConfigLoader.php';
        require_once $base . 'Utils/JsonEmbed.php';
        require_once $base . 'Config/SurveySource.php';

        \Frontend\Config\FormConfig::load([]);
        \Frontend\Config\FormConfigLoader::reset();
        \Frontend\Config\SurveySource::reset();

        $this->dir = sys_get_temp_dir() . '/ondisos-surveys-' . bin2hex(random_bytes(4));
        mkdir($this->dir);

        // error_log() into a file of this test, so the deprecation warning can be checked
        $this->log = $this->dir . '/php-error.log';
        $this->previousLog = ini_set('error_log', $this->log);
    }

    protected function tearDown(): void
    {
        if ($this->previousLog !== false) {
            ini_set('error_log', $this->previousLog);
        }
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        \Frontend\Config\FormConfigLoader::reset();
    }

    /** Lines of the PHP error log written during this test that announce the file fallback. */
    private function fallbackWarnings(): array
    {
        $lines = is_file($this->log) ? file($this->log, FILE_IGNORE_NEW_LINES) : [];
        return array_values(array_filter($lines ?: [], fn(string $l): bool => str_contains($l, 'DEPRECATED file fallback')));
    }

    /** Load a form the way index.php does, with a fake backend answer. */
    private function load(array $config, ?string $survey, ?string $theme, string $tenant = 't'): void
    {
        $client = new class('http://x', $tenant, 's', $config, $survey, $theme) extends \Frontend\Services\BackendApiClient {
            public function __construct(string $u, string $t, string $s, private array $c, private ?string $sv, private ?string $th)
            {
                parent::__construct($u, $t, $s);
            }

            public function fetchFormBundle(string $formKey, string $tenantSlug, ?string $etag = null): array
            {
                return ['status' => 'ok', 'config' => $this->c, 'survey_json' => $this->sv, 'theme_json' => $this->th, 'etag' => null];
            }
        };
        $cache = new \Frontend\Config\FormBundleCache($this->dir . '/cache');
        $this->assertTrue(\Frontend\Config\FormConfigLoader::ensureWithSurvey('bs', $client, $tenant, $cache));
    }

    public function testBackendSurveyIsPreferredOverTheFile(): void
    {
        file_put_contents($this->dir . '/bs.json', '{"from":"file"}');
        $this->load(['form' => 'bs.json', 'theme' => 'survey_theme.json'], '{"from":"backend"}', '{"theme":"backend"}');

        $this->assertSame('{"from":"backend"}', \Frontend\Config\SurveySource::survey('bs', $this->dir));
        $this->assertSame('{"theme":"backend"}', \Frontend\Config\SurveySource::theme('bs', $this->dir));
    }

    public function testFallsBackToFilesWhenTheBackendHasNone(): void
    {
        file_put_contents($this->dir . '/bs.json', '{"from":"file"}');
        file_put_contents($this->dir . '/survey_theme.json', '{"theme":"file"}');
        $this->load(['form' => 'bs.json', 'theme' => 'survey_theme.json'], null, null);

        $this->assertSame('{"from":"file"}', \Frontend\Config\SurveySource::survey('bs', $this->dir));
        $this->assertSame('{"theme":"file"}', \Frontend\Config\SurveySource::theme('bs', $this->dir));
    }

    public function testFileFallbackIsLoggedWithFormAndTenant(): void
    {
        file_put_contents($this->dir . '/bs.json', '{"secret":"inhalt"}');
        $this->load(['form' => 'bs.json'], null, null, 'schule-x');

        \Frontend\Config\SurveySource::survey('bs', $this->dir);

        $warnings = $this->fallbackWarnings();
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('"bs"', $warnings[0]);
        $this->assertStringContainsString('"schule-x"', $warnings[0]);
        $this->assertStringContainsString('3.3', $warnings[0]);
        $this->assertStringNotContainsString('inhalt', $warnings[0], 'no survey content in the log');
    }

    public function testFileFallbackIsLoggedOnlyOncePerFormAndRequest(): void
    {
        file_put_contents($this->dir . '/bs.json', '{"from":"file"}');
        file_put_contents($this->dir . '/survey_theme.json', '{"theme":"file"}');
        $this->load(['form' => 'bs.json', 'theme' => 'survey_theme.json'], null, null);

        \Frontend\Config\SurveySource::survey('bs', $this->dir);
        \Frontend\Config\SurveySource::theme('bs', $this->dir);
        \Frontend\Config\SurveySource::decoded('bs', $this->dir);

        $this->assertCount(1, $this->fallbackWarnings());
    }

    public function testThemeFromFileIsLoggedEvenIfTheSurveyComesFromTheBackend(): void
    {
        file_put_contents($this->dir . '/survey_theme.json', '{"theme":"file"}');
        $this->load(['form' => 'bs.json', 'theme' => 'survey_theme.json'], '{"from":"backend"}', null);

        \Frontend\Config\SurveySource::survey('bs', $this->dir);
        \Frontend\Config\SurveySource::theme('bs', $this->dir);

        $warnings = $this->fallbackWarnings();
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('theme of form "bs"', $warnings[0]);
    }

    public function testNoWarningWhenTheBackendDeliversSurveyAndTheme(): void
    {
        file_put_contents($this->dir . '/bs.json', '{"from":"file"}');
        file_put_contents($this->dir . '/survey_theme.json', '{"theme":"file"}');
        $this->load(['form' => 'bs.json', 'theme' => 'survey_theme.json'], '{"from":"backend"}', '{"theme":"backend"}');

        \Frontend\Config\SurveySource::survey('bs', $this->dir);
        \Frontend\Config\SurveySource::theme('bs', $this->dir);

        $this->assertSame([], $this->fallbackWarnings());
    }

    public function testNoWarningWhenNoThemeFileIsThere(): void
    {
        $this->load(['form' => 'bs.json', 'theme' => 'gibtsnicht.json'], '{"from":"backend"}', null);

        $this->assertSame('{}', \Frontend\Config\SurveySource::theme('bs', $this->dir));
        $this->assertSame([], $this->fallbackWarnings());
    }

    public function testMissingThemeIsEmptyObjectButMissingSurveyIsAnError(): void
    {
        $this->load(['form' => 'bs.json', 'theme' => 'gibtsnicht.json'], null, null);

        $this->assertSame('{}', \Frontend\Config\SurveySource::theme('bs', $this->dir));
        $this->expectException(\RuntimeException::class);
        \Frontend\Config\SurveySource::survey('bs', $this->dir);
    }

    /** @return array<string,array{0:string}> */
    public static function badNames(): array
    {
        return ['traversal' => ['../secret.json'], 'subdir' => ['a/b.json'], 'absolute' => ['/etc/passwd.json'], 'php' => ['x.php'],
                'hidden' => ['.hidden.json'], 'no ext' => ['bs'], 'newline' => ["bs.json\n"], 'null byte' => ["bs.json\0.php"]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badNames')]
    public function testFileFallbackRejectsNamesThatAreNotPlainFileNames(string $name): void
    {
        file_put_contents($this->dir . '/secret.json', '{"secret":1}');
        file_put_contents(dirname($this->dir) . '/secret.json', '{"outside":1}');
        $this->load(['form' => $name, 'theme' => $name], null, null);

        try {
            \Frontend\Config\SurveySource::survey('bs', $this->dir);
            $this->fail('accepted ' . json_encode($name));
        } catch (\RuntimeException) {
            $this->assertSame('{}', \Frontend\Config\SurveySource::theme('bs', $this->dir), 'bad theme name behaves like no theme');
        } finally {
            @unlink(dirname($this->dir) . '/secret.json');
        }
    }

    public function testResultIsSafeToEmbedInAScriptElement(): void
    {
        $this->load(['form' => 'bs.json', 'theme' => 't.json'], '{"pages":[{"elements":[{"type":"html","name":"h","html":"</script><script>alert(1)</script>"}]}],"o":{}}', '{"c":"<!--"}');

        $survey = \Frontend\Config\SurveySource::survey('bs', $this->dir);
        $theme  = \Frontend\Config\SurveySource::theme('bs', $this->dir);

        foreach ([$survey, $theme] as $out) {
            $this->assertStringNotContainsString('<', $out);
            $this->assertStringNotContainsString('>', $out);
        }
        $this->assertStringContainsString('"o":{}', $survey);
    }

    public function testInvalidJsonFromAnySourceIsAnError(): void
    {
        $this->load(['form' => 'bs.json', 'theme' => 't.json'], '{"broken": ', null);
        $this->expectException(\RuntimeException::class);
        \Frontend\Config\SurveySource::survey('bs', $this->dir);
    }

    public function testTheRealSurveyFilesCanBeServedUnchangedInMeaning(): void
    {
        $dir = __DIR__ . '/../../../../frontend/surveys';
        $this->load(['form' => 'bs.json', 'theme' => 'survey_theme.json'], null, null);

        $out = \Frontend\Config\SurveySource::survey('bs', $dir);

        $this->assertEquals(json_decode((string)file_get_contents($dir . '/bs.json')), json_decode($out));
        $this->assertEquals(json_decode((string)file_get_contents($dir . '/survey_theme.json')), json_decode(\Frontend\Config\SurveySource::theme('bs', $dir)));
        $this->assertStringNotContainsString('<', $out);
    }
}
