<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Pixellize_URL_Exporter_Admin {

	const MENU_SLUG = 'pixellize-url-metadata-exporter';
	const NONCE_ACTION = 'pixellize_url_exporter_export';
	const NONCE_NAME = 'pixellize_url_exporter_nonce';
	const USER_META_KEY = 'pixellize_url_exporter_settings';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'handle_export' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	public function register_menu() {
		add_management_page(
			__( 'Pixellize URL & Metadata Exporter', 'pixellize-url-metadata-exporter' ),
			__( 'Export URLs & Metadata', 'pixellize-url-metadata-exporter' ),
			'export',
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);
	}

	public function enqueue_assets( $hook ) {
		if ( 'tools_page_' . self::MENU_SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'pixellize-url-exporter-admin',
			PIXELLIZE_URL_EXPORTER_URL . 'assets/css/admin.css',
			array(),
			PIXELLIZE_URL_EXPORTER_VERSION
		);
		wp_enqueue_script(
			'pixellize-url-exporter-admin',
			PIXELLIZE_URL_EXPORTER_URL . 'assets/js/admin.js',
			array(),
			PIXELLIZE_URL_EXPORTER_VERSION,
			true
		);
		wp_localize_script(
			'pixellize-url-exporter-admin',
			'pixellizeUrlExporter',
			array(
				'restUrl'     => esc_url_raw( rest_url( 'pixellize-url-exporter/v1/count' ) ),
				'restTerms'   => esc_url_raw( rest_url( 'pixellize-url-exporter/v1/terms' ) ),
				'restNonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'        => array(
					'calculating' => __( 'Calculating row count…', 'pixellize-url-metadata-exporter' ),
					/* translators: %s: row count number */
					'willExport'  => __( 'Will export %s rows', 'pixellize-url-metadata-exporter' ),
					/* translators: 1: limit, 2: found rows */
					'willExportLimited' => __( 'Will export %1$s of %2$s matching rows', 'pixellize-url-metadata-exporter' ),
					'noMatch'     => __( 'No matching rows', 'pixellize-url-metadata-exporter' ),
					'failed'      => __( 'Could not get count', 'pixellize-url-metadata-exporter' ),
					'loadingTerms' => __( 'Loading terms…', 'pixellize-url-metadata-exporter' ),
					'noTerms'      => __( 'No terms found in this taxonomy.', 'pixellize-url-metadata-exporter' ),
					'searchTerms'  => __( 'Search terms…', 'pixellize-url-metadata-exporter' ),
				),
			)
		);
	}

	public function register_rest_routes() {
		register_rest_route(
			'pixellize-url-exporter/v1',
			'/count',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_count' ),
				'permission_callback' => function () {
					return current_user_can( 'export' );
				},
			)
		);
		register_rest_route(
			'pixellize-url-exporter/v1',
			'/terms',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_terms' ),
				'permission_callback' => function () {
					return current_user_can( 'export' );
				},
			)
		);
	}

	public function rest_terms( $request ) {
		$tax = sanitize_key( (string) $request->get_param( 'taxonomy' ) );
		if ( '' === $tax || ! taxonomy_exists( $tax ) ) {
			return rest_ensure_response( array() );
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $tax,
				'hide_empty' => false,
				'number'     => (int) apply_filters( 'pixellize_url_exporter_terms_limit', 500 ),
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return rest_ensure_response( array() );
		}
		$items = array();
		foreach ( $terms as $t ) {
			$items[] = array(
				'id'   => (int) $t->term_id,
				'name' => (string) $t->name,
			);
		}
		return rest_ensure_response( $items );
	}

	public function rest_count( $request ) {
		$args = array(
			'post_type'      => $request->get_param( 'post_type' ) ? sanitize_key( $request->get_param( 'post_type' ) ) : '__all__',
			'statuses'       => array_map( 'sanitize_key', (array) $request->get_param( 'statuses' ) ),
			'fields'         => array( 'title' ),
			'limit'          => -1,
			'date_from'      => $request->get_param( 'date_from' ) ? sanitize_text_field( $request->get_param( 'date_from' ) ) : '',
			'date_to'        => $request->get_param( 'date_to' ) ? sanitize_text_field( $request->get_param( 'date_to' ) ) : '',
			'modified_from'  => $request->get_param( 'modified_from' ) ? sanitize_text_field( $request->get_param( 'modified_from' ) ) : '',
			'modified_to'    => $request->get_param( 'modified_to' ) ? sanitize_text_field( $request->get_param( 'modified_to' ) ) : '',
			'authors'        => array_map( 'absint', (array) $request->get_param( 'authors' ) ),
			'title_contains' => $request->get_param( 'title_contains' ) ? sanitize_text_field( $request->get_param( 'title_contains' ) ) : '',
			'featured_image' => $request->get_param( 'featured_image' ) ? sanitize_key( $request->get_param( 'featured_image' ) ) : '',
			'tax_taxonomy'   => $request->get_param( 'tax_taxonomy' ) ? sanitize_key( $request->get_param( 'tax_taxonomy' ) ) : '',
			'tax_terms'      => array_map( 'absint', (array) $request->get_param( 'tax_terms' ) ),
		);

		$exporter = new Pixellize_URL_Exporter();
		$count    = $exporter->count_rows( $args );

		return rest_ensure_response( array( 'count' => $count ) );
	}

	public function handle_export() {
		if ( ! isset( $_POST['pixellize_url_exporter_action'] ) || 'export' !== $_POST['pixellize_url_exporter_action'] ) {
			return;
		}
		if ( ! current_user_can( 'export' ) ) {
			wp_die( esc_html__( 'You do not have permission to export.', 'pixellize-url-metadata-exporter' ) );
		}
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			wp_die( esc_html__( 'Security check failed.', 'pixellize-url-metadata-exporter' ) );
		}

		$args = array(
			'post_type'      => isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '__all__',
			'statuses'       => isset( $_POST['statuses'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['statuses'] ) ) : array(),
			'fields'         => isset( $_POST['fields'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['fields'] ) ) : array(),
			'limit'          => isset( $_POST['limit'] ) ? intval( $_POST['limit'] ) : -1,
			'date_from'      => isset( $_POST['date_from'] ) ? sanitize_text_field( wp_unslash( $_POST['date_from'] ) ) : '',
			'date_to'        => isset( $_POST['date_to'] ) ? sanitize_text_field( wp_unslash( $_POST['date_to'] ) ) : '',
			'modified_from'  => isset( $_POST['modified_from'] ) ? sanitize_text_field( wp_unslash( $_POST['modified_from'] ) ) : '',
			'modified_to'    => isset( $_POST['modified_to'] ) ? sanitize_text_field( wp_unslash( $_POST['modified_to'] ) ) : '',
			'authors'        => isset( $_POST['authors'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['authors'] ) ) : array(),
			'title_contains' => isset( $_POST['title_contains'] ) ? sanitize_text_field( wp_unslash( $_POST['title_contains'] ) ) : '',
			'featured_image' => isset( $_POST['featured_image'] ) ? sanitize_key( wp_unslash( $_POST['featured_image'] ) ) : '',
			'tax_taxonomy'   => isset( $_POST['tax_taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['tax_taxonomy'] ) ) : '',
			'tax_terms'      => isset( $_POST['tax_terms'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['tax_terms'] ) ) : array(),
		);

		// Remember settings per user.
		update_user_meta( get_current_user_id(), self::USER_META_KEY, $args );

		$exporter = new Pixellize_URL_Exporter();
		$exporter->export( $args );
	}

	private function get_saved_settings() {
		$saved    = get_user_meta( get_current_user_id(), self::USER_META_KEY, true );
		$defaults = array(
			'post_type'      => '__all__',
			'statuses'       => array( 'publish' ),
			'fields'         => array( 'title', 'url' ),
			'limit'          => -1,
			'date_from'      => '',
			'date_to'        => '',
			'modified_from'  => '',
			'modified_to'    => '',
			'authors'        => array(),
			'title_contains' => '',
			'featured_image' => '',
			'tax_taxonomy'   => '',
			'tax_terms'      => array(),
		);
		if ( ! is_array( $saved ) ) {
			return $defaults;
		}
		return wp_parse_args( $saved, $defaults );
	}

	public function render_page() {
		$post_types = Pixellize_URL_Exporter::get_exportable_post_types();
		$fields     = Pixellize_URL_Exporter::get_available_fields();
		$statuses   = array(
			'publish' => __( 'Published', 'pixellize-url-metadata-exporter' ),
			'pending' => __( 'Pending', 'pixellize-url-metadata-exporter' ),
			'draft'   => __( 'Draft & Auto Draft', 'pixellize-url-metadata-exporter' ),
			'future'  => __( 'Future Scheduled', 'pixellize-url-metadata-exporter' ),
			'private' => __( 'Private', 'pixellize-url-metadata-exporter' ),
			'trash'   => __( 'Trashed', 'pixellize-url-metadata-exporter' ),
		);
		$authors = get_users(
			array(
				'has_published_posts' => true,
				'orderby'             => 'display_name',
				'order'               => 'ASC',
				'fields'              => array( 'ID', 'display_name', 'user_login' ),
			)
		);

		$saved                = $this->get_saved_settings();
		$saved_post_type      = $saved['post_type'];
		$saved_statuses       = (array) $saved['statuses'];
		$saved_status_all     = in_array( '__all__', $saved_statuses, true );
		$saved_fields         = (array) $saved['fields'];
		$saved_authors        = array_map( 'absint', (array) $saved['authors'] );
		$saved_date_from      = $saved['date_from'];
		$saved_date_to        = $saved['date_to'];
		$saved_modified_from  = $saved['modified_from'];
		$saved_modified_to    = $saved['modified_to'];
		$saved_title          = $saved['title_contains'];
		$saved_featured       = $saved['featured_image'];
		$saved_tax_taxonomy   = $saved['tax_taxonomy'];
		$saved_tax_terms      = array_map( 'absint', (array) $saved['tax_terms'] );
		$saved_limit          = $saved['limit'];

		$public_taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );

		$filter_open = ( '' !== $saved_date_from ) || ( '' !== $saved_date_to ) || ! empty( $saved_authors )
			|| ( '' !== $saved_modified_from ) || ( '' !== $saved_modified_to )
			|| ( '' !== $saved_title ) || ( '' !== $saved_featured )
			|| ( '' !== $saved_tax_taxonomy );
		$advanced_open = ( -1 !== (int) $saved_limit );
		?>
		<div class="wrap pixellize-url-exporter-wrap">
			<h1><?php esc_html_e( 'Export URLs & Metadata', 'pixellize-url-metadata-exporter' ); ?></h1>

			<div class="pixellize-url-exporter-panel">
				<form method="post" action="" class="pixellize-url-exporter-form" id="pixellize-url-exporter-form">
					<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME ); ?>
					<input type="hidden" name="pixellize_url_exporter_action" value="export" />

					<div class="pixellize-url-exporter-row">
						<div class="pixellize-url-exporter-row-label">
							<?php esc_html_e( 'Select a Post Type to Extract Data:', 'pixellize-url-metadata-exporter' ); ?>
						</div>
						<div class="pixellize-url-exporter-row-control">
							<ul class="pixellize-url-exporter-list">
								<li>
									<label>
										<input type="radio" name="post_type" value="__all__" <?php checked( '__all__', $saved_post_type ); ?> />
										<?php esc_html_e( 'All Types (pages, posts, and custom post types)', 'pixellize-url-metadata-exporter' ); ?>
									</label>
								</li>
								<?php foreach ( $post_types as $slug => $obj ) : ?>
									<li>
										<label>
											<input type="radio" name="post_type" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $slug, $saved_post_type ); ?> />
											<?php echo esc_html( $obj->labels->name ); ?>
										</label>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					</div>

					<div class="pixellize-url-exporter-row">
						<div class="pixellize-url-exporter-row-label">
							<?php esc_html_e( 'Export Fields:', 'pixellize-url-metadata-exporter' ); ?>
						</div>
						<div class="pixellize-url-exporter-row-control">
							<ul class="pixellize-url-exporter-list">
								<?php foreach ( $fields as $key => $label ) : ?>
									<li>
										<label>
											<input type="checkbox" name="fields[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $saved_fields, true ) ); ?> />
											<?php echo esc_html( $label ); ?>
										</label>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					</div>

					<div class="pixellize-url-exporter-row">
						<div class="pixellize-url-exporter-row-label">
							<?php esc_html_e( 'Post Status:', 'pixellize-url-metadata-exporter' ); ?>
						</div>
						<div class="pixellize-url-exporter-row-control">
							<ul class="pixellize-url-exporter-list">
								<?php foreach ( $statuses as $key => $label ) : ?>
									<li>
										<label>
											<input type="checkbox" name="statuses[]" value="<?php echo esc_attr( $key ); ?>" data-status-item <?php checked( in_array( $key, $saved_statuses, true ) ); ?> />
											<?php echo esc_html( $label ); ?>
										</label>
									</li>
								<?php endforeach; ?>
								<li>
									<label>
										<input type="checkbox" name="statuses[]" value="__all__" data-status-all <?php checked( $saved_status_all ); ?> />
										<?php esc_html_e( 'All (Published, Pending, Draft, Future Scheduled, Private & Trash)', 'pixellize-url-metadata-exporter' ); ?>
									</label>
								</li>
							</ul>
						</div>
					</div>

					<div class="pixellize-url-exporter-row">
						<div class="pixellize-url-exporter-row-label">&nbsp;</div>
						<div class="pixellize-url-exporter-row-control">
							<a href="#" class="pixellize-url-exporter-link-toggle" data-target="pixellize-url-exporter-filters-panel" data-show="<?php esc_attr_e( 'Show Filter Options', 'pixellize-url-metadata-exporter' ); ?>" data-hide="<?php esc_attr_e( 'Hide Filter Options', 'pixellize-url-metadata-exporter' ); ?>"><?php echo esc_html( $filter_open ? __( 'Hide Filter Options', 'pixellize-url-metadata-exporter' ) : __( 'Show Filter Options', 'pixellize-url-metadata-exporter' ) ); ?></a>

							<div id="pixellize-url-exporter-filters-panel" class="pixellize-url-exporter-subpanel" <?php echo $filter_open ? '' : 'hidden'; ?>>
								<div class="pixellize-url-exporter-subrow">
									<div class="pixellize-url-exporter-sublabel"><?php esc_html_e( 'Title Contains:', 'pixellize-url-metadata-exporter' ); ?></div>
									<div class="pixellize-url-exporter-subcontrol">
										<input type="text" name="title_contains" id="pixellize-url-exporter-title-contains" value="<?php echo esc_attr( $saved_title ); ?>" placeholder="<?php esc_attr_e( 'e.g. how to', 'pixellize-url-metadata-exporter' ); ?>" />
										<p class="pixellize-url-exporter-help"><?php esc_html_e( 'Match posts whose title contains this text.', 'pixellize-url-metadata-exporter' ); ?></p>
									</div>
								</div>

								<div class="pixellize-url-exporter-subrow">
									<div class="pixellize-url-exporter-sublabel"><?php esc_html_e( 'Featured Image:', 'pixellize-url-metadata-exporter' ); ?></div>
									<div class="pixellize-url-exporter-subcontrol pixellize-url-exporter-radio-row">
										<label>
											<input type="radio" name="featured_image" value="" <?php checked( '', $saved_featured ); ?> />
											<?php esc_html_e( 'Any', 'pixellize-url-metadata-exporter' ); ?>
										</label>
										<label>
											<input type="radio" name="featured_image" value="yes" <?php checked( 'yes', $saved_featured ); ?> />
											<?php esc_html_e( 'Has featured image', 'pixellize-url-metadata-exporter' ); ?>
										</label>
										<label>
											<input type="radio" name="featured_image" value="no" <?php checked( 'no', $saved_featured ); ?> />
											<?php esc_html_e( 'No featured image', 'pixellize-url-metadata-exporter' ); ?>
										</label>
									</div>
								</div>

								<div class="pixellize-url-exporter-subrow">
									<div class="pixellize-url-exporter-sublabel"><?php esc_html_e( 'Published Date Range:', 'pixellize-url-metadata-exporter' ); ?></div>
									<div class="pixellize-url-exporter-subcontrol">
										<label class="pixellize-url-exporter-date-field">
											<span><?php esc_html_e( 'From', 'pixellize-url-metadata-exporter' ); ?></span>
											<input type="date" name="date_from" value="<?php echo esc_attr( $saved_date_from ); ?>" />
										</label>
										<label class="pixellize-url-exporter-date-field">
											<span><?php esc_html_e( 'To', 'pixellize-url-metadata-exporter' ); ?></span>
											<input type="date" name="date_to" value="<?php echo esc_attr( $saved_date_to ); ?>" />
										</label>
									</div>
								</div>

								<div class="pixellize-url-exporter-subrow">
									<div class="pixellize-url-exporter-sublabel"><?php esc_html_e( 'Modified Date Range:', 'pixellize-url-metadata-exporter' ); ?></div>
									<div class="pixellize-url-exporter-subcontrol">
										<label class="pixellize-url-exporter-date-field">
											<span><?php esc_html_e( 'From', 'pixellize-url-metadata-exporter' ); ?></span>
											<input type="date" name="modified_from" value="<?php echo esc_attr( $saved_modified_from ); ?>" />
										</label>
										<label class="pixellize-url-exporter-date-field">
											<span><?php esc_html_e( 'To', 'pixellize-url-metadata-exporter' ); ?></span>
											<input type="date" name="modified_to" value="<?php echo esc_attr( $saved_modified_to ); ?>" />
										</label>
									</div>
								</div>

								<div class="pixellize-url-exporter-subrow">
									<div class="pixellize-url-exporter-sublabel"><?php esc_html_e( 'Filter by Term:', 'pixellize-url-metadata-exporter' ); ?></div>
									<div class="pixellize-url-exporter-subcontrol">
										<select name="tax_taxonomy" id="pixellize-url-exporter-tax-taxonomy" class="pixellize-url-exporter-tax-select">
											<option value=""><?php esc_html_e( '— None —', 'pixellize-url-metadata-exporter' ); ?></option>
											<?php foreach ( $public_taxonomies as $tx ) : ?>
												<option value="<?php echo esc_attr( $tx->name ); ?>" <?php selected( $tx->name, $saved_tax_taxonomy ); ?>>
													<?php echo esc_html( $tx->labels->singular_name . ' (' . $tx->name . ')' ); ?>
												</option>
											<?php endforeach; ?>
										</select>

										<div id="pixellize-url-exporter-tax-wrap" class="pixellize-url-exporter-tax-wrap" <?php echo ( '' !== $saved_tax_taxonomy ) ? '' : 'hidden'; ?>>
											<input
												type="search"
												id="pixellize-url-exporter-tax-search"
												class="pixellize-url-exporter-tax-search"
												placeholder="<?php esc_attr_e( 'Search terms…', 'pixellize-url-metadata-exporter' ); ?>"
												aria-label="<?php esc_attr_e( 'Search terms', 'pixellize-url-metadata-exporter' ); ?>"
											/>
											<div
												id="pixellize-url-exporter-tax-list"
												class="pixellize-url-exporter-tax-list"
												data-saved-terms="<?php echo esc_attr( wp_json_encode( $saved_tax_terms ) ); ?>"
											>
												<p class="pixellize-url-exporter-empty pixellize-url-exporter-tax-loading" hidden><?php esc_html_e( 'Loading terms…', 'pixellize-url-metadata-exporter' ); ?></p>
												<p class="pixellize-url-exporter-empty pixellize-url-exporter-tax-empty" hidden><?php esc_html_e( 'No terms found in this taxonomy.', 'pixellize-url-metadata-exporter' ); ?></p>
											</div>
											<p class="pixellize-url-exporter-help"><?php esc_html_e( 'Leave all unchecked to include every term in this taxonomy.', 'pixellize-url-metadata-exporter' ); ?></p>
										</div>
									</div>
								</div>

								<div class="pixellize-url-exporter-subrow">
									<div class="pixellize-url-exporter-sublabel"><?php esc_html_e( 'By Author:', 'pixellize-url-metadata-exporter' ); ?></div>
									<div class="pixellize-url-exporter-subcontrol">
										<input
											type="search"
											id="pixellize-url-exporter-author-search"
											class="pixellize-url-exporter-author-search"
											placeholder="<?php esc_attr_e( 'Search by name…', 'pixellize-url-metadata-exporter' ); ?>"
											aria-label="<?php esc_attr_e( 'Search authors', 'pixellize-url-metadata-exporter' ); ?>"
										/>
										<div class="pixellize-url-exporter-author-list" role="group">
											<?php if ( empty( $authors ) ) : ?>
												<p class="pixellize-url-exporter-empty"><?php esc_html_e( 'No authors found.', 'pixellize-url-metadata-exporter' ); ?></p>
											<?php else : ?>
												<?php foreach ( $authors as $user ) : ?>
													<label class="pixellize-url-exporter-author-item" data-name="<?php echo esc_attr( strtolower( $user->display_name . ' ' . $user->user_login ) ); ?>">
														<input type="checkbox" name="authors[]" value="<?php echo esc_attr( $user->ID ); ?>" <?php checked( in_array( (int) $user->ID, $saved_authors, true ) ); ?> />
														<?php echo esc_html( $user->display_name ); ?>
													</label>
												<?php endforeach; ?>
												<p class="pixellize-url-exporter-empty pixellize-url-exporter-empty--search" hidden><?php esc_html_e( 'No authors match your search.', 'pixellize-url-metadata-exporter' ); ?></p>
											<?php endif; ?>
										</div>
										<p class="pixellize-url-exporter-help"><?php esc_html_e( 'Leave all unchecked to include every author.', 'pixellize-url-metadata-exporter' ); ?></p>
									</div>
								</div>
							</div>
						</div>
					</div>

					<div class="pixellize-url-exporter-row">
						<div class="pixellize-url-exporter-row-label">&nbsp;</div>
						<div class="pixellize-url-exporter-row-control">
							<a href="#" class="pixellize-url-exporter-link-toggle" data-target="pixellize-url-exporter-advanced-panel" data-show="<?php esc_attr_e( 'Show Advanced Options', 'pixellize-url-metadata-exporter' ); ?>" data-hide="<?php esc_attr_e( 'Hide Advanced Options', 'pixellize-url-metadata-exporter' ); ?>"><?php echo esc_html( $advanced_open ? __( 'Hide Advanced Options', 'pixellize-url-metadata-exporter' ) : __( 'Show Advanced Options', 'pixellize-url-metadata-exporter' ) ); ?></a>

							<div id="pixellize-url-exporter-advanced-panel" class="pixellize-url-exporter-subpanel" <?php echo $advanced_open ? '' : 'hidden'; ?>>
								<div class="pixellize-url-exporter-subrow">
									<div class="pixellize-url-exporter-sublabel"><?php esc_html_e( 'Row Limit:', 'pixellize-url-metadata-exporter' ); ?></div>
									<div class="pixellize-url-exporter-subcontrol">
										<input type="number" name="limit" id="pixellize-url-exporter-limit" value="<?php echo esc_attr( $saved_limit ); ?>" min="-1" step="1" />
										<p class="pixellize-url-exporter-help"><?php esc_html_e( 'Use -1 for no limit.', 'pixellize-url-metadata-exporter' ); ?></p>
									</div>
								</div>
							</div>
						</div>
					</div>

					<div class="pixellize-url-exporter-actionbar">
						<div class="pixellize-url-exporter-rowcount" id="pixellize-url-exporter-rowcount" aria-live="polite">
							<?php esc_html_e( 'Calculating row count…', 'pixellize-url-metadata-exporter' ); ?>
						</div>
						<button type="submit" class="button button-primary button-large pixellize-url-exporter-export-btn"><?php esc_html_e( 'Export Now', 'pixellize-url-metadata-exporter' ); ?></button>
					</div>
				</form>
			</div>
		</div>
		<?php
	}
}
