<?php

/**
 * MotionKit Connector — Proprietary. Copyright (c) 2024-2026 Wealcoder / MotionKit.
 * All rights reserved. Licensed, not sold. Unauthorized copying, modification,
 * distribution, reverse engineering, or AI-assisted reproduction is prohibited.
 * See LICENSE.txt. Abuse: legal@motionkit.io
 */

namespace MotionKitConnector\Setup;

/**
 * Dependency Installer
 *
 * The connector is the animation engine; the main MotionKit plugin provides
 * the admin dashboard, OAuth connect flow, and settings.
 *
 * `is_wordpress_live` in src/configuration/plugin.js picks one of two modes:
 *
 *   true  — the main plugin is live on WordPress.org. Connector activation only
 *           activates a copy already on disk; nothing is downloaded on its own.
 *           A missing main plugin gets an admin banner whose nonced,
 *           capability-checked button installs it from WordPress.org.
 *   false — the main plugin is not on WordPress.org. It installs together with
 *           the connector: on the first admin request after connector
 *           activation it is downloaded from the latest MotionKit release on
 *           GitHub and activated. No banner is shown in this mode.
 *
 * @package MotionKitConnector
 * @since 1.0.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

final class DependencyInstaller
{
    /**
     * Option flag set at activation, consumed on the next admin_init.
     */
    private const PENDING_FLAG = 'motionkit_connector_install_main_pending';

    /**
     * Transient holding the last install error message (for the admin notice).
     */
    private const ERROR_TRANSIENT = 'motionkit_connector_main_install_error';

    /**
     * Option flag: the user dismissed the restore notice.
     */
    private const DISMISS_RESTORE_FLAG = 'motionkit_connector_restore_dismissed';

    /**
     * Transient lock to prevent concurrent installation requests.
     */
    private const INSTALL_LOCK_TRANSIENT = 'motionkit_connector_install_lock';

    /**
     * admin-post action name for the manual "Install / Activate" button.
     */
    private const RESTORE_ACTION = 'motionkit_connector_restore_main';

    /**
     * admin-post action name for the "Don't reinstall" dismiss link.
     */
    private const DISMISS_ACTION = 'motionkit_connector_dismiss_restore';

    /**
     * Main plugin's folder/file, as WordPress identifies it in the plugins list.
     */
    private const MAIN_PLUGIN_BASENAME = 'motionkit/motionkit.php';

    /**
     * Main plugin's folder slug (used to detect a present-but-differently-named
     * install and to locate the entry file after extraction).
     */
    private const MAIN_PLUGIN_SLUG = 'motionkit';

    /**
     * Plugin configuration, relative to the connector's folder: the PHP copy of src/configuration/plugin.js that every `npm run build` writes.
     */
    private const CONFIG_FILE = 'assets/build/configuration/plugin.php';

    /**
     * The main plugin's GitHub releases, the install source while it is not live on WordPress.org.
     */
    private const MAIN_RELEASES_URL = 'https://github.com/Wealcoder/motionkit/releases';

    /**
     * Register admin hooks. Called once from Plugin::init() on every load.
     *
     * @return void
     */
    public function init(): void
    {
        add_action('admin_init', [$this, 'maybe_set_up_main']);

        // While the main plugin is not on WordPress.org it installs with the connector, so there is nothing to prompt for.
        if ($this->is_wordpress_live()) {
            add_action('admin_notices', [$this, 'render_notice']);
        }

        // Explicit user actions from the banner.
        add_action('admin_post_' . self::RESTORE_ACTION, [$this, 'handle_manual_restore']);
        add_action('admin_post_' . self::DISMISS_ACTION, [$this, 'handle_dismiss_restore']);
    }

    /**
     * Flag that the main plugin should be set up on the next admin request.
     * Called from the connector's activation hook, where the upgrader APIs are not loaded yet.
     *
     * @return void
     */
    public function flag_pending_install(): void
    {
        if ($this->is_main_active()) {
            return;
        }
        update_option(self::PENDING_FLAG, 1, false);
    }

    /**
     * Set up the main plugin once, on the first admin request after connector activation.
     * A copy already on disk is activated in both modes; a missing one is downloaded only while
     * the main plugin is not live on WordPress.org.
     *
     * @return void
     */
    public function maybe_set_up_main(): void
    {
        if (!get_option(self::PENDING_FLAG)) {
            return;
        }

        $live = $this->is_wordpress_live();

        // Leave the flag for an admin who may do the whole job, so a lesser role cannot use up the one attempt.
        if (!current_user_can('activate_plugins') || (!$live && !current_user_can('install_plugins'))) {
            return;
        }

        delete_option(self::PENDING_FLAG);
        delete_option(self::DISMISS_RESTORE_FLAG);

        if ($this->is_main_active()) {
            return;
        }

        if ($this->is_main_installed()) {
            $this->activate_main();
            return;
        }

        // WordPress.org installs happen only on the banner's button; nothing is downloaded on admin_init.
        if ($live) {
            return;
        }

        // The banner is off in this mode, so a failure has nowhere to show; deactivating and reactivating the connector tries again.
        $this->install_or_activate_main();
    }

    /**
     * Install (or activate) the main plugin, from the source the current mode names.
     *
     * @param bool $force Whether to download even when a copy is already on disk.
     * @return true|\WP_Error
     */
    private function install_or_activate_main(bool $force = false)
    {
        // If not forced and already installed, just activate.
        if (!$force && $this->is_main_installed()) {
            return $this->activate_main();
        }

        $result = $this->install_main();
        if (is_wp_error($result)) {
            if ($this->is_main_installed()) {
                return $this->activate_main();
            }
            return $result;
        }

        return $this->activate_main();
    }

    /**
     * Manual "Install / Activate MotionKit" button handler from the notice banner.
     *
     * @return void
     */
    public function handle_manual_restore(): void
    {
        if (!current_user_can('install_plugins') || !current_user_can('activate_plugins')) {
            wp_die(esc_html__('You do not have permission to do this.', 'motionkit-with-gsap'));
        }
        check_admin_referer(self::RESTORE_ACTION);

        // Explicit user request — clear any dismissal and prior errors.
        delete_option(self::DISMISS_RESTORE_FLAG);
        delete_transient(self::ERROR_TRANSIENT);

        // Concurrency lock to prevent duplicate runs
        if (get_transient(self::INSTALL_LOCK_TRANSIENT)) {
            wp_safe_redirect($this->redirect_back());
            exit;
        }
        set_transient(self::INSTALL_LOCK_TRANSIENT, 1, 60);

        if (!$this->is_main_active()) {
            $result = $this->install_or_activate_main(false);
            if (is_wp_error($result)) {
                $this->store_error($result->get_error_message());
            }
        }

        delete_transient(self::INSTALL_LOCK_TRANSIENT);

        wp_safe_redirect($this->redirect_back());
        exit;
    }

    /**
     * "Don't reinstall" dismiss link from the restore banner.
     *
     * @return void
     */
    public function handle_dismiss_restore(): void
    {
        if (!current_user_can('install_plugins')) {
            wp_die(esc_html__('You do not have permission to do this.', 'motionkit-with-gsap'));
        }
        check_admin_referer(self::DISMISS_ACTION);

        update_option(self::DISMISS_RESTORE_FLAG, 1, false);
        delete_transient(self::ERROR_TRANSIENT);

        wp_safe_redirect($this->redirect_back());
        exit;
    }

    /**
     * A safe URL to return to after a banner action — the referring admin page,
     * or the plugins list as a fallback.
     *
     * @return string
     */
    private function redirect_back(): string
    {
        $ref = wp_get_referer();
        if ($ref && is_string($ref)) {
            return $ref;
        }
        return self_admin_url('plugins.php');
    }

    /**
     * Is the main plugin live on WordPress.org? Read from the built copy of src/configuration/plugin.js.
     * A missing or unreadable file counts as live, the mode that never downloads anything on its own.
     *
     * @return bool
     */
    private function is_wordpress_live(): bool
    {
        static $live = null;

        if ($live === null) {
            $file   = MOTIONKIT_CONNECTOR_PLUGIN_DIR . self::CONFIG_FILE;
            $config = is_readable($file) ? include $file : null;
            $live   = !is_array($config) || ($config['is_wordpress_live'] ?? true) !== false;
        }

        return $live;
    }

    /**
     * The main plugin's zip URL: WordPress.org's download link while it is live there, otherwise
     * the latest MotionKit release on GitHub.
     *
     * @return string|\WP_Error
     */
    private function resolve_package_url()
    {
        if (!$this->is_wordpress_live()) {
            // GitHub redirects this link to the latest release's tag page, which names the version without an API call or its hourly limit.
            $response = wp_remote_head(self::MAIN_RELEASES_URL . '/latest', ['timeout' => 10, 'redirection' => 0]);
            $location = is_wp_error($response) ? '' : (string) wp_remote_retrieve_header($response, 'location');

            if (!preg_match('#/releases/tag/v(\d+\.\d+\.\d+)$#', $location, $matches)) {
                return new \WP_Error(
                    'github_lookup_failed',
                    __('The latest MotionKit release could not be found on GitHub.', 'motionkit-with-gsap')
                );
            }

            // MotionKit's releases carry only the versioned zip, so its name follows the tag.
            return sprintf('%1$s/download/v%2$s/%3$s-%2$s.zip', self::MAIN_RELEASES_URL, $matches[1], self::MAIN_PLUGIN_SLUG);
        }

        if (!function_exists('plugins_api')) {
            require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
        }

        $api = plugins_api('plugin_information', [
            'slug'   => self::MAIN_PLUGIN_SLUG,
            'fields' => ['sections' => false],
        ]);

        if (is_wp_error($api)) {
            return new \WP_Error(
                'wporg_lookup_failed',
                sprintf(
                    /* translators: %s: the wordpress.org lookup error message. */
                    __('WordPress.org lookup for MotionKit failed: %s', 'motionkit-with-gsap'),
                    $api->get_error_message()
                )
            );
        }

        if (empty($api->download_link)) {
            return new \WP_Error(
                'no_download_link',
                __('WordPress.org did not return a download link for MotionKit.', 'motionkit-with-gsap')
            );
        }

        return $api->download_link;
    }

    /**
     * Download and install the main plugin from the current mode's source.
     *
     * @return true|\WP_Error
     */
    private function install_main()
    {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/misc.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        $package = $this->resolve_package_url();
        if (is_wp_error($package)) {
            return $package;
        }

        $skin     = new \Automatic_Upgrader_Skin();
        $upgrader = new \Plugin_Upgrader($skin);

        $result = $upgrader->install($package);

        if (is_wp_error($result)) {
            return $result;
        }
        if ($result === false) {
            $messages = $skin->get_upgrade_messages();
            $detail   = is_array($messages) && $messages ? end($messages) : '';
            return new \WP_Error(
                'install_failed',
                $detail !== ''
                    ? $detail
                    : __('The MotionKit plugin could not be installed.', 'motionkit-with-gsap')
            );
        }

        return true;
    }

    /**
     * Activate the main plugin by its known basename, falling back to a
     * folder-slug scan if it was packaged under a different top-level folder.
     *
     * @return true|\WP_Error
     */
    private function activate_main()
    {
        if (!function_exists('activate_plugin')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $basename = $this->resolve_main_basename();
        if ($basename === '') {
            return new \WP_Error(
                'main_not_found',
                __('MotionKit was installed but its plugin file could not be located.', 'motionkit-with-gsap')
            );
        }

        // Silent activation — do not let a stray activation-time notice from the
        // main plugin abort this request.
        $activated = activate_plugin($basename, '', false, true);

        if (is_wp_error($activated)) {
            return $activated;
        }

        return true;
    }

    /**
     * Is the main plugin active?
     *
     * @return bool
     */
    private function is_main_active(): bool
    {
        // Prefer the constant the main plugin defines on load — cheapest and
        // does not require the plugin.php include.
        if (defined('MOTIONKIT_VERSION')) {
            return true;
        }
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        return is_plugin_active($this->resolve_main_basename() ?: self::MAIN_PLUGIN_BASENAME);
    }

    /**
     * Is the main plugin present on disk (active or not)?
     *
     * @return bool
     */
    private function is_main_installed(): bool
    {
        return $this->resolve_main_basename() !== '';
    }

    /**
     * Find the main plugin's basename among installed plugins. Matches the
     * expected basename first, then any plugin whose folder is the main slug.
     *
     * @return string Basename like "motionkit/motionkit.php", or '' if not found.
     */
    private function resolve_main_basename(): string
    {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $all = get_plugins();

        if (isset($all[self::MAIN_PLUGIN_BASENAME])) {
            return self::MAIN_PLUGIN_BASENAME;
        }

        $prefix = self::MAIN_PLUGIN_SLUG . '/';
        foreach (array_keys($all) as $basename) {
            if (strpos($basename, $prefix) === 0) {
                return $basename;
            }
        }

        return '';
    }

    /**
     * Record an install error for the admin notice.
     *
     * @param string $message
     * @return void
     */
    private function store_error(string $message): void
    {
        set_transient(self::ERROR_TRANSIENT, $message, HOUR_IN_SECONDS);
    }

    /**
     * Admin banner for the missing-main-plugin states.
     * Prompts the administrator to install or activate MotionKit.
     *
     * @return void
     */
    public function render_notice(): void
    {
        if (!current_user_can('install_plugins') || !current_user_can('activate_plugins')) {
            return;
        }

        if ($this->is_main_active()) {
            delete_transient(self::ERROR_TRANSIENT);
            return;
        }

        $error     = get_transient(self::ERROR_TRANSIENT);
        $dismissed = (bool) get_option(self::DISMISS_RESTORE_FLAG);

        $reinstall_url = wp_nonce_url(
            admin_url('admin-post.php?action=' . self::RESTORE_ACTION),
            self::RESTORE_ACTION
        );
        $dismiss_url = wp_nonce_url(
            admin_url('admin-post.php?action=' . self::DISMISS_ACTION),
            self::DISMISS_ACTION
        );

        $is_installed = $this->is_main_installed();
        $button_label = $is_installed
            ? __('Activate MotionKit', 'motionkit-with-gsap')
            : __('Install & Activate MotionKit', 'motionkit-with-gsap');

        if ($error !== false) {
            delete_transient(self::ERROR_TRANSIENT);
            ?>
            <div class="notice notice-error is-dismissible">
                <p>
                    <strong><?php esc_html_e('MotionKit Connector:', 'motionkit-with-gsap'); ?></strong>
                    <?php esc_html_e('Failed to set up the MotionKit core plugin.', 'motionkit-with-gsap'); ?>
                    <?php echo esc_html($error); ?>
                </p>
                <p>
                    <a href="<?php echo esc_url($reinstall_url); ?>" class="button button-primary">
                        <?php echo esc_html($button_label); ?>
                    </a>
                </p>
            </div>
            <?php
            return;
        }

        if ($dismissed) {
            return;
        }

        ?>
        <div class="notice notice-warning">
            <p>
                <strong><?php esc_html_e('MotionKit Connector:', 'motionkit-with-gsap'); ?></strong>
                <?php
                if ($is_installed) {
                    esc_html_e('The MotionKit core plugin is installed but inactive. The connector requires the core plugin for admin settings and animations.', 'motionkit-with-gsap');
                } else {
                    esc_html_e('MotionKit Connector requires the MotionKit core plugin to be installed and active.', 'motionkit-with-gsap');
                }
                ?>
            </p>
            <p>
                <a href="<?php echo esc_url($reinstall_url); ?>" class="button button-primary">
                    <?php echo esc_html($button_label); ?>
                </a>
                <a href="<?php echo esc_url($dismiss_url); ?>" class="button button-link" style="margin-left:8px;">
                    <?php esc_html_e('Dismiss', 'motionkit-with-gsap'); ?>
                </a>
            </p>
        </div>
        <?php
    }
}
