<?php
declare(strict_types=1);

/**
 * Minimal WordPress functions for loading the plugin in DuplicatePluginTest and SurveyFileFallbackTest.
 * Only included in those tests' separate processes; hooks are recorded, not run.
 */

use Tests\Unit\WordPress\DuplicatePluginTest;

function plugin_dir_path(string $file): string
{
    return dirname($file) . '/';
}

function plugin_dir_url(string $file): string
{
    return 'https://example.test/wp-content/plugins/' . basename(dirname($file)) . '/';
}

function add_action(string $hook, callable $callback): void
{
    DuplicatePluginTest::$hooks[$hook][] = $callback;
}

function register_activation_hook(string $file, callable $callback): void
{
    DuplicatePluginTest::$hooks['activation:' . $file][] = $callback;
}

function register_deactivation_hook(string $file, callable $callback): void
{
    DuplicatePluginTest::$hooks['deactivation:' . $file][] = $callback;
}

function current_user_can(string $capability): bool
{
    return true;
}

function esc_html(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES);
}

/** @param array<string, mixed> $args */
function wp_die(string $message, string $title = '', array $args = []): never
{
    throw new RuntimeException($message);
}

function get_option(string $option, mixed $default = false): mixed
{
    return \Tests\Unit\WordPress\SurveyFileFallbackTest::$options[$option] ?? $default;
}

/** @return array<string, mixed> */
function wp_upload_dir(?string $time = null, bool $create_dir = true): array
{
    return ['basedir' => \Tests\Unit\WordPress\SurveyFileFallbackTest::$uploads, 'error' => false];
}
