<?php

class OpenData_Generator_Block_Editor_Test extends WP_UnitTestCase {

	const MAPPING_ROUTE = '/wp/v2/opendata-generator';

	private $mapping_id;

	private $post_id;

	public function set_up() {
		parent::set_up();
		$this->mapping_id = self::factory()->post->create( array( 'post_type' => ODG_Config::NAME, 'post_title' => 'Event', 'post_content' => '' ) );
		add_post_meta( $this->mapping_id, 'schema:name', 'name' );
		add_post_meta( $this->mapping_id, 'performer', 'performer' );
		$this->post_id = self::factory()->post->create();
		add_post_meta( $this->post_id, 'schema:name', 'Meetup' );
		add_post_meta( $this->post_id, 'performer', 'Alice' );
		add_post_meta( $this->post_id, 'performer', 'Bob' );
		add_post_meta( $this->post_id, 'unmapped', 'internal note' );

		$GLOBALS['wp_rest_server'] = null;
		$this->log_in( 'administrator' );
	}

	public function tear_down() {
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	private function log_in( $role ) {
		wp_set_current_user( $role ? self::factory()->user->create( array( 'role' => $role ) ) : 0 );
	}

	private function request( $method, $route, $params = array() ) {
		$request = new WP_REST_Request( $method, $route );
		foreach ( $params as $name => $value ) {
			$request->set_param( $name, $value );
		}
		return rest_do_request( $request );
	}

	private function read_fields() {
		return (array) $this->request( 'GET', '/wp/v2/posts/' . $this->post_id, array( 'context' => 'edit' ) )->get_data()['odg_fields'];
	}

	private function write_fields( $fields ) {
		return $this->request( 'POST', '/wp/v2/posts/' . $this->post_id, array( 'odg_fields' => $fields ) );
	}

	public function test_mapped_fields_of_a_post_are_readable_by_its_editor() {
		$this->assertEquals(
			array( 'schema:name' => array( 'Meetup' ), 'performer' => array( 'Alice', 'Bob' ) ),
			$this->read_fields()
		);
	}

	public function test_fields_are_not_part_of_the_public_response() {
		$this->log_in( null );

		$this->assertArrayNotHasKey( 'odg_fields', $this->request( 'GET', '/wp/v2/posts/' . $this->post_id )->get_data() );
	}

	public function test_saving_replaces_only_the_fields_that_were_sent() {
		$this->assertSame( 200, $this->write_fields( array( 'performer' => array( 'Carol', '', 'Dave "D" \\ 日本' ) ) )->get_status() );

		$this->assertSame( array( 'Carol', 'Dave "D" \\ 日本' ), get_post_meta( $this->post_id, 'performer' ) );
		$this->assertSame( array( 'Meetup' ), get_post_meta( $this->post_id, 'schema:name' ) );
	}

	public function test_saving_an_empty_list_removes_the_field() {
		$this->write_fields( array( 'performer' => array( '' ) ) );

		$this->assertFalse( metadata_exists( 'post', $this->post_id, 'performer' ) );
	}

	public function test_fields_outside_the_mappings_cannot_be_written() {
		$this->assertSame( 400, $this->write_fields( array( 'unmapped' => array( 'x' ) ) )->get_status() );

		$this->assertSame( array( 'internal note' ), get_post_meta( $this->post_id, 'unmapped' ) );
	}

	public function test_a_user_who_cannot_edit_the_post_cannot_write_fields() {
		$this->log_in( 'contributor' );

		$this->assertSame( 403, $this->write_fields( array( 'performer' => array( 'x' ) ) )->get_status() );
		$this->assertSame( array( 'Alice', 'Bob' ), get_post_meta( $this->post_id, 'performer' ) );
	}

	public function test_structured_values_of_other_plugins_are_left_alone() {
		update_post_meta( $this->post_id, 'schema:name', array( 'id' => 5 ) );

		$this->assertArrayNotHasKey( 'schema:name', $this->read_fields() );
		$this->assertSame( 400, $this->write_fields( array( 'schema:name' => array( 'x' ) ) )->get_status() );
		$this->assertSame( array( array( 'id' => 5 ) ), get_post_meta( $this->post_id, 'schema:name' ) );
	}

	public function test_custom_post_types_have_the_fields_too() {
		register_post_type( 'odg_venue', array( 'public' => true, 'show_in_rest' => true ) );
		$id = self::factory()->post->create( array( 'post_type' => 'odg_venue' ) );

		$this->request( 'POST', '/wp/v2/odg_venue/' . $id, array( 'odg_fields' => array( 'schema:name' => array( 'Hall' ) ) ) );

		$this->assertSame( array( 'Hall' ), get_post_meta( $id, 'schema:name' ) );
		unregister_post_type( 'odg_venue' );
	}

	public function test_mappings_open_in_the_block_editor() {
		$this->assertTrue( use_block_editor_for_post_type( ODG_Config::NAME ) );
	}

	public function test_a_mapping_lists_its_fields_and_hides_internal_meta() {
		add_post_meta( $this->mapping_id, '_edit_last', '1' );

		$data = $this->request( 'GET', self::MAPPING_ROUTE . '/' . $this->mapping_id, array( 'context' => 'edit' ) )->get_data();

		$this->assertSame(
			array(
				array( 'field' => 'schema:name', 'property' => 'name' ),
				array( 'field' => 'performer', 'property' => 'performer' ),
			),
			$data['odg_mapping']
		);
	}

	public function test_a_mapping_without_content_opens_with_the_mapping_block() {
		$data = $this->request( 'GET', self::MAPPING_ROUTE . '/' . $this->mapping_id, array( 'context' => 'edit' ) )->get_data();

		$this->assertSame( array( 'opendata-generator/mapping' ), wp_list_pluck( parse_blocks( $data['content']['raw'] ), 'blockName' ) );
	}

	public function test_saving_a_mapping_replaces_its_rows() {
		add_post_meta( $this->mapping_id, '_edit_last', '1' );

		$this->request(
			'POST',
			self::MAPPING_ROUTE . '/' . $this->mapping_id,
			array(
				'odg_mapping' => array(
					array( 'field' => 'performer', 'property' => 'schema:performer' ),
					array( 'field' => 'start "x" \\', 'property' => 'startDate' ),
				),
			)
		);

		$this->assertSame( array( 'performer' => 'schema:performer', 'start "x" \\' => 'startDate' ), ( new ODG_Ep_Mapping() )->get_schema()[0]['fields'] );
		$this->assertSame( '1', get_post_meta( $this->mapping_id, '_edit_last', true ) );
	}

	/**
	 * @dataProvider provide_invalid_rows
	 */
	public function test_invalid_rows_are_refused_and_nothing_changes( $rows ) {
		$response = $this->request( 'POST', self::MAPPING_ROUTE . '/' . $this->mapping_id, array( 'odg_mapping' => $rows ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( array( 'schema:name' => 'name', 'performer' => 'performer' ), ( new ODG_Ep_Mapping() )->get_schema()[0]['fields'] );
	}

	public function provide_invalid_rows() {
		return array(
			'no property' => array( array( array( 'field' => 'a', 'property' => '' ) ) ),
			'no field'    => array( array( array( 'field' => '', 'property' => 'name' ) ) ),
			'internal'    => array( array( array( 'field' => '_edit_last', 'property' => 'name' ) ) ),
			'duplicate'   => array( array( array( 'field' => 'a', 'property' => 'b' ), array( 'field' => 'a', 'property' => 'c' ) ) ),
		);
	}

	/**
	 * @dataProvider provide_roles_without_access
	 */
	public function test_mappings_are_not_readable_over_rest_without_edit_access( $role ) {
		$this->log_in( $role );

		$this->assertContains( $this->request( 'GET', self::MAPPING_ROUTE )->get_status(), array( 401, 403 ) );
		$this->assertContains( $this->request( 'GET', self::MAPPING_ROUTE . '/' . $this->mapping_id )->get_status(), array( 401, 403 ) );
	}

	public function provide_roles_without_access() {
		return array( 'visitor' => array( null ), 'author' => array( 'author' ) );
	}

	/**
	 * On an edit screen the main query is empty, so wp_reset_postdata() cannot restore the edited post.
	 */
	public function test_loading_the_editor_script_keeps_the_edited_post() {
		$GLOBALS['wp_query'] = new WP_Query();
		$GLOBALS['post']     = get_post( $this->post_id );
		set_current_screen( 'post' );

		( new ODG_Block_Editor() )->enqueue_script();

		$this->assertSame( $this->post_id, $GLOBALS['post']->ID );
	}
}
