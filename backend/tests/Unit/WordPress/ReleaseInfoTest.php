<?php
declare(strict_types=1);

namespace Tests\Unit\WordPress;

use Ondisos\Release_Info;
use PHPUnit\Framework\TestCase;

/**
 * Update check of the WordPress plugin: reading the newest GitLab release (Ondisos\Release_Info).
 */
class ReleaseInfoTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../../';
    private const PROJECT = 'https://gitlab.hhs.karlsruhe.de/digitale-schulverwaltung/ondisos';

    protected function setUp(): void
    {
        parent::setUp();
        if (!defined('ABSPATH')) {
            define('ABSPATH', sys_get_temp_dir() . '/');
        }
        require_once self::ROOT . 'wordpress-plugin/includes/class-release-info.php';
    }

    /** Release as GitLab answers it (shortened to the fields used). */
    private function release(string $tag = 'v3.2.1', ?string $zip = null): array
    {
        $zip ??= self::PROJECT . '/-/releases/' . $tag . '/downloads/ondisos-plugin.zip';

        return [
            'tag_name' => $tag,
            'description' => "ondisos 3.2.1\n\nKorrekturen\n- Unterschrift als Datei",
            'released_at' => '2026-12-01T10:00:00.000Z',
            'assets' => ['links' => [
                ['name' => 'SHA-256 checksum', 'direct_asset_url' => self::PROJECT . '/-/releases/' . $tag . '/downloads/ondisos-plugin.zip.sha256'],
                ['name' => 'WordPress plugin (ZIP)', 'direct_asset_url' => $zip],
            ]],
        ];
    }

    public function testReadsVersionPackageAndReleasePage(): void
    {
        $info = Release_Info::from_api($this->release());

        $this->assertSame('3.2.1', $info['version']);
        $this->assertSame(self::PROJECT . '/-/releases/v3.2.1/downloads/ondisos-plugin.zip', $info['package']);
        $this->assertSame(self::PROJECT . '/-/releases/v3.2.1', $info['url']);
        $this->assertSame('2026-12-01', $info['released']);
        $this->assertStringContainsString('Unterschrift als Datei', $info['notes']);
    }

    public function testTagWithoutReleaseFormIsIgnored(): void
    {
        $this->assertNull(Release_Info::from_api($this->release('v3.2.1-rc1')));
        $this->assertNull(Release_Info::from_api($this->release('3.2.1')));
    }

    public function testReleaseWithoutPluginZipIsIgnored(): void
    {
        $release = $this->release();
        $release['assets']['links'] = [];

        $this->assertNull(Release_Info::from_api($release));
    }

    public function testPackageFromAnotherAddressIsNotOffered(): void
    {
        $this->assertNull(Release_Info::from_api($this->release('v3.2.1', 'https://example.org/ondisos-plugin.zip')));
    }

    public function testMissingFieldsDoNotBreak(): void
    {
        $this->assertNull(Release_Info::from_api([]));
        $this->assertNull(Release_Info::from_api(['tag_name' => 'v3.2.1', 'assets' => 'kaputt']));
    }

    public function testVersionComparison(): void
    {
        $this->assertTrue(Release_Info::is_newer('3.2.1', '3.2.0'));
        $this->assertTrue(Release_Info::is_newer('3.2.10', '3.2.9'));
        $this->assertFalse(Release_Info::is_newer('3.2.1', '3.2.1'));
        $this->assertFalse(Release_Info::is_newer('3.1.2', '3.2.0'));
    }

    public function testPluginHeaderPointsToTheProject(): void
    {
        $header = (string)file_get_contents(self::ROOT . 'wordpress-plugin/ondisos.php');

        $this->assertStringContainsString(' * Update URI: ' . Release_Info::PROJECT_URL . "\n", $header);
    }

    public function testReleaseScriptPublishesTheZipUnderTheExpectedPath(): void
    {
        $script = (string)file_get_contents(self::ROOT . 'wordpress-plugin/publish-release.sh');

        $this->assertStringContainsString('direct_asset_path:"/ondisos-plugin.zip"', $script);
    }
}
