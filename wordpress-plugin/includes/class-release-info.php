<?php
/**
 * Newest plugin release from the GitLab API (no WordPress functions: unit-tested in backend/tests)
 *
 * @package Ondisos
 */

declare(strict_types=1);

namespace Ondisos;

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Reads the answer of GET /projects/:id/releases/permalink/latest.
 *
 * The download address is never taken from the answer as it is: it is built from the fixed project URL and
 * the tag (the stable path publish-release.sh gives the ZIP), and only offered if the release lists exactly
 * that asset. So a manipulated or odd answer cannot make WordPress install a package from somewhere else.
 */
final class Release_Info
{
    /** Project on the school's GitLab; releases are public there (publish-release.sh). */
    public const PROJECT_URL = 'https://gitlab.hhs.karlsruhe.de/digitale-schulverwaltung/ondisos';

    /** API address of the newest release (redirects to /releases/<tag>). */
    public const LATEST_API_URL = 'https://gitlab.hhs.karlsruhe.de/api/v4/projects/digitale-schulverwaltung%2Fondisos/releases/permalink/latest';

    /** Longest release description kept for the "details" dialog. */
    public const MAX_NOTES_LENGTH = 20000;

    /**
     * @param array<string, mixed> $release decoded JSON of the GitLab release
     * @return array{version: string, tag: string, package: string, url: string, notes: string, released: string}|null
     *         null if it is no release tag (vX.Y.Z) or has no plugin ZIP
     */
    public static function from_api(array $release): ?array
    {
        $tag = $release['tag_name'] ?? null;
        if (!is_string($tag) || preg_match('/^v(\d{1,4}\.\d{1,4}\.\d{1,4})$/', $tag, $m) !== 1) {
            return null;
        }

        $package = self::PROJECT_URL . '/-/releases/' . $tag . '/downloads/ondisos-plugin.zip';
        $links = $release['assets']['links'] ?? null;
        $has_zip = false;
        foreach (is_array($links) ? $links : [] as $link) {
            if (is_array($link) && ($link['direct_asset_url'] ?? null) === $package) {
                $has_zip = true;
                break;
            }
        }
        if (!$has_zip) {
            return null;
        }

        $notes = is_string($release['description'] ?? null) ? $release['description'] : '';
        $released = is_string($release['released_at'] ?? null) ? $release['released_at'] : '';

        return [
            'version' => $m[1],
            'tag' => $tag,
            'package' => $package,
            'url' => self::PROJECT_URL . '/-/releases/' . $tag,
            'notes' => mb_substr($notes, 0, self::MAX_NOTES_LENGTH),
            'released' => preg_match('/^\d{4}-\d{2}-\d{2}/', $released) === 1 ? substr($released, 0, 10) : '',
        ];
    }

    /** True if $available is a higher version than $installed (3.2.10 > 3.2.9). */
    public static function is_newer(string $available, string $installed): bool
    {
        return version_compare($available, $installed, '>');
    }
}
