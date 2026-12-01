<?php
// frontend/src/Utils/SignatureUploads.php

declare(strict_types=1);

namespace Frontend\Utils;

/**
 * Signatures (SurveyJS signaturepad) travel from the browser as files, not as data URIs in survey_data.
 *
 * Web application firewalls with the OWASP Core Rule Set block "data:image/png;base64," in a form field
 * (rules 941130 and 941170, XSS), so a registration with a signature never reached the server. The browser
 * therefore replaces each signature in survey_data with a marker ("ondisos-sig:0") and sends the image as
 * multipart file "ondisos_sig_0" (survey-handler-base.js, addSignatureUploads). This class puts the image back
 * as data URI, so backend, PDF, export and mail stay as they were.
 *
 * Only PNG and JPEG (by their first bytes) up to MAX_BYTES are accepted; the data URI then passes the
 * backend's check (DataFormatter::isImageDataUri). A data URI sent directly in survey_data (older script
 * in the browser cache) is left as it is.
 */
final class SignatureUploads
{
    /** Name of the multipart file field, followed by the index of the marker. */
    public const FIELD_PREFIX = 'ondisos_sig_';

    /** Value in survey_data that stands for a signature sent as file. */
    public const MARKER_PREFIX = 'ondisos-sig:';

    /** Base64 of this many bytes stays below DataFormatter::MAX_IMAGE_DATA_URI_LENGTH (500 000). */
    public const MAX_BYTES = 370000;

    private const MAGIC = [
        'image/png' => "\x89PNG\r\n\x1a\n",
        'image/jpeg' => "\xFF\xD8\xFF",
    ];

    /**
     * Puts the signature files back into the data as data URIs and takes them out of the files,
     * so they are not stored a second time as attachment.
     *
     * @param array<string,mixed> $data  decoded survey_data
     * @param array<string,mixed> $files $_FILES
     * @return array{data: array<string,mixed>, files: array<string,mixed>}
     * @throws \InvalidArgumentException when a marker has no valid image (missing, too large, not PNG/JPEG)
     */
    public static function restore(array $data, array $files): array
    {
        $images = [];
        foreach ($files as $key => $file) {
            if (!is_string($key) || !str_starts_with($key, self::FIELD_PREFIX)) {
                continue;
            }
            unset($files[$key]);
            $index = substr($key, strlen(self::FIELD_PREFIX));
            if (ctype_digit($index)) {
                $images[$index] = self::dataUri($file);
            }
        }

        return ['data' => self::replaceMarkers($data, $images), 'files' => $files];
    }

    /**
     * Data URI of an uploaded PNG or JPEG, null if the upload failed or is something else.
     */
    public static function dataUri(mixed $file): ?string
    {
        if (!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)) {
            return null;
        }
        $path = $file['tmp_name'];
        $size = is_file($path) ? filesize($path) : false;
        if ($size === false || $size === 0 || $size > self::MAX_BYTES) {
            return null;
        }
        $bytes = (string)file_get_contents($path);
        foreach (self::MAGIC as $mime => $magic) {
            if (str_starts_with($bytes, $magic)) {
                return 'data:' . $mime . ';base64,' . base64_encode($bytes);
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $node
     * @param array<string,?string> $images index → data URI (null = invalid upload)
     * @return array<mixed>
     */
    private static function replaceMarkers(array $node, array $images): array
    {
        foreach ($node as $key => $value) {
            if (is_array($value)) {
                $node[$key] = self::replaceMarkers($value, $images);
            } elseif (is_string($value) && preg_match('/^' . preg_quote(self::MARKER_PREFIX, '/') . '(\d{1,4})$/', $value, $m) === 1) {
                $uri = $images[$m[1]] ?? null;
                if ($uri === null) {
                    throw new \InvalidArgumentException('Signature ' . $m[1] . ' missing or not a PNG/JPEG image');
                }
                $node[$key] = $uri;
            }
        }

        return $node;
    }
}
