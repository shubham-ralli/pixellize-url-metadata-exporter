<?php
/**
 * Plugin Name: Pixellize URL & Metadata Exporter
 * Description: Export URLs, titles, and metadata of posts, pages, and custom post types to CSV.
 * Version:     0.1
 * Author:      Pixellize
 * Author URI:  https://pixellize.io
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: pixellize-url-metadata-exporter
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
	exit;
}

define('PIXELLIZE_URL_EXPORTER_VERSION', '0.1');
define('PIXELLIZE_URL_EXPORTER_FILE', __FILE__);
define('PIXELLIZE_URL_EXPORTER_DIR', plugin_dir_path(__FILE__));
define('PIXELLIZE_URL_EXPORTER_URL', plugin_dir_url(__FILE__));
define('PIXELLIZE_URL_EXPORTER_SLUG', 'pixellize-url-metadata-exporter');

require_once PIXELLIZE_URL_EXPORTER_DIR . 'includes/class-pixellize-url-exporter.php';
require_once PIXELLIZE_URL_EXPORTER_DIR . 'includes/class-pixellize-url-exporter-admin.php';

Pixellize_URL_Exporter::init();

if (defined('WP_CLI') && WP_CLI) {
	require_once PIXELLIZE_URL_EXPORTER_DIR . 'includes/class-pixellize-url-exporter-cli.php';
}

function pixellize_url_exporter_init()
{
	new Pixellize_URL_Exporter_Admin();
}
add_action('plugins_loaded', 'pixellize_url_exporter_init');
