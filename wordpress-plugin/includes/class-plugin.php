<?php
/**
 * Main Plugin Class
 *
 * Orchestrates all plugin components and loads frontend environment.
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
 * Plugin orchestrator
 */
class Plugin
{
    /**
     * Singleton instance
     */
    private static ?Plugin $instance = null;

    /**
     * Shortcode handler
     */
    private Shortcode $shortcode;

    /**
     * AJAX handler
     */
    private Ajax_Handler $ajax_handler;

    /**
     * PDF proxy handler
     */
    private Pdf_Proxy $pdf_proxy;

    /**
     * Signature on a smartphone: relay and phone page (3.2.0a)
     */
    private Signature_Handler $signature_handler;

    /**
     * Assets handler
     */
    private Assets $assets;

    /**
     * Updates from GitLab via the WordPress update mechanism (also in wp-cron, not only in the admin)
     */
    private Updater $updater;

    /**
     * Settings handler
     */
    private Settings $settings;

    /**
     * Get singleton instance
     */
    public static function get_instance(): Plugin
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Private constructor (singleton)
     */
    private function __construct()
    {
        $this->load_frontend_config();
        $this->init_components();
    }

    /**
     * Load frontend environment configuration
     *
     * Priority:
     * 1. WordPress options (highest)
     * 2. .env file
     * 3. Hardcoded fallbacks
     */
    private function load_frontend_config(): void
    {
        // Load .env file if exists
        $env_file = ONDISOS_FRONTEND_DIR . '.env';
        if (file_exists($env_file)) {
            $lines = file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($lines as $line) {
                // Skip comments
                if (strpos(trim($line), '#') === 0) {
                    continue;
                }

                // Parse KEY=VALUE
                if (strpos($line, '=') !== false) {
                    [$key, $value] = explode('=', $line, 2);
                    $key = trim($key);
                    $value = trim($value);

                    // Remove quotes
                    $value = trim($value, '"\'');

                    // Set environment variable
                    putenv("$key=$value");
                    $_ENV[$key] = $value;
                }
            }
        }

        // Override with WordPress options (highest priority)
        $backend_url = get_option('ondisos_backend_url');
        if (!empty($backend_url)) {
            putenv('BACKEND_API_URL=' . $backend_url);
            $_ENV['BACKEND_API_URL'] = $backend_url;
        }

        $tenant_slug = get_option('ondisos_tenant_slug');
        if (!empty($tenant_slug)) {
            putenv('TENANT_SLUG=' . $tenant_slug);
            $_ENV['TENANT_SLUG'] = $tenant_slug;
        }

        // Tenant API secret: only ever used server-side to sign backend requests
        $api_secret = get_option('ondisos_tenant_api_secret');
        if (!empty($api_secret)) {
            putenv('TENANT_API_SECRET=' . $api_secret);
            $_ENV['TENANT_API_SECRET'] = $api_secret;
        }

        $from_email = get_option('ondisos_from_email');
        if (!empty($from_email)) {
            putenv('FROM_EMAIL=' . $from_email);
            $_ENV['FROM_EMAIL'] = $from_email;
        }

        // Reverse proxies whose X-Forwarded-For is trusted for the client IP of a registration
        $trusted_proxies = get_option('ondisos_trusted_proxies');
        if (!empty($trusted_proxies)) {
            putenv('TRUSTED_PROXIES=' . $trusted_proxies);
            $_ENV['TRUSTED_PROXIES'] = $trusted_proxies;
        }
    }

    /**
     * Initialize plugin components
     */
    private function init_components(): void
    {
        // Initialize shortcode handler
        $this->shortcode = new Shortcode();

        // Initialize AJAX handler
        $this->ajax_handler = new Ajax_Handler();

        // Initialize PDF proxy handler
        $this->pdf_proxy = new Pdf_Proxy();

        // Initialize signature handoff (relay and phone page)
        $this->signature_handler = new Signature_Handler();

        // Initialize assets handler
        $this->assets = new Assets();

        // Updates from GitLab (Dashboard → Updates)
        $this->updater = new Updater();

        // Initialize settings page (admin only)
        if (is_admin()) {
            $this->settings = new Settings();
        }
    }

    /**
     * Get shortcode handler
     */
    public function get_shortcode(): Shortcode
    {
        return $this->shortcode;
    }

    /**
     * Get AJAX handler
     */
    public function get_ajax_handler(): Ajax_Handler
    {
        return $this->ajax_handler;
    }

    /**
     * Get assets handler
     */
    public function get_assets(): Assets
    {
        return $this->assets;
    }

    /**
     * Get settings handler
     */
    public function get_settings(): ?Settings
    {
        return $this->settings ?? null;
    }
}
