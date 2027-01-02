<?php

use ML\JsonLD\DocumentLoaderInterface;
use ML\JsonLD\JsonLD;
use ML\JsonLD\NQuads;
use ML\JsonLD\RemoteDocument;

class OpenData_Generator_RDF_Test extends WP_UnitTestCase {

	const RDF_TYPE = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type';

	public function tear_down() {
		unset( $_GET['filter'] );
		parent::tear_down();
	}

	private function create_mapping( $type, $fields, $date = '2024-01-01 00:00:00' ) {
		$id = self::factory()->post->create(
			array(
				'post_title' => $type,
				'post_type'  => ODG_Config::NAME,
				'post_date'  => $date,
			)
		);
		foreach ( $fields as $name => $property ) {
			add_post_meta( $id, $name, $property );
		}
		return $id;
	}

	private function create_content( $fields, $args = array() ) {
		$id = self::factory()->post->create( $args );
		foreach ( $fields as $name => $values ) {
			foreach ( (array) $values as $value ) {
				add_post_meta( $id, $name, $value );
			}
		}
		return $id;
	}

	private function get_items( $filter = array() ) {
		$_GET['filter'] = $filter;
		return ( new ODG_JSONLD_Content() )->get_content( ( new ODG_Ep_Mapping() )->get_schema() );
	}

	private function get_post_items( $post_id ) {
		return ( new ODG_JSONLD_Content() )->get_post_content( ( new ODG_Ep_Mapping() )->get_schema(), $post_id );
	}

	private function to_nquads( $items ) {
		$loader = new class() implements DocumentLoaderInterface {
			public function loadDocument( $url ) {
				if ( home_url( '/odg-jsonld-context/' ) !== $url ) {
					throw new InvalidArgumentException( "Unexpected remote document: $url" );
				}
				return new RemoteDocument( $url, json_decode( ( new ODG_Ep_Schema() )->get_context() ), 'application/ld+json' );
			}
		};
		$quads  = JsonLD::toRdf(
			json_decode( wp_json_encode( $items ) ),
			array(
				'base'           => home_url( '/odg-jsonld/' ),
				'documentLoader' => $loader,
			)
		);
		$lines  = array_filter( explode( "\n", ( new NQuads() )->serialize( $quads ) ) );
		sort( $lines );
		return $lines;
	}

	private function assert_nquads( $expected, $items ) {
		sort( $expected );
		$this->assertSame( $expected, $this->to_nquads( $items ) );
	}

	public function test_usage_guide_mapping_becomes_schema_org_triples_by_default() {
		$this->create_mapping( 'Event', array( 'schema:name' => 'name', 'schema:startDate' => 'startDate' ) );
		$url = get_permalink( $this->create_content( array( 'schema:name' => 'Meetup', 'schema:startDate' => '2024-12-15' ) ) );

		$this->assert_nquads(
			array(
				"<$url> <" . self::RDF_TYPE . '> <http://schema.org/Event> .',
				"<$url> <http://schema.org/name> \"Meetup\" .",
				"<$url> <http://schema.org/startDate> \"2024-12-15\" .",
			),
			$this->get_items()
		);
	}

	public function test_prefixed_names_become_schema_org_triples_by_default() {
		$this->create_mapping( 'schema:Event', array( 'title' => 'schema:name' ) );
		$url = get_permalink( $this->create_content( array( 'title' => 'Meetup' ) ) );

		$this->assert_nquads(
			array(
				"<$url> <" . self::RDF_TYPE . '> <http://schema.org/Event> .',
				"<$url> <http://schema.org/name> \"Meetup\" .",
			),
			$this->get_items()
		);
	}

