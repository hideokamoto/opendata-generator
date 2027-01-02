<?php
/**
 * Requests the public endpoints over HTTP and checks status, routing and body.
 * odg_redirect() sends headers and exits, so PHPUnit cannot run it in process.
 */

$odg_failures = 0;
$odg_posts    = array();
$odg_options  = array( 'show_on_front' => get_option( 'show_on_front' ), 'page_for_posts' => get_option( 'page_for_posts' ) );

$odg_create = static function ( $args, $meta ) use ( &$odg_posts ) {
	$id          = wp_insert_post( $args + array( 'post_status' => 'publish', 'post_title' => 'odg-http' ), true );
	$odg_posts[] = $id;
	foreach ( $meta as $key => $value ) {
		add_post_meta( $id, $key, $value );
	}
	return $id;
};

$odg_check = static function ( $label, $path, $status, $names ) use ( &$odg_failures ) {
	$response = wp_remote_get(
		'http://wordpress' . $path,
		array(
			'headers'     => array( 'Host' => wp_parse_url( home_url(), PHP_URL_HOST ) . ':' . wp_parse_url( home_url(), PHP_URL_PORT ) ),
			'redirection' => 0,
		)
	);
	$items    = json_decode( wp_remote_retrieve_body( $response ), true );
	$actual   = array( wp_remote_retrieve_response_code( $response ), is_array( $items ) ? wp_list_pluck( $items, 'name' ) : null );
	$passed   = array( $status, $names ) === $actual;
	echo ( $passed ? 'ok   ' : 'FAIL ' ) . $label . ( $passed ? '' : ' ' . wp_json_encode( $actual ) ) . "\n";
	$odg_failures += $passed ? 0 : 1;
};

try {
	$odg_create( array( 'post_type' => ODG_Config::NAME, 'post_title' => 'Event' ), array( 'odg-http' => 'name' ) );
	$odg_create( array( 'post_name' => 'odg-http-a', 'post_date' => '2024-01-02 00:00:00' ), array( 'odg-http' => 'A' ) );
	$odg_create( array( 'post_name' => 'odg-http-b', 'post_date' => '2024-01-01 00:00:00' ), array( 'odg-http' => 'B' ) );
	$odg_create( array( 'post_name' => 'odg-http-page', 'post_type' => 'page' ), array( 'odg-http' => 'Page' ) );
	$odg_create( array( 'post_name' => 'odg-http-private', 'post_date' => '2024-01-01 00:00:00', 'post_status' => 'private' ), array( 'odg-http' => 'SECRET' ) );
	$odg_create( array( 'post_name' => 'odg-http-password', 'post_password' => 'pass' ), array( 'odg-http' => 'SECRET' ) );

	$odg_path_b = wp_parse_url( get_permalink( $odg_posts[2] ), PHP_URL_PATH );

	$odg_check( 'all posts', '/odg-jsonld/', 200, array( 'A', 'B' ) );
	$odg_check( 'second page', '/odg-jsonld/?filter[posts_per_page]=1&filter[paged]=2', 200, array( 'B' ) );
	$odg_check( 'single post', $odg_path_b . 'odg-jsonld/', 200, array( 'B' ) );
	$odg_check( 'single page', '/odg-http-page/odg-jsonld/', 200, array( 'Page' ) );
	$odg_check( 'private post', str_replace( 'odg-http-b', 'odg-http-private', $odg_path_b ) . 'odg-jsonld/', 404, null );
	$odg_check( 'password-protected post', wp_parse_url( get_permalink( $odg_posts[5] ), PHP_URL_PATH ) . 'odg-jsonld/', 404, null );
	$odg_check( 'missing post', '/odg-http-missing/odg-jsonld/', 404, null );

	update_option( 'show_on_front', 'page' );
	update_option( 'page_for_posts', $odg_posts[3] );
	$odg_check( 'page that shows the latest posts', '/odg-http-page/odg-jsonld/', 200, array( 'Page' ) );
	$odg_check( 'all posts with a page for posts', '/odg-jsonld/', 200, array( 'A', 'B' ) );
} finally {
	foreach ( $odg_options as $odg_option => $odg_value ) {
		update_option( $odg_option, $odg_value );
	}
	foreach ( $odg_posts as $odg_post ) {
		wp_delete_post( $odg_post, true );
	}
}

exit( $odg_failures ? 1 : 0 );
