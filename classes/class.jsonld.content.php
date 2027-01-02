<?php
class ODG_JSONLD_Content {

	private function is_public_post_type( $post_type ) {
		$post_type_object = get_post_type_object( $post_type );
		return $post_type_object && $post_type_object->public && ODG_Config::NAME !== $post_type;
	}

	private function get_query( $mapped_schema_array, $post_id ) {
		if ( $post_id ) {
			$post_type = get_post_type( $post_id );
			if ( ! $this->is_public_post_type( $post_type ) ) {
				return false;
			}
			return array(
				'p'            => $post_id,
				'post_type'    => $post_type,
				'post_status'  => 'publish',
				'has_password' => false,
			);
		}

		$query = array(
			'post_type' => 'post',
			'posts_per_page' => 10,
		);

		// Security: Whitelist and sanitize allowed query parameters
		if ( isset( $_GET['filter'] ) && is_array( $_GET['filter'] ) ) {
			// post_status is deliberately not accepted: the endpoint is public, and
			// WP_Query returns drafts and private posts when a status is named.
			$allowed_params = array(
				'posts_per_page', 'paged', 'post_type',
				'cat', 'category_name', 'tag', 'tag_id',
				'author', 'author_name',
				'year', 'monthnum', 'day', 'hour', 'minute', 'second',
				'name', 'pagename', 'page_id', 'p',
				'order', 'orderby',
				's', 'search', 'exact', 'sentence',
			);

			foreach ( $_GET['filter'] as $key => $value ) {
				// Arrays (filter[order][]=x) would reach string functions and fatal on PHP 8.
				if ( ! is_scalar( $value ) ) {
					continue;
				}
				if ( in_array( $key, $allowed_params, true ) ) {
					// Sanitize based on parameter type
					switch ( $key ) {
						case 'post_type':
							// Only post types that are public on the front end. The plugin's own
							// mapping type (public => false) and other internal types are refused.
							$post_type = sanitize_key( $value );
							if ( $this->is_public_post_type( $post_type ) ) {
								$query[ $key ] = $post_type;
							}
							break;
						case 'posts_per_page':
						case 'paged':
						case 'cat':
						case 'tag_id':
						case 'author':
						case 'year':
						case 'monthnum':
						case 'day':
						case 'hour':
						case 'minute':
						case 'second':
						case 'page_id':
						case 'p':
							$query[ $key ] = absint( $value );
							break;
						case 'order':
							$query[ $key ] = ( 'DESC' === strtoupper( $value ) ) ? 'DESC' : 'ASC';
							break;
						case 'orderby':
							$allowed_orderby = array( 'date', 'title', 'name', 'modified', 'author', 'rand', 'ID' );
							if ( in_array( $value, $allowed_orderby, true ) ) {
								// Already matched against the list; sanitize_key() would lowercase 'ID'.
								$query[ $key ] = $value;
							}
							break;
						default:
							$query[ $key ] = sanitize_text_field( $value );
							break;
					}
				}
			}
		}

		if ( ! isset( $query['posts_per_page'] ) ) {
			$query['posts_per_page'] = -1;
		}

		// The JSON-LD endpoint is public: only published posts without a password.
		$query['post_status']  = 'publish';
		$query['has_password'] = false;

		// Posts without a mapped value have no output, so they must not take up places on a page.
		$fields = array();
		foreach ( $mapped_schema_array as $mapped_schema ) {
			unset( $mapped_schema['@type'], $mapped_schema['@id'] );
			$fields = array_merge( $fields, array_keys( $mapped_schema ) );
		}
		if ( ! $fields ) {
			return false;
		}
		$query['meta_query'] = array(
			array(
				'key'         => array_map( 'strval', $fields ),
				'compare_key' => 'IN',
				'value'       => array( '', '0' ),
				'compare'     => 'NOT IN',
			),
		);

		return $query;
	}


	/**
	 * @param array $mapped_schema_array Result of ODG_Ep_Mapping::get_schema().
	 * @param int   $post_id             Limits the result to this post. 0 lists posts by the request's filter.
	 * @return array|false
	 */
	public function get_content( $mapped_schema_array, $post_id = 0 ) {
		$arg = $this->get_query( $mapped_schema_array, $post_id );
		if ( ! $arg ) {
			return false;
		}
		$WP_Content = new WP_Query( $arg );
		if ( ! $WP_Content->have_posts() ) {
			return false;
		} else {
			$i = 0;
			$content = $cont = [];
			while ( $WP_Content->have_posts() ) {
				$WP_Content->the_post();
				$post_meta = get_post_meta( get_the_ID() );
				$j = 0;
				foreach ( $mapped_schema_array as $mapped_schema ) {
					$type = null;
					foreach ( $mapped_schema as $key => $schema ) {
						$values = isset( $post_meta[ $key ] ) ? array_values( array_filter( $post_meta[ $key ] ) ) : array();
						if ( $values ) {
							$cont[ $i ][ $j ][ $schema ] = 1 < count( $values ) ? $values : $values[0];
						}
						if ( '@type' === $key ) {
							$type = $schema;
						}
					}
					// Bug fix: Use $type instead of $schema
					if ( isset( $cont[ $i ][ $j ] ) && $type ) {
						$cont[ $i ][ $j ]['@type'] = $type;
					}
					$j++;
				}
				if ( isset( $cont[ $i ] ) ) {
					if ( 1 < count( $cont[ $i ] ) ) {
						foreach ( $cont[ $i ] as $index => $node ) {
							$cont[ $i ][ $index ] = $node + array( '@id' => get_the_permalink() . $mapped_schema_array[ $index ]['@id'] );
						}
						// Bug fix: Merge $cont[$i] instead of entire $cont array
						$content[ $i ]['@graph'] = array_values( $cont[ $i ] );
					} else {
						// The single entry keeps its mapping index, which is not always 0.
						$content[ $i ] = reset( $cont[ $i ] );
					}
					$content[ $i ]['@id'] = get_the_permalink();
					$content[ $i ]['@context'] = get_home_url() . '/odg-jsonld-context/';
				}
				$i++;
			}
			wp_reset_postdata();
			$content = array_merge( $content );
			return $content;
		}
	}
}
