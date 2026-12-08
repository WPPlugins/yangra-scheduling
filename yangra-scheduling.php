<?php

/**
 * Plugin Name:       Yangra Scheduling
 * Plugin URI:        https://yangrasoft.com/yangra-scheduling
 * Description:       Yangra Scheduling lets visitors book appointments from your own WordPress site.
 * Version:           1.0.0
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            Suman Bhattarai
 * Author URI:        https://sumanbhattarai.com.np
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       yangra-scheduling
 * Domain Path:       /languages
 *
 * @package Yangra\Scheduling
 */
defined( 'ABSPATH' ) || exit;
define( 'YANGRA_SCHEDULING_VERSION', '1.0.0' );
define( 'YANGRA_SCHEDULING_FILE', __FILE__ );
define( 'YANGRA_SCHEDULING_PATH', plugin_dir_path( __FILE__ ) );
define( 'YANGRA_SCHEDULING_URL', plugin_dir_url( __FILE__ ) );
if ( !file_exists( YANGRA_SCHEDULING_PATH . 'vendor/autoload.php' ) ) {
    add_action( 'admin_notices', static function () {
        echo '<div class="notice notice-error"><p>';
        esc_html_e( 'Yangra Scheduling is missing its dependencies. Please run "composer install" in the plugin folder.', 'yangra-scheduling' );
        echo '</p></div>';
    } );
    return;
}
require_once YANGRA_SCHEDULING_PATH . 'vendor/autoload.php';
// Not autoloaded: it registers itself on plugins_loaded, and the newest copy any plugin loads wins.
require_once YANGRA_SCHEDULING_PATH . 'vendor/woocommerce/action-scheduler/action-scheduler.php';
if ( !function_exists( 'yangra_scheduling_fs' ) ) {
    /**
     * Returns the Freemius SDK instance (licensing, upgrades, opt-in). The SDK is loaded by Composer.
     *
     * @return Freemius
     */
    function yangra_scheduling_fs() {
        global $yangra_scheduling_fs;
        if ( !isset( $yangra_scheduling_fs ) ) {
            $yangra_scheduling_fs = fs_dynamic_init( array(
                'id'               => '43809',
                'slug'             => 'yangra-scheduling',
                'premium_slug'     => 'yangra-scheduling-pro',
                'type'             => 'plugin',
                'public_key'       => 'pk_a9400ffd3f103380ea6220bc7cb36',
                'is_premium'       => false,
                'premium_suffix'   => 'Pro',
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'is_org_compliant' => true,
                'anonymous_mode'   => true,
                'trial'            => array(
                    'days'               => 14,
                    'is_require_payment' => true,
                ),
                'menu'             => array(
                    'slug'    => 'yangra-scheduling',
                    'support' => false,
                ),
                'is_live'          => true,
            ) );
        }
        return $yangra_scheduling_fs;
    }

    yangra_scheduling_fs();
    // Freemius owns the uninstall hook, so there is no uninstall.php. The data goes here, if the owner asked.
    yangra_scheduling_fs()->add_action( 'after_uninstall', array(\Yangra\Scheduling\Uninstaller::class, 'uninstall') );
    /**
     * Fires after the Freemius SDK has been initialised for Yangra Scheduling.
     */
    do_action( 'yangra_scheduling_fs_loaded' );
}
register_activation_hook( __FILE__, array(\Yangra\Scheduling\Lifecycle::class, 'activate') );
register_deactivation_hook( __FILE__, array(\Yangra\Scheduling\Lifecycle::class, 'deactivate') );
add_action( 'plugins_loaded', array(\Yangra\Scheduling\Plugin::instance(), 'boot') );