<?php
class ODG_Block_Editor {

	const MAPPING_BLOCK = 'opendata-generator/mapping';

	public function register_hooks() {
		add_action( 'rest_api_init', array( $this, 'register_rest_fields' ) );
		add_filter( 'rest_prepare_' . ODG_Config::NAME, array( $this, 'add_mapping_block' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_script' ) );
		add_action( 'enqueue_block_assets', array( $this, 'enqueue_canvas_style' ) );
		add_action( 'add_meta_boxes_' . ODG_Config::NAME, array( $this, 'choose_mapping_form' ) );
	}

	public function register_rest_fields() {
		register_rest_field(
			$this->get_post_types(),
			'odg_fields',
			array(
				'get_callback'    => array( $this, 'get_fields' ),
				'update_callback' => array( $this, 'update_fields' ),
				'schema'          => array(
					'description'          => __( 'Values of the custom fields that OpenData Generator publishes.', 'opendata-generator' ),
					'type'                 => 'object',
					'context'              => array( 'edit' ),
					'additionalProperties' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
				),
			)
		);
		register_rest_field(
			ODG_Config::NAME,
			'odg_mapping',
			array(
				'get_callback'    => array( $this, 'get_mapping' ),
				'update_callback' => array( $this, 'update_mapping' ),
				'schema'          => array(
					'description' => __( 'Custom fields and the properties they are published under.', 'opendata-generator' ),
					'type'        => 'array',
					'context'     => array( 'edit' ),
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'field'    => array( 'type' => 'string', 'required' => true ),
							'property' => array( 'type' => 'string', 'required' => true ),
						),
					),
				),
			)
		);
	}

	/**
	 * @return object Field name => string[]. Fields with structured values are left out.
	 */
	public function get_fields( $post ) {
		$fields = array();
		foreach ( array_keys( $this->get_mapped_fields() ) as $field ) {
			if ( $this->is_editable( $post['id'], $field ) ) {
				$fields[ $field ] = array_map( 'strval', get_post_meta( $post['id'], $field ) );
			}
		}
		return (object) $fields;
	}

	public function update_fields( $fields, $post ) {
		$mapped = $this->get_mapped_fields();
		foreach ( array_keys( $fields ) as $field ) {
			if ( ! isset( $mapped[ $field ] ) || ! $this->is_editable( $post->ID, $field ) ) {
				return $this->invalid( sprintf( __( 'The custom field %s cannot be edited here.', 'opendata-generator' ), $field ) );
			}
		}

		foreach ( $fields as $field => $values ) {
			$values = array_values( array_filter( $values, 'strlen' ) );
			if ( array_map( 'strval', get_post_meta( $post->ID, $field ) ) === $values ) {
				continue;
			}
			// The Custom Fields panel is saved later with its old values. New meta IDs keep it from writing them back.
			delete_post_meta( $post->ID, wp_slash( $field ) );
			foreach ( $values as $value ) {
				add_post_meta( $post->ID, wp_slash( $field ), wp_slash( $value ) );
			}
		}
		return true;
	}

	public function get_mapping( $post ) {
		$rows = array();
		foreach ( ( new ODG_Ep_Mapping() )->get_fields( $post['id'] ) as $field => $property ) {
			$rows[] = array(
				'field'    => (string) $field,
				'property' => $property,
			);
		}
		return $rows;
	}

	public function update_mapping( $rows, $post ) {
		$fields = array();
		foreach ( $rows as $row ) {
			$field    = trim( $row['field'] );
			$property = trim( $row['property'] );
			if ( '' === $field && '' === $property ) {
				continue;
			}
			if ( '' === $field || '' === $property || '_' === $field[0] || isset( $fields[ $field ] ) ) {
				return $this->invalid( __( 'Each row needs a property and a custom field that is used once and does not start with "_".', 'opendata-generator' ) );
			}
			$fields[ $field ] = $property;
		}

		foreach ( array_keys( ( new ODG_Ep_Mapping() )->get_fields( $post->ID ) ) as $field ) {
			delete_post_meta( $post->ID, wp_slash( $field ) );
		}
		foreach ( $fields as $field => $property ) {
			add_post_meta( $post->ID, wp_slash( $field ), wp_slash( $property ) );
		}
		return true;
	}

	/**
	 * Mappings made in the classic editor have no content. Without the block, the editor shows an empty page.
	 */
	public function add_mapping_block( $response ) {
		$data = $response->get_data();
		if ( isset( $data['content']['raw'] ) && '' === $data['content']['raw'] ) {
			$data['content']['raw'] = get_comment_delimited_block_content( self::MAPPING_BLOCK, array(), '' );
			$response->set_data( $data );
		}
		return $response;
	}

	public function enqueue_script() {
		$screen       = get_current_screen();
		$has_panel_in = version_compare( get_bloginfo( 'version' ), '6.6', '<' ) ? 'wp-edit-post' : 'wp-editor';
		if ( 'post' !== $screen->base && ( 'site-editor' !== $screen->base || 'wp-editor' !== $has_panel_in ) ) {
			return;
		}

		$fields = array();
		foreach ( $this->get_mapped_fields() as $field => $labels ) {
			$fields[] = array(
				'name'  => (string) $field,
				'label' => implode( ', ', $labels ),
			);
		}
		$path = 'assets/js/block-editor.js';
		$root = dirname( __DIR__ ) . '/opendata-generator.php';
		wp_enqueue_script(
			'odg-block-editor',
			plugins_url( $path, $root ),
			array( 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-core-data', 'wp-data', 'wp-editor', 'wp-element', 'wp-i18n', 'wp-plugins', $has_panel_in ),
			(string) filemtime( plugin_dir_path( $root ) . $path ),
			true
		);
		wp_set_script_translations( 'odg-block-editor', 'opendata-generator' );
		wp_add_inline_script(
			'odg-block-editor',
			'window.odgBlockEditor = ' . wp_json_encode(
				array(
					'fields'          => $fields,
					'postTypes'       => $this->get_post_types(),
					'mappingPostType' => ODG_Config::NAME,
					'mappingBlock'    => self::MAPPING_BLOCK,
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	/**
	 * The mapping block uses components inside the canvas, which is an iframe in recent versions.
	 */
	public function enqueue_canvas_style() {
		if ( is_admin() && ODG_Config::NAME === get_current_screen()->post_type ) {
			wp_enqueue_style( 'wp-components' );
		}
	}

	/**
	 * The block editor requires 'editor' support, which would give the classic editor a content field that mappings do not use.
	 */
	public function choose_mapping_form() {
		if ( get_current_screen()->is_block_editor() ) {
			remove_meta_box( 'postcustom', ODG_Config::NAME, 'normal' );
		} else {
			remove_post_type_support( ODG_Config::NAME, 'editor' );
		}
	}

	/**
	 * @return string[] Post types that the endpoint can publish and the block editor can edit.
	 */
	private function get_post_types() {
		return array_values(
			array_diff(
				get_post_types( array( 'public' => true, 'show_in_rest' => true ) ),
				array( 'attachment' )
			)
		);
	}

	/**
	 * @return array[] Field name => labels such as "Event: name", one per mapping that uses the field.
	 */
	private function get_mapped_fields() {
		$fields = array();
		foreach ( ( new ODG_Ep_Mapping() )->get_schema() as $mapping ) {
			foreach ( $mapping['fields'] as $field => $property ) {
				$fields[ $field ][] = $mapping['@type'] . ': ' . $property;
			}
		}
		return $fields;
	}

	private function is_editable( $post_id, $field ) {
		foreach ( get_post_meta( $post_id, $field ) as $value ) {
			if ( ! is_scalar( $value ) ) {
				return false;
			}
		}
		return true;
	}

	private function invalid( $message ) {
		return new WP_Error( 'rest_invalid_param', $message, array( 'status' => 400 ) );
	}
}
