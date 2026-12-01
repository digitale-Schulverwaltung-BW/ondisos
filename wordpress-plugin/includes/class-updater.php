<?php
/**
 * Updates from the school's GitLab through the normal WordPress update mechanism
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
 * The plugin header "Update URI" points to the GitLab project, so WordPress never asks wordpress.org for it and
 * calls the filter update_plugins_<GitLab host> instead (WordPress 5.8+). Answered from the newest GitLab release
 * (Release_Info), WordPress shows the update like any other: plugin list, Dashboard → Updates, menu badge,
 * "Update now" and, if switched on, automatic updates.
 *
 * - Only the release ZIP layout ("bundled") is updated this way; git and sibling layouts are updated with git.
 * - The check goes to GitLab at most every 12 hours (after an error: 1 hour), "Check again" under
 *   Dashboard → Updates asks right away. The request carries no site address (own User-Agent).
 * - Switch off: define('ONDISOS_DISABLE_UPDATE_CHECK', true); in wp-config.php
 */
final class Updater
{
    private const SLUG = 'ondisos';
    private const CACHE_KEY = 'ondisos_latest_release';
    private const CACHE_SECONDS = 12 * 3600;
    private const RETRY_SECONDS = 3600;

    public function __construct()
    {
        if (!self::enabled()) {
            return;
        }

        $host = (string)wp_parse_url(Release_Info::PROJECT_URL, PHP_URL_HOST);
        add_filter('update_plugins_' . $host, [$this, 'update_info'], 10, 3);
        add_filter('plugins_api', [$this, 'plugin_details'], 20, 3);
        add_filter('upgrader_source_selection', [$this, 'keep_folder_name'], 10, 4);
        add_action('admin_notices', [$this, 'notice']);
        add_filter('http_request_host_is_external', [$this, 'allow_gitlab_host'], 10, 2);
    }

    /**
     * Filter http_request_host_is_external: WordPress downloads packages with reject_unsafe_urls and refuses hosts
     * that resolve to a private address. Inside the school network the GitLab does (internal DNS), so the update
     * failed with "A valid URL was not provided". Allowed for exactly this host, nothing else.
     */
    public function allow_gitlab_host(bool $external, string $host): bool
    {
        return $external || strtolower($host) === strtolower((string)wp_parse_url(Release_Info::PROJECT_URL, PHP_URL_HOST));
    }

    /** Update check active: release ZIP layout and not switched off in wp-config.php. */
    public static function enabled(): bool
    {
        return ONDISOS_LAYOUT === 'bundled'
            && !(defined('ONDISOS_DISABLE_UPDATE_CHECK') && constant('ONDISOS_DISABLE_UPDATE_CHECK'));
    }

    /**
     * Newest release (cached), null if GitLab could not be asked or has no plugin ZIP.
     *
     * @return array{version: string, tag: string, package: string, url: string, notes: string, released: string}|null
     */
    public static function latest(bool $force = false): ?array
    {
        $cached = get_site_transient(self::CACHE_KEY);
        if (!$force && is_array($cached) && array_key_exists('release', $cached)) {
            return $cached['release'];
        }

        $response = wp_remote_get(Release_Info::LATEST_API_URL, [
            'timeout' => 10,
            // Not the default "WordPress/<version>; <site address>": GitLab need not learn which school asks
            'user-agent' => 'ondisos-plugin/' . ONDISOS_PLUGIN_VERSION,
            'headers' => ['Accept' => 'application/json'],
        ]);

        $release = null;
        if (is_wp_error($response)) {
            error_log('ondisos - update check failed: ' . $response->get_error_message());
        } elseif (wp_remote_retrieve_response_code($response) !== 200) {
            error_log('ondisos - update check failed: GitLab answered HTTP ' . wp_remote_retrieve_response_code($response));
        } else {
            $data = json_decode(wp_remote_retrieve_body($response), true);
            $release = is_array($data) ? Release_Info::from_api($data) : null;
            if ($release === null) {
                error_log('ondisos - update check: newest GitLab release has no release tag or no plugin ZIP');
            }
        }

        set_site_transient(self::CACHE_KEY, ['release' => $release], $release === null ? self::RETRY_SECONDS : self::CACHE_SECONDS);

        return $release;
    }

