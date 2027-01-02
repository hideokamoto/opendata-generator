<?php
/**
 * The post type is not public, but the REST API serves published posts of every type it knows.
 */
class ODG_Mapping_REST_Controller extends WP_REST_Posts_Controller {

	public function get_items_permissions_check( $request ) {
		$allowed = $this->check_edit_access();
		return true === $allowed ? parent::get_items_permissions_check( $request ) : $allowed;
	}

	public function get_item_permissions_check( $request ) {
		$allowed = $this->check_edit_access();
		return true === $allowed ? parent::get_item_permissions_check( $request ) : $allowed;
	}

	private function check_edit_access() {
		if ( current_user_can( get_post_type_object( $this->post_type )->cap->edit_posts ) ) {
			return true;
		}
		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to view mappings.', 'opendata-generator' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}
}