	public function test_first_vocabulary_is_the_default_when_several_are_saved() {
		update_option(
			'odg-context',
			array(
				array( 'type' => 'schema', 'iri' => 'http://schema.org/' ),
				array( 'type' => 'dc', 'iri' => 'http://purl.org/dc/elements/1.1/' ),
			)
		);
		$this->create_mapping( 'Event', array( 'title' => 'name', 'writer' => 'dc:creator' ) );
		$url = get_permalink( $this->create_content( array( 'title' => 'Meetup', 'writer' => 'Alice' ) ) );

		$this->assert_nquads(
			array(
				"<$url> <" . self::RDF_TYPE . '> <http://schema.org/Event> .',
				"<$url> <http://schema.org/name> \"Meetup\" .",
				"<$url> <http://purl.org/dc/elements/1.1/creator> \"Alice\" .",
			),
			$this->get_items()
		);
	}

	public function test_every_value_of_a_repeated_field_is_published() {
		$this->create_mapping( 'Event', array( 'performer' => 'performer' ) );
		$url = get_permalink( $this->create_content( array( 'performer' => array( 'Alice', '', 'Bob' ) ) ) );

		$this->assert_nquads(
			array(
				"<$url> <" . self::RDF_TYPE . '> <http://schema.org/Event> .',
				"<$url> <http://schema.org/performer> \"Alice\" .",
				"<$url> <http://schema.org/performer> \"Bob\" .",
			),
			$this->get_items()
		);
	}

	public function test_a_field_with_one_value_stays_a_plain_string() {
		$this->create_mapping( 'Event', array( 'performer' => 'performer' ) );
		$this->create_content( array( 'performer' => 'Alice' ) );

		$this->assertSame( 'Alice', $this->get_items()[0]['performer'] );
	}

	public function test_each_mapping_of_a_post_names_its_own_node_under_the_post_url() {
		$event = $this->create_mapping( 'Event', array( 'title' => 'name' ), '2024-01-02 00:00:00' );
		$place = $this->create_mapping( 'Place', array( 'hall' => 'name' ) );
		$url   = get_permalink( $this->create_content( array( 'title' => 'Meetup', 'hall' => 'Hall A' ) ) );

		$this->assert_nquads(
			array(
				"<$url#mapping-$event> <" . self::RDF_TYPE . "> <http://schema.org/Event> <$url> .",
				"<$url#mapping-$event> <http://schema.org/name> \"Meetup\" <$url> .",
				"<$url#mapping-$place> <" . self::RDF_TYPE . "> <http://schema.org/Place> <$url> .",
				"<$url#mapping-$place> <http://schema.org/name> \"Hall A\" <$url> .",
			),
			$this->get_items()
		);
	}

	public function test_paged_filter_reaches_the_items_after_the_first_page() {
		$this->create_mapping( 'Event', array( 'title' => 'name' ) );
		$this->create_content( array( 'title' => 'Older' ), array( 'post_date' => '2024-01-01 00:00:00' ) );
		$this->create_content( array( 'title' => 'Newer' ), array( 'post_date' => '2024-01-02 00:00:00' ) );

		$first  = $this->get_items( array( 'posts_per_page' => '1' ) );
		$second = $this->get_items( array( 'posts_per_page' => '1', 'paged' => '2' ) );

		$this->assertSame( array( 'Newer' ), wp_list_pluck( $first, 'name' ) );
		$this->assertSame( array( 'Older' ), wp_list_pluck( $second, 'name' ) );
	}

	public function test_posts_without_mapped_values_do_not_use_up_a_page() {
		$this->create_mapping( 'Event', array( 'title' => 'name' ) );
		$this->create_mapping( 'Place', array( 'hall' => 'name' ) );
		$this->create_content( array( 'title' => 'Event A' ), array( 'post_date' => '2024-01-02 00:00:00' ) );
		$this->create_content( array( 'hall' => 'Hall A' ), array( 'post_date' => '2024-01-01 00:00:00' ) );
		$this->create_content( array(), array( 'post_date' => '2024-01-03 00:00:00' ) );
		$this->create_content( array( 'title' => '' ), array( 'post_date' => '2024-01-04 00:00:00' ) );

		$this->assertSame( array( 'Event A', 'Hall A' ), wp_list_pluck( $this->get_items( array( 'posts_per_page' => '2' ) ), 'name' ) );
	}

