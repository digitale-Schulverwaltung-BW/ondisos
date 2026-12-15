<?php

declare(strict_types=1);

namespace Tests\Unit\Utils;

use App\Utils\ApiListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ApiListenerTest extends TestCase
{
    private const APACHE_CONF = __DIR__ . '/../../../docker/apache/000-default.conf';
    private const PUBLIC_DIR = __DIR__ . '/../../../public';

    /** @return array<string, array{string}> */
    public static function adminScripts(): array
    {
        return [
            'login' => ['/login.php'],
            'index' => ['/index.php'],
            'tenants' => ['/tenants.php'],
            'admin forms page (not /api/forms.php)' => ['/forms.php'],
            'admin pdf download' => ['/pdf/admin_download.php'],
            'tenant logo' => ['/tenant_logo.php'],
            'empty' => [''],
        ];
    }

    /** @return array<string, array{string}> */
    public static function apiScripts(): array
    {
        return array_combine(ApiListener::SCRIPTS, array_map(fn (string $s): array => [$s], ApiListener::SCRIPTS));
    }

    public function testAdminPortRefusesNothing(): void
    {
        $this->assertFalse(ApiListener::refuses(['SCRIPT_NAME' => '/login.php']));
    }

    #[DataProvider('adminScripts')]
    public function testApiPortRefusesAdminScript(string $script): void
    {
        $this->assertTrue(ApiListener::refuses(['ONDISOS_LISTENER' => 'api', 'SCRIPT_NAME' => $script]));
    }

    #[DataProvider('apiScripts')]
    public function testApiPortServesApiScript(string $script): void
    {
        $this->assertFalse(ApiListener::refuses(['ONDISOS_LISTENER' => 'api', 'SCRIPT_NAME' => $script]));
    }

    public function testApiPortRefusesRequestWithoutScriptName(): void
    {
        $this->assertTrue(ApiListener::refuses(['ONDISOS_LISTENER' => 'api']));
    }

    public function testRedirectPrefixedVariableCountsAsApiPort(): void
    {
        $this->assertTrue(ApiListener::refuses(['REDIRECT_ONDISOS_LISTENER' => 'api', 'SCRIPT_NAME' => '/index.php']));
    }

    public function testOtherListenerValueIsAdminPort(): void
    {
        $this->assertFalse(ApiListener::refuses(['ONDISOS_LISTENER' => 'admin', 'SCRIPT_NAME' => '/index.php']));
    }

    #[DataProvider('apiScripts')]
    public function testApiScriptExists(string $script): void
    {
        $this->assertFileExists(self::PUBLIC_DIR . $script);
    }

    public function testApacheAllowsExactlyTheListedScripts(): void
    {
        $pattern = $this->apacheLocationPattern();

        $public = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::PUBLIC_DIR, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $public[] = substr($file->getPathname(), strlen(self::PUBLIC_DIR));
        }

        $allowed = array_values(array_filter($public, fn (string $path): bool => preg_match($pattern, $path) === 1));
        sort($allowed);
        $this->assertSame(ApiListener::SCRIPTS, $allowed);
    }

    public function testApacheSetsTheListenerVariable(): void
    {
        $conf = (string)file_get_contents(self::APACHE_CONF);
        $this->assertStringContainsString('SetEnv ' . ApiListener::ENV . ' ' . ApiListener::VALUE, $conf);
    }

    private function apacheLocationPattern(): string
    {
        $conf = (string)file_get_contents(self::APACHE_CONF);
        $this->assertSame(1, preg_match('/<LocationMatch "([^"]+)">/', $conf, $m), 'LocationMatch missing');

        return '#' . $m[1] . '#';
    }
}
