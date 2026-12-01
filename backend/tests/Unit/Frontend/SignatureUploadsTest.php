<?php
declare(strict_types=1);

namespace Tests\Unit\Frontend;

use App\Utils\DataFormatter;
use Frontend\Config\FormConfig;
use Frontend\Services\AnmeldungService;
use Frontend\Services\BackendApiClient;
use Frontend\Utils\SignatureUploads;
use PHPUnit\Framework\TestCase;

/**
 * Signatures travel as files (a WAF blocks data URIs in form fields); SignatureUploads puts them back.
 */
class SignatureUploadsTest extends TestCase
{
    private const PNG = "\x89PNG\r\n\x1a\n" . 'rest-of-png';
    private const JPEG = "\xFF\xD8\xFF\xE0" . 'rest-of-jpeg';

    /** @var list<string> */
    private array $tmpFiles = [];

    private string|false $errorLog = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->errorLog = ini_set('error_log', '/dev/null');
        $src = __DIR__ . '/../../../../frontend/src/';
        foreach (['Config/FormConfig', 'Services/BackendApiClient', 'Services/EmailService', 'Services/MessageService',
                  'Utils/ClientIp', 'Utils/ConsentCheck', 'Utils/SignatureUploads', 'Services/AnmeldungService'] as $file) {
            require_once $src . $file . '.php';
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->tmpFiles as $file) {
            @unlink($file);
        }
        if ($this->errorLog !== false) {
            ini_set('error_log', $this->errorLog);
        }
        parent::tearDown();
    }

    /** @return array{name: string, type: string, tmp_name: string, error: int, size: int} */
    private function upload(string $bytes, int $error = UPLOAD_ERR_OK): array
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'sig');
        file_put_contents($path, $bytes);
        $this->tmpFiles[] = $path;

        return ['name' => 'signature.png', 'type' => 'image/png', 'tmp_name' => $path, 'error' => $error, 'size' => strlen($bytes)];
    }

    public function testMarkerBecomesPngDataUri(): void
    {
        $result = SignatureUploads::restore(['Unterschrift' => 'ondisos-sig:0'], ['ondisos_sig_0' => $this->upload(self::PNG)]);

        $this->assertSame('data:image/png;base64,' . base64_encode(self::PNG), $result['data']['Unterschrift']);
    }

    public function testJpegIsAccepted(): void
    {
        $result = SignatureUploads::restore(['U' => 'ondisos-sig:0'], ['ondisos_sig_0' => $this->upload(self::JPEG)]);

        $this->assertStringStartsWith('data:image/jpeg;base64,', $result['data']['U']);
    }

    public function testRestoredValuePassesTheBackendImageCheck(): void
    {
        $result = SignatureUploads::restore(['U' => 'ondisos-sig:0'], ['ondisos_sig_0' => $this->upload(self::PNG)]);

        $this->assertTrue(DataFormatter::isImageDataUri($result['data']['U']));
    }

    public function testMarkersInsideDynamicPanelsAreRestored(): void
    {
        $data = ['Eltern' => [['Name' => 'A', 'Sig' => 'ondisos-sig:0'], ['Name' => 'B', 'Sig' => 'ondisos-sig:1']]];
        $files = ['ondisos_sig_0' => $this->upload(self::PNG), 'ondisos_sig_1' => $this->upload(self::JPEG)];

        $result = SignatureUploads::restore($data, $files);

        $this->assertStringStartsWith('data:image/png;base64,', $result['data']['Eltern'][0]['Sig']);
        $this->assertStringStartsWith('data:image/jpeg;base64,', $result['data']['Eltern'][1]['Sig']);
    }

    public function testSignatureFilesAreRemovedFromTheAttachments(): void
    {
        $attachment = $this->upload('%PDF-1.4');
        $files = ['ondisos_sig_0' => $this->upload(self::PNG), 'Zeugnis_0' => $attachment];

        $result = SignatureUploads::restore(['U' => 'ondisos-sig:0'], $files);

        $this->assertSame(['Zeugnis_0' => $attachment], $result['files']);
    }

    public function testDataUriSentDirectlyIsLeftAsItIs(): void
    {
        $uri = 'data:image/png;base64,' . base64_encode(self::PNG);

        $result = SignatureUploads::restore(['U' => $uri], []);

        $this->assertSame($uri, $result['data']['U']);
    }

    public function testMarkerOnlyCountsAsWholeValue(): void
    {
        $data = ['Bemerkung' => 'siehe ondisos-sig:0 oben'];

        $result = SignatureUploads::restore($data, ['ondisos_sig_0' => $this->upload(self::PNG)]);

        $this->assertSame($data, $result['data']);
    }

    public function testMarkerWithoutFileIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SignatureUploads::restore(['U' => 'ondisos-sig:0'], []);
    }

    public function testFileThatIsNoImageIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SignatureUploads::restore(['U' => 'ondisos-sig:0'], ['ondisos_sig_0' => $this->upload('<svg onload="x()"/>')]);
    }

    public function testTooLargeFileIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $bytes = self::PNG . str_repeat('x', SignatureUploads::MAX_BYTES);
        SignatureUploads::restore(['U' => 'ondisos-sig:0'], ['ondisos_sig_0' => $this->upload($bytes)]);
    }

    public function testFailedUploadIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SignatureUploads::restore(['U' => 'ondisos-sig:0'], ['ondisos_sig_0' => $this->upload(self::PNG, UPLOAD_ERR_INI_SIZE)]);
    }

    public function testLargestAllowedImageStaysWithinTheBackendLimit(): void
    {
        $this->assertLessThanOrEqual(
            DataFormatter::MAX_IMAGE_DATA_URI_LENGTH,
            strlen('data:image/jpeg;base64,') + 4 * (int)ceil(SignatureUploads::MAX_BYTES / 3)
        );
    }

    // --- AnmeldungService ----------------------------------------------------------------

    /** @return object backend client that records what it gets */
    private function client(): object
    {
        return new class('http://backend.test/api', 'default', 's') extends BackendApiClient {
            /** @var array<string,mixed>|null */
            public ?array $data = null;
            /** @var array<string,mixed>|null */
            public ?array $files = null;

            public function submitAnmeldung(string $formKey, array $data, array $metadata, array $files = [], ?array $pdfConfig = null): array
            {
                $this->data = $data;
                $this->files = $files;
                return ['success' => true, 'id' => 7];
            }
        };
    }

    public function testServiceSendsTheSignatureAsDataUriAndNotAsAttachment(): void
    {
        FormConfig::load(['f' => ['form' => 'f.json', 'theme' => 't.json', 'db' => true]]);
        $client = $this->client();

        $result = (new AnmeldungService($client))->processSubmission(
            'f',
            ['Name' => 'Muster', 'Unterschrift' => 'ondisos-sig:0'],
            files: ['ondisos_sig_0' => $this->upload(self::PNG)]
        );

        $this->assertTrue($result['success']);
        $this->assertStringStartsWith('data:image/png;base64,', $client->data['Unterschrift']);
        $this->assertSame([], $client->files);
    }

    public function testServiceRefusesASubmissionWithoutTheSignatureFile(): void
    {
        FormConfig::load(['f' => ['form' => 'f.json', 'theme' => 't.json', 'db' => true]]);
        $client = $this->client();

        $result = (new AnmeldungService($client))->processSubmission('f', ['Unterschrift' => 'ondisos-sig:0']);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Unterschrift', $result['error']);
        $this->assertNull($client->data, 'nothing goes to the backend');
    }
}