    /**
     * Filter update_plugins_<host>: WordPress compares the version itself and offers the package if it is newer.
     *
     * @param array<string, mixed>|false $update
     * @param array<string, mixed> $plugin_data
     * @return array<string, mixed>|false
     */
    public function update_info($update, array $plugin_data, string $plugin_file)
    {
        if ($plugin_file !== plugin_basename(ONDISOS_PLUGIN_FILE)) {
            return $update;
        }

        // "Check again" under Dashboard → Updates
        $release = self::latest(isset($_GET['force-check']));
        if ($release === null) {
            return $update;
        }

        return [
            'id' => Release_Info::PROJECT_URL,
            'slug' => self::SLUG,
            'plugin' => $plugin_file,
            'version' => $release['version'],
            'url' => $release['url'],
            'package' => $release['package'],
        ];
    }

    /**
     * Filter plugins_api: the "View details" dialog shows the release notes from GitLab instead of asking wordpress.org.
     *
     * @param false|object|array<string, mixed> $result
     * @return false|object|array<string, mixed>
     */
    public function plugin_details($result, string $action, object $args)
    {
        if ($action !== 'plugin_information' || ($args->slug ?? '') !== self::SLUG) {
            return $result;
        }
        $release = self::latest();
        if ($release === null) {
            return $result;
        }

        $changelog = '<p>' . nl2br(esc_html($release['notes'])) . '</p>'
            . '<p><a href="' . esc_url($release['url']) . '" target="_blank" rel="noopener">Release ' . esc_html($release['tag']) . ' in GitLab</a></p>';

        return (object)[
            'name' => 'ondisos',
            'slug' => self::SLUG,
            'version' => $release['version'],
            'author' => 'Joerg Seyfried',
            'homepage' => Release_Info::PROJECT_URL,
            'download_link' => $release['package'],
            'last_updated' => $release['released'],
            'requires_php' => ONDISOS_MIN_PHP_VERSION,
            'sections' => ['changelog' => $changelog],
        ];
    }

    /**
     * Filter upgrader_source_selection: the ZIP unpacks to "ondisos/"; installed under another folder name
     * (e.g. "ondisos-3.2.0"), WordPress would otherwise put the update next to it as a second plugin.
     *
     * @param string|\WP_Error $source
     * @param array<string, mixed> $hook_extra
     * @return string|\WP_Error
     */
    public function keep_folder_name($source, string $remote_source, $upgrader, array $hook_extra = [])
    {
        $ours = plugin_basename(ONDISOS_PLUGIN_FILE);
        if (!is_string($source) || ($hook_extra['plugin'] ?? '') !== $ours) {
            return $source;
        }

        $folder = dirname($ours);
        if ($folder === '.' || basename(untrailingslashit($source)) === $folder) {
            return $source;
        }

        global $wp_filesystem;
        $target = trailingslashit($remote_source) . $folder;
        if ($wp_filesystem && $wp_filesystem->move($source, $target, true)) {
            return trailingslashit($target);
        }

        return new \WP_Error('ondisos_update_folder', 'ondisos: Der Plugin-Ordner konnte nicht umbenannt werden.');
    }

    /**
     * Warning for administrators on the dashboard and the ondisos settings page. Reads what WordPress already
     * found (transient update_plugins), asks GitLab nothing itself.
     */
    public function notice(): void
    {
        if (!current_user_can('update_plugins') || !function_exists('get_current_screen')) {
            return;
        }
        $screen = get_current_screen();
        if ($screen === null || !in_array($screen->id, ['dashboard', 'settings_page_ondisos-settings'], true)) {
            return;
        }

        $updates = get_site_transient('update_plugins');
        $info = is_object($updates) ? ($updates->response[plugin_basename(ONDISOS_PLUGIN_FILE)] ?? null) : null;
        if (!is_object($info) || !is_string($info->new_version ?? null)
            || !Release_Info::is_newer($info->new_version, ONDISOS_PLUGIN_VERSION)) {
            return;
        }

        printf(
            '<div class="notice notice-warning"><p><strong>ondisos %1$s ist verfügbar</strong> (installiert: %2$s). '
            . 'Bitte aktualisieren Sie das Plugin: <a href="%3$s">Zu den Aktualisierungen</a> · '
            . '<a href="%4$s" target="_blank" rel="noopener">Was ist neu?</a></p></div>',
            esc_html($info->new_version),
            esc_html(ONDISOS_PLUGIN_VERSION),
            esc_url(self_admin_url('update-core.php')),
            esc_url(is_string($info->url ?? null) ? $info->url : Release_Info::PROJECT_URL . '/-/releases')
        );
    }
}
