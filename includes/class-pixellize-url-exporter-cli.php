<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * Export WordPress URLs and metadata from the command line.
 */
class Pixellize_URL_Exporter_CLI {

	/**
	 * Export posts to a CSV file.
	 *
	 * ## OPTIONS
	 *
	 * [--post-type=<type>]
	 * : Single post type slug, or `__all__` for every public post type.
	 * ---
	 * default: __all__
	 * ---
	 *
	 * [--statuses=<list>]
	 * : Comma-separated list of statuses. Use `__all__` for every status.
	 * ---
	 * default: publish
	 * ---
	 *
	 * [--fields=<list>]
	 * : Comma-separated list of field keys to include as columns.
	 * ---
	 * default: title,url
	 * ---
	 *
	 * [--authors=<ids>]
	 * : Comma-separated list of author user IDs.
	 *
	 * [--date-from=<date>]
	 * : Include posts published on or after this date (YYYY-MM-DD).
	 *
	 * [--date-to=<date>]
	 * : Include posts published on or before this date (YYYY-MM-DD).
	 *
	 * [--modified-from=<date>]
	 * : Include posts modified on or after this date (YYYY-MM-DD).
	 *
	 * [--modified-to=<date>]
	 * : Include posts modified on or before this date (YYYY-MM-DD).
	 *
	 * [--title-contains=<text>]
	 * : Match posts whose title contains this text.
	 *
	 * [--featured-image=<value>]
	 * : Filter by featured image presence. Accepts `yes` or `no`.
	 *
	 * [--tax=<taxonomy>]
	 * : Taxonomy slug to filter by.
	 *
	 * [--terms=<ids>]
	 * : Comma-separated term IDs in the chosen taxonomy.
	 *
	 * [--limit=<n>]
	 * : Maximum number of rows. Use -1 for no limit.
	 * ---
	 * default: -1
	 * ---
	 *
	 * [--out=<file>]
	 * : Output file path. When omitted, writes to pixellize-url-export-<timestamp>.csv in the
	 * : system temp directory (never the web root) to avoid exposing private or draft content.
	 *
	 * ## EXAMPLES
	 *
	 *     wp pixellize-url-exporter export --fields=title,url --out=posts.csv
	 *     wp pixellize-url-exporter export --post-type=page --statuses=publish,draft
	 *     wp pixellize-url-exporter export --authors=2,4 --date-from=2025-01-01 --out=team.csv
	 *
	 * @when after_wp_load
	 */
	public function export( $args, $assoc_args ) {
		$params = array(
			'post_type'      => \WP_CLI\Utils\get_flag_value( $assoc_args, 'post-type', '__all__' ),
			'statuses'       => $this->csv_to_array( \WP_CLI\Utils\get_flag_value( $assoc_args, 'statuses', 'publish' ) ),
			'fields'         => $this->csv_to_array( \WP_CLI\Utils\get_flag_value( $assoc_args, 'fields', 'title,url' ) ),
			'authors'        => array_map( 'absint', $this->csv_to_array( \WP_CLI\Utils\get_flag_value( $assoc_args, 'authors', '' ) ) ),
			'date_from'      => (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'date-from', '' ),
			'date_to'        => (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'date-to', '' ),
			'modified_from'  => (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'modified-from', '' ),
			'modified_to'    => (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'modified-to', '' ),
			'title_contains' => (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'title-contains', '' ),
			'featured_image' => (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'featured-image', '' ),
			'tax_taxonomy'   => (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'tax', '' ),
			'tax_terms'      => array_map( 'absint', $this->csv_to_array( \WP_CLI\Utils\get_flag_value( $assoc_args, 'terms', '' ) ) ),
			'limit'          => (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'limit', -1 ),
		);

		$out = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'out', '' );
		if ( '' === $out ) {
			// Default to the system temp directory, not the current working directory
			// (often the public web root), so a default export of private or draft
			// content is never written to a web-accessible location. The random token
			// makes the path unpredictable, so another local user cannot pre-plant a
			// symlink at it to redirect the write ( fopen 'w' follows symlinks ).
			$out = \WP_CLI\Utils\get_temp_dir() . sprintf(
				'pixellize-url-export-%s-%s.csv',
				gmdate( 'Y-m-d-His' ),
				wp_generate_password( 12, false )
			);
		}

		WP_CLI::log( sprintf( 'Exporting to %s ...', $out ) );

		$exporter = new Pixellize_URL_Exporter();

		// Print row count up front so the user knows what to expect.
		$count = $exporter->count_rows( $params );
		WP_CLI::log( sprintf( 'Matching rows: %d', $count ) );

		$result = $exporter->export_to_file( $params, $out );

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
			return;
		}

		WP_CLI::success( sprintf( 'Wrote %d rows to %s', $result, $out ) );
	}

	/**
	 * List available export field keys.
	 *
	 * ## EXAMPLES
	 *
	 *     wp pixellize-url-exporter fields
	 *
	 * @when after_wp_load
	 */
	public function fields() {
		$fields = Pixellize_URL_Exporter::get_available_fields();
		$items  = array();
		foreach ( $fields as $key => $label ) {
			$items[] = array(
				'key'   => $key,
				'label' => $label,
			);
		}
		\WP_CLI\Utils\format_items( 'table', $items, array( 'key', 'label' ) );
	}

	private function csv_to_array( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return array();
		}
		return array_values( array_filter( array_map( 'trim', explode( ',', $value ) ) ) );
	}
}

WP_CLI::add_command( 'pixellize-url-exporter', 'Pixellize_URL_Exporter_CLI' );