	/**
	 * Most database collations ignore trailing spaces, so a plain comparison treats "0 " as "0".
	 */
	public function test_the_list_keeps_a_value_that_only_differs_from_an_empty_one_by_a_space() {
		$this->create_mapping( 'Event', array( 'schema:name' => 'name' ) );
		$this->create_content( array( 'schema:name' => '0 ' ) );

		$this->assertSame( array( '0 ' ), wp_list_pluck( $this->get_items(), 'name' ) );
	}

	public function test_a_mapping_without_fields_publishes_nothing() {
		global $wpdb;
		$this->create_mapping( 'Event', array() );
		$this->create_content( array( 'title' => 'Meetup' ) );

		$this->assertSame( array(), $this->get_items() );
		$this->assertSame( '', $wpdb->last_error );
	}

	/**
	 * @dataProvider provide_single_post_types
	 */
	public function test_single_url_returns_only_that_post( $post_type ) {
		$this->create_mapping( 'Event', array( 'title' => 'name' ) );
		$this->create_content( array( 'title' => 'Other' ), array( 'post_type' => $post_type ) );
		$id = $this->create_content( array( 'title' => 'Wanted' ), array( 'post_type' => $post_type ) );

		$this->assertSame( array( 'Wanted' ), wp_list_pluck( $this->get_post_items( $id ), 'name' ) );
	}

	public function provide_single_post_types() {
		return array( array( 'post' ), array( 'page' ) );
	}

	/**
	 * @dataProvider provide_hidden_posts
	 */
	public function test_single_url_hides_posts_that_are_not_public( $args ) {
		register_post_type( 'odg_internal', array( 'public' => false ) );
		$this->create_mapping( 'Event', array( 'title' => 'name' ) );
		$hidden  = $this->create_content( array( 'title' => 'SECRET' ), $args );
		$visible = $this->create_content( array( 'title' => 'Visible' ) );

		$this->assertSame( array(), $this->get_post_items( $hidden ) );
		$this->assertSame( array( 'Visible' ), wp_list_pluck( $this->get_post_items( $visible ), 'name' ) );
	}

	public function provide_hidden_posts() {
		return array(
			'draft'    => array( array( 'post_status' => 'draft' ) ),
			'private'  => array( array( 'post_status' => 'private' ) ),
			'password' => array( array( 'post_password' => 'pass' ) ),
			'internal' => array( array( 'post_type' => 'odg_internal' ) ),
		);
	}

	public function test_single_urls_resolve_after_an_update_without_reactivation() {
		$this->set_permalink_structure( '/%postname%/' );
		$post_id = self::factory()->post->create( array( 'post_name' => 'meetup' ) );
		$page_id = self::factory()->post->create( array( 'post_name' => 'venue', 'post_type' => 'page' ) );
		delete_option( 'odg-rewrite-endpoints' );
		update_option( 'rewrite_rules', array( 'odg-jsonld(/(.*))?/?$' => 'index.php?&odg-jsonld=$matches[2]' ) );

		( new Opendata_generator() )->add_endpoint();
		do_action( 'wp_loaded' );

		foreach ( array( $post_id, $page_id ) as $id ) {
			$this->go_to( get_permalink( $id ) . 'odg-jsonld/' );
			$this->assertFalse( is_404() );
			$this->assertSame( $id, get_queried_object_id() );
			$this->assertSame( '', get_query_var( 'odg-jsonld', null ) );
		}
	}

	public function test_rewrite_rules_are_rebuilt_once() {
		$this->set_permalink_structure( '/%postname%/' );
		do_action( 'wp_loaded' );
		$stored = array( 'kept' => 'index.php?kept=1' );
		update_option( 'rewrite_rules', $stored );

		do_action( 'wp_loaded' );

		$this->assertSame( $stored, get_option( 'rewrite_rules' ) );
	}
}
