<?php
/**
 * Plugin Name: ondisos - Onboarding Digital Souverän + Open Source
 * Plugin URI: https://gitlab.hhs.karlsruhe.de/digitale-schulverwaltung/ondisos
 * Description: SurveyJS-based Schulanmeldungs-System with secure backend submission
 * Version: 3.2.2
 * Requires at least: 5.8
 * Requires PHP: 8.1
 * Update URI: https://gitlab.hhs.karlsruhe.de/digitale-schulverwaltung/ondisos
 * Author: Joerg Seyfried
 * Author URI: https://hhs.karlsruhe.de
 * License: MIT
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ondisos
 * Domain Path: /languages
 */

declare(strict_types=1);

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// A second copy of the plugin (e.g. release ZIP in plugins/ondisos plus a symlink to a Git checkout) would
// redefine the constants and load the classes twice. The copy loaded first wins; this one stays inert,
// refuses its own activation and tells administrators which folder to remove.
if (defined('ONDISOS_PLUGIN_FILE')) {
    $ondisos_duplicate_message = sprintf(
        'ondisos ist doppelt installiert. Geladen wird %1$s, die Kopie in %2$s bleibt unbenutzt. '
        . 'Bitte entfernen Sie eine der beiden. Ist sie ein Symlink, löschen Sie nur den Link auf der Shell '
        . '(rm ohne Schrägstrich am Ende), nicht über „Löschen“ in WordPress: Das löscht den Inhalt des Ziels mit.',
        dirname((string)constant('ONDISOS_PLUGIN_FILE')),
        __DIR__
    );
    register_activation_hook(__FILE__, function () use ($ondisos_duplicate_message): void {
        wp_die(esc_html($ondisos_duplicate_message), 'Plugin Activation Error', ['back_link' => true]);
    });
    add_action('admin_notices', function () use ($ondisos_duplicate_message): void {
        if (current_user_can('activate_plugins')) {
            printf('<div class="notice notice-error"><p>%s</p></div>', esc_html($ondisos_duplicate_message));
        }
    });
    unset($ondisos_duplicate_message);
    return;
}

// Plugin version
define('ONDISOS_PLUGIN_VERSION', '3.2.2');

// Plugin paths
define('ONDISOS_PLUGIN_FILE', __FILE__);
define('ONDISOS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('ONDISOS_PLUGIN_URL', plugin_dir_url(__FILE__));

// Frontend code: three supported layouts (ONDISOS_LAYOUT):
//   'bundled'  C: release ZIP, self-contained: plugins/ondisos/frontend/{src,config,public}   (no shell needed)
//   'sibling'  B: WP-native / Docker: plugins/ondisos/ + plugins/ondisos-frontend/ (symlink or volume)
//   'git'      A: Git-clone on server: ondisos/wordpress-plugin/ + ondisos/frontend/
$_ondisos_parent = dirname(ONDISOS_PLUGIN_DIR);
if (is_dir(ONDISOS_PLUGIN_DIR . 'frontend/src')) {
    define('ONDISOS_LAYOUT', 'bundled');
    define('ONDISOS_FRONTEND_DIR', ONDISOS_PLUGIN_DIR . 'frontend/');
} elseif (file_exists($_ondisos_parent . '/ondisos-frontend/')) {
    define('ONDISOS_LAYOUT', 'sibling');
    define('ONDISOS_FRONTEND_DIR', $_ondisos_parent . '/ondisos-frontend/');
} else {
    define('ONDISOS_LAYOUT', 'git');
    define('ONDISOS_FRONTEND_DIR', $_ondisos_parent . '/frontend/');
}
unset($_ondisos_parent);

// Minimum PHP version
define('ONDISOS_MIN_PHP_VERSION', '8.1');

// Check PHP version, then load the plugin classes. Closures, not named functions: PHP declares top-level
// functions while compiling the file, before the duplicate check above could return.
add_action('plugins_loaded', function (): void {
    if (version_compare(PHP_VERSION, ONDISOS_MIN_PHP_VERSION, '<')) {
        add_action('admin_notices', function() {
            $message = sprintf(
                'ondisos requires PHP %s or higher. You are running PHP %s.',
                ONDISOS_MIN_PHP_VERSION,
                PHP_VERSION
            );
            printf('<div class="error"><p>%s</p></div>', esc_html($message));
        });
        return;
    }

    require_once ONDISOS_PLUGIN_DIR . 'includes/class-autoloader.php';
    require_once ONDISOS_PLUGIN_DIR . 'includes/class-plugin.php';
    Ondisos\Plugin::get_instance();
});

/**
 * Activation hook
 */
register_activation_hook(__FILE__, function() {
    // Check PHP version on activation
    if (version_compare(PHP_VERSION, ONDISOS_MIN_PHP_VERSION, '<')) {
        deactivate_plugins(plugin_basename(__FILE__));
        wp_die(
            sprintf(
                'ondisos requires PHP %s or higher. You are running PHP %s. Plugin has been deactivated.',
                ONDISOS_MIN_PHP_VERSION,
                PHP_VERSION
            ),
            'Plugin Activation Error',
            ['back_link' => true]
        );
    }

    // Set default options
    add_option('ondisos_backend_url', '');
    add_option('ondisos_from_email', '');

    // Flush rewrite rules
    flush_rewrite_rules();
});

/**
 * Deactivation hook
 */
register_deactivation_hook(__FILE__, function() {
    // Flush rewrite rules
    flush_rewrite_rules();
});
