<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Pixellize_URL_Exporter {

	const AVAILABLE_STATUSES = array( 'publish', 'pending', 'draft', 'auto-draft', 'future', 'private', 'trash' );

	const DEFAULT_BATCH_SIZE = 500;

	public static function init() {
		add_filter( 'posts_where', array( __CLASS__, 'filter_title_where' ), 10, 2 );
	}

	public static function filter_title_where( $where, $query ) {
		$search = $query->get( 'pixellize_url_exporter_title_search' );
		if ( empty( $search ) ) {
			return $where;
		}
		global $wpdb;
		$like   = '%' . $wpdb->esc_like( (string) $search ) . '%';
		$where .= $wpdb->prepare( " AND {$wpdb->posts}.post_title LIKE %s", $like );
		return $where;
	}

	/**
	 * Available export fields. Filterable via `pixellize_url_exporter_fields`.
	 */
	public static function get_available_fields() {
		$fields = array(
			'post_id'       => __( 'Post ID', 'pixellize-url-metadata-exporter' ),
			'title'         => __( 'Title', 'pixellize-url-metadata-exporter' ),
			'url'           => __( 'URL', 'pixellize-url-metadata-exporter' ),
			'categories'    => __( 'Categories', 'pixellize-url-metadata-exporter' ),
			'category_urls' => __( 'Category URLs', 'pixellize-url-metadata-exporter' ),
			'tags'          => __( 'Tags', 'pixellize-url-metadata-exporter' ),
			'tag_urls'      => __( 'Tag URLs', 'pixellize-url-metadata-exporter' ),
			'author'        => __( 'Author', 'pixellize-url-metadata-exporter' ),
			'date'          => __( 'Published Date', 'pixellize-url-metadata-exporter' ),
			'modified'      => __( 'Modified Date', 'pixellize-url-metadata-exporter' ),
			'status'        => __( 'Status', 'pixellize-url-metadata-exporter' ),
		);
		return apply_filters( 'pixellize_url_exporter_fields', $fields );
	}

	public static function get_exportable_post_types() {
		$types = get_post_types(
			array(
				'public' => true,
			),
			'objects'
		);
		unset( $types['attachment'] );
		return $types;
	}

	private function resolve_args( $args ) {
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
		$args = wp_parse_args( $args, $defaults );

		$post_type = sanitize_key( $args['post_type'] );
		if ( '__all__' === $post_type || '' === $post_type ) {
			$post_types = array_keys( self::get_exportable_post_types() );
		} else {
			$post_types = array( $post_type );
		}

		$raw_statuses = array_filter( array_map( 'sanitize_key', (array) $args['statuses'] ) );

		if ( in_array( '__all__', $raw_statuses, true ) ) {
			$statuses = self::AVAILABLE_STATUSES;
		} else {
			$statuses = array();
			foreach ( $raw_statuses as $s ) {
				if ( 'draft' === $s ) {
					$statuses[] = 'draft';
					$statuses[] = 'auto-draft';
				} elseif ( in_array( $s, self::AVAILABLE_STATUSES, true ) ) {
					$statuses[] = $s;
				}
			}
			$statuses = array_unique( $statuses );
		}

		if ( empty( $statuses ) ) {
			$statuses = array( 'publish' );
		}

		$fields = array_values( array_filter( array_map( 'sanitize_key', (array) $args['fields'] ) ) );
		if ( empty( $fields ) ) {
			$fields = array( 'title', 'url' );
		}

		$authors = array_filter( array_map( 'absint', (array) $args['authors'] ) );

		$title_contains = trim( (string) $args['title_contains'] );

		$featured_image = sanitize_key( $args['featured_image'] );
		if ( ! in_array( $featured_image, array( 'yes', 'no' ), true ) ) {
			$featured_image = '';
		}

		$tax_taxonomy = sanitize_key( $args['tax_taxonomy'] );
		$tax_terms    = array_filter( array_map( 'absint', (array) $args['tax_terms'] ) );
		if ( '' !== $tax_taxonomy && ! taxonomy_exists( $tax_taxonomy ) ) {
			$tax_taxonomy = '';
			$tax_terms    = array();
		}

		return array(
			'post_types'     => $post_types,
			'statuses'       => $statuses,
			'fields'         => $fields,
			'limit'          => (int) $args['limit'],
			'date_from'      => $args['date_from'],
			'date_to'        => $args['date_to'],
			'modified_from'  => (string) $args['modified_from'],
			'modified_to'    => (string) $args['modified_to'],
			'authors'        => $authors,
			'title_contains' => $title_contains,
			'featured_image' => $featured_image,
			'tax_taxonomy'   => $tax_taxonomy,
			'tax_terms'      => $tax_terms,
		);
	}

	private function build_query_args( $resolved ) {
		$query_args = array(
			'post_type'              => $resolved['post_types'],
			'post_status'            => $resolved['statuses'],
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'suppress_filters'       => false,
		);

		if ( ! empty( $resolved['authors'] ) ) {
			$query_args['author__in'] = $resolved['authors'];
		}

		$date_queries = array();

		$publish = array();
		if ( ! empty( $resolved['date_from'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $resolved['date_from'] ) ) {
			$publish['after'] = $resolved['date_from'] . ' 00:00:00';
		}
		if ( ! empty( $resolved['date_to'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $resolved['date_to'] ) ) {
			$publish['before'] = $resolved['date_to'] . ' 23:59:59';
		}
		if ( ! empty( $publish ) ) {
			$publish['inclusive'] = true;
			$date_queries[]       = $publish;
		}

		$modified = array();
		if ( ! empty( $resolved['modified_from'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $resolved['modified_from'] ) ) {
			$modified['after'] = $resolved['modified_from'] . ' 00:00:00';
		}
		if ( ! empty( $resolved['modified_to'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $resolved['modified_to'] ) ) {
			$modified['before'] = $resolved['modified_to'] . ' 23:59:59';
		}
		if ( ! empty( $modified ) ) {
			$modified['inclusive'] = true;
			$modified['column']    = 'post_modified';
			$date_queries[]        = $modified;
		}

		if ( ! empty( $date_queries ) ) {
			if ( count( $date_queries ) > 1 ) {
				$date_queries['relation'] = 'AND';
			}
			$query_args['date_query'] = $date_queries;
		}

		if ( 'yes' === $resolved['featured_image'] ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- intentional filter on featured image presence.
			$query_args['meta_query'] = array(
				array(
					'key'     => '_thumbnail_id',
					'compare' => 'EXISTS',
				),
			);
		} elseif ( 'no' === $resolved['featured_image'] ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- intentional filter on featured image presence.
			$query_args['meta_query'] = array(
				array(
					'key'     => '_thumbnail_id',
					'compare' => 'NOT EXISTS',
				),
			);
		}

		if ( ! empty( $resolved['tax_taxonomy'] ) && ! empty( $resolved['tax_terms'] ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- intentional taxonomy filter chosen by the user.
			$query_args['tax_query'] = array(
				array(
					'taxonomy' => $resolved['tax_taxonomy'],
					'field'    => 'term_id',
					'terms'    => $resolved['tax_terms'],
				),
			);
		}

		if ( '' !== $resolved['title_contains'] ) {
			$query_args['pixellize_url_exporter_title_search'] = $resolved['title_contains'];
		}

		/**
		 * Filter the WP_Query args used to fetch posts for export.
		 *
		 * @param array $query_args WP_Query arguments.
		 * @param array $resolved   Resolved export args.
		 */
		return apply_filters( 'pixellize_url_exporter_query_args', $query_args, $resolved );
	}

	public function count_rows( $args ) {
		$resolved   = $this->resolve_args( $args );
		$query_args = $this->build_query_args( $resolved );

		$query_args['posts_per_page'] = 1;
		$query_args['fields']         = 'ids';
		$query_args['no_found_rows']  = false;

		$query = new WP_Query( $query_args );
		return (int) $query->found_posts;
	}

	/**
	 * Stream CSV export to the browser as a download.
	 * Sets HTTP headers and exits.
	 */
	public function export( $args ) {
		$resolved = $this->resolve_args( $args );
		$filename = sprintf( 'pixellize-url-export-%s.csv', gmdate( 'Y-m-d-His' ) );

		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Lifting the time limit so very large exports can finish.
			@set_time_limit( 0 );
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		$writer = function ( $line ) {
			echo $line; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( function_exists( 'flush' ) ) {
				@flush(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		};

		$this->stream_csv( $resolved, $writer, true );
		exit;
	}

	/**
	 * Write CSV directly to a file path (used by WP-CLI).
	 *
	 * @return int|WP_Error Number of rows written, or WP_Error on failure.
	 */
	public function export_to_file( $args, $file_path ) {
		$resolved = $this->resolve_args( $args );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged
		$handle = @fopen( $file_path, 'w' );
		if ( ! $handle ) {
			return new WP_Error(
				'pixellize_url_exporter_open_failed',
				sprintf(
					/* translators: %s: file path */
					__( 'Could not open file for writing: %s', 'pixellize-url-metadata-exporter' ),
					$file_path
				)
			);
		}

		// Restrict to owner read/write so an export of private or draft content is
		// not left readable by other users on a shared host.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.PHP.NoSilencedErrors.Discouraged
		@chmod( $file_path, 0600 );

		$writer = function ( $line ) use ( $handle ) {
			fwrite( $handle, $line ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		};

		$rows = $this->stream_csv( $resolved, $writer, false );

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return $rows;
	}

	private function stream_csv( $resolved, callable $write, $check_aborted = true ) {
		$fields    = $resolved['fields'];
		$all_field = self::get_available_fields();

		// UTF-8 BOM for Excel.
		$write( "\xEF\xBB\xBF" );

		// Header row.
		$headers = array();
		foreach ( $fields as $field ) {
			$headers[] = isset( $all_field[ $field ] ) ? $all_field[ $field ] : $field;
		}
		$write( $this->csv_line( $headers ) );

		$base_query  = $this->build_query_args( $resolved );
		$batch_size  = (int) apply_filters( 'pixellize_url_exporter_batch_size', self::DEFAULT_BATCH_SIZE, $resolved );
		$batch_size  = max( 1, $batch_size );
		$limit       = (int) $resolved['limit'];
		$unlimited   = ( -1 === $limit );
		$remaining   = $unlimited ? PHP_INT_MAX : $limit;
		$offset      = 0;
		$needs_terms = $this->fields_need_terms( $fields );
		$rows        = 0;

		while ( $remaining > 0 ) {
			$this_batch = (int) min( $batch_size, $remaining );

			$query_args                   = $base_query;
			$query_args['posts_per_page'] = $this_batch;
			$query_args['offset']         = $offset;

			$posts = get_posts( $query_args );
			if ( empty( $posts ) ) {
				break;
			}

			if ( $needs_terms ) {
				$post_ids = wp_list_pluck( $posts, 'ID' );
				update_object_term_cache( $post_ids, $resolved['post_types'] );
			}

			// Buffer the whole batch and write once, so the browser flushes per
			// batch instead of per row (far less output overhead on large exports).
			$batch_out = '';
			foreach ( $posts as $post ) {
				$row = array();
				foreach ( $fields as $field ) {
					$row[] = $this->get_field_value( $post, $field );
				}
				$batch_out .= $this->csv_line( $row );
				++$rows;
			}
			$write( $batch_out );

			$fetched   = count( $posts );
			$remaining = $unlimited ? PHP_INT_MAX : ( $remaining - $fetched );
			$offset   += $fetched;

			unset( $posts );
			if ( isset( $post_ids ) ) {
				unset( $post_ids );
			}

			if ( $fetched < $this_batch ) {
				break;
			}
			if ( $check_aborted && connection_aborted() ) {
				break;
			}
		}

		return $rows;
	}

	private function fields_need_terms( $fields ) {
		foreach ( $fields as $f ) {
			if ( in_array( $f, array( 'categories', 'category_urls', 'tags', 'tag_urls' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	private function csv_line( $values ) {
		$out = array();
		foreach ( (array) $values as $value ) {
			$value = (string) $value;
			// Neutralize CSV formula injection: prefix cells that a spreadsheet would treat as a formula.
			if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r", "\n" ), true ) ) {
				$value = "'" . $value;
			}
			if ( preg_match( '/[",\r\n]/', $value ) ) {
				$out[] = '"' . str_replace( '"', '""', $value ) . '"';
			} else {
				$out[] = $value;
			}
		}
		return implode( ',', $out ) . "\r\n";
	}

	private function get_field_value( $post, $field ) {
		$value = '';
		switch ( $field ) {
			case 'post_id':
				$value = $post->ID;
				break;
			case 'title':
				$value = get_the_title( $post );
				break;
			case 'url':
				$value = get_permalink( $post );
				break;
			case 'date':
				$value = $post->post_date;
				break;
			case 'modified':
				$value = $post->post_modified;
				break;
			case 'status':
				$value = $post->post_status;
				break;
			case 'author':
				$user  = get_userdata( $post->post_author );
				$value = $user ? $user->display_name : '';
				break;
			case 'categories':
				$terms = get_the_terms( $post, 'category' );
				$value = ( ! $terms || is_wp_error( $terms ) ) ? '' : implode( ', ', wp_list_pluck( $terms, 'name' ) );
				break;
			case 'category_urls':
				$value = $this->term_urls_csv( $post, 'category' );
				break;
			case 'tags':
				$terms = get_the_terms( $post, 'post_tag' );
				$value = ( ! $terms || is_wp_error( $terms ) ) ? '' : implode( ', ', wp_list_pluck( $terms, 'name' ) );
				break;
			case 'tag_urls':
				$value = $this->term_urls_csv( $post, 'post_tag' );
				break;
		}

		/**
		 * Filter an individual field value before it is written to the CSV.
		 *
		 * @param mixed   $value Current value.
		 * @param string  $field Field key.
		 * @param WP_Post $post  Post object.
		 */
		return apply_filters( 'pixellize_url_exporter_field_value', $value, $field, $post );
	}

	private function term_urls_csv( $post, $taxonomy ) {
		$terms = get_the_terms( $post, $taxonomy );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return '';
		}
		$urls = array();
		foreach ( $terms as $t ) {
			$link = get_term_link( $t );
			if ( ! is_wp_error( $link ) ) {
				$urls[] = $link;
			}
		}
		return implode( ', ', $urls );
	}
}
