<?php
class ODG_Ep_Mapping {

	/**
	 * @return array[] One entry per mapping post: '@type', '@id' (the fragment of its nodes),
	 *                 and 'fields' (custom field name => property).
	 */
	public function get_schema() {
		$schema   = array();
		$Mappings = new WP_Query(
			array(
				'post_type'      => ODG_Config::NAME,
				// Every mapping applies; the WP_Query default of 10 silently dropped the rest.
				'posts_per_page' => -1,
			)
		);
		// the_post() would replace the global post, which an edit screen cannot restore.
		foreach ( $Mappings->posts as $mapping ) {
			$schema[] = array(
				'@type'  => get_the_title( $mapping ),
				'@id'    => '#mapping-' . $mapping->ID,
				'fields' => $this->get_fields( $mapping->ID ),
			);
		}
		return $schema;
	}

	/**
	 * @return string[] Custom field name => property.
	 */
	public function get_fields( $mapping_id ) {
		$fields = array();
		foreach ( get_post_meta( $mapping_id ) as $key => $value ) {
			if ( ! preg_match( '%^_%' , $key ) ) {
				$fields[ $key ] = $value[0];
			}
		}
		return $fields;
	}
}
