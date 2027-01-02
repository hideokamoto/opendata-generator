<?php
class ODG_JSONLD_Content {

	const INTEGER_FILTERS = array(
		'posts_per_page', 'paged',
		'cat', 'tag_id', 'author',
		'year', 'monthnum', 'day', 'hour', 'minute', 'second',
		'page_id', 'p',
	);

	const TEXT_FILTERS = array(
		'category_name', 'tag', 'author_name',
		'name', 'pagename',
		's', 'search', 'exact', 'sentence',
	);

	const ORDERBY_VALUES = array( 'date', 'title', 'name', 'modified', 'author', 'rand', 'ID' );

	/**
	 * Lists posts by the request's filter.
	 *
	 * @param array[] $mappings Result of ODG_Ep_Mapping::get_schema().
	 * @return array[]
	 */
	public function get_content( $mappings ) {
		$fields = array();
		foreach ( $mappings as $mapping ) {
			$fields = array_merge( $fields, array_keys( $mapping['fields'] ) );
		}
		if ( ! $fields ) {
			return array();
		}

		$query = $this->get_filter() + array(
			'post_type'      => 'post',
			'posts_per_page' => 10,
		);
		// Posts without a mapped value have no output, so they must not take up places on a page.
		$query['meta_query'] = array(
			array(
				'key'         => array_map( 'strval', $fields ),
				'compare_key' => 'IN',
				'value'       => array( '', '0' ),
				'compare'     => 'NOT IN',
				'type'        => 'BINARY',
			),
		);
		return $this->get_items( $mappings, $query );
	}

	/**
	 * @param array[] $mappings Result of ODG_Ep_Mapping::get_schema().
	 * @param int     $post_id
	 * @return array[] One item, or none if the post has no mapped value or is not public.
	 */
	public function get_post_content( $mappings, $post_id ) {
		$post_type = get_post_type( $post_id );
		if ( ! $this->is_public_post_type( $post_type ) ) {
			return array();
		}
		return $this->get_items( $mappings, array( 'p' => $post_id, 'post_type' => $post_type ) );
	}

	/**
	 * The plugin's own mapping type and other internal types are not public on the front end.
	 */
	private function is_public_post_type( $post_type ) {
		$post_type_object = get_post_type_object( $post_type );
		return $post_type_object && $post_type_object->public && ODG_Config::NAME !== $post_type;
	}

	/**
	 * Reads the allowed WP_Query parameters from the request.
	 */
	private function get_filter() {
		$filter = array();
		if ( ! isset( $_GET['filter'] ) || ! is_array( $_GET['filter'] ) ) {
			return $filter;
		}

		foreach ( $_GET['filter'] as $key => $value ) {
			// Arrays (filter[order][]=x) would reach string functions and fatal on PHP 8.
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			if ( in_array( $key, self::INTEGER_FILTERS, true ) ) {
				$filter[ $key ] = absint( $value );
			} elseif ( in_array( $key, self::TEXT_FILTERS, true ) ) {
				$filter[ $key ] = sanitize_text_field( $value );
			} elseif ( 'post_type' === $key && $this->is_public_post_type( sanitize_key( $value ) ) ) {
				$filter[ $key ] = sanitize_key( $value );
			} elseif ( 'order' === $key ) {
				$filter[ $key ] = ( 'DESC' === strtoupper( $value ) ) ? 'DESC' : 'ASC';
			} elseif ( 'orderby' === $key && in_array( $value, self::ORDERBY_VALUES, true ) ) {
				$filter[ $key ] = $value;
			}
		}
		return $filter;
	}

	private function get_items( $mappings, $query ) {
		// The JSON-LD endpoint is public. WP_Query returns drafts and private posts when a
		// status is named, so the status never comes from the request.
		$query['post_status']  = 'publish';
		$query['has_password'] = false;

		$items = array();
		$posts = new WP_Query( $query );
		while ( $posts->have_posts() ) {
			$posts->the_post();
			$item = $this->get_item( $mappings, get_post_meta( get_the_ID() ), get_the_permalink() );
			if ( $item ) {
				$items[] = $item;
			}
		}
		wp_reset_postdata();
		return $items;
	}

	private function get_item( $mappings, $post_meta, $url ) {
		$nodes = array();
		foreach ( $mappings as $mapping ) {
			$node = $this->get_node( $mapping, $post_meta );
			if ( $node ) {
				$nodes[] = $node + array( '@id' => $url . $mapping['@id'] );
			}
		}
		if ( ! $nodes ) {
			return array();
		}

		$item             = 1 < count( $nodes ) ? array( '@graph' => $nodes ) : $nodes[0];
		$item['@id']      = $url;
		$item['@context'] = get_home_url() . '/odg-jsonld-context/';
		return $item;
	}

	private function get_node( $mapping, $post_meta ) {
		$node = array();
		foreach ( $mapping['fields'] as $field => $property ) {
			$values = isset( $post_meta[ $field ] ) ? array_values( array_filter( $post_meta[ $field ] ) ) : array();
			if ( $values ) {
				$node[ $property ] = 1 < count( $values ) ? $values : $values[0];
			}
		}
		if ( $node && $mapping['@type'] ) {
			$node['@type'] = $mapping['@type'];
		}
		return $node;
	}
}
