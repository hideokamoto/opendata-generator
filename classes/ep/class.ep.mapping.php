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
		while ( $Mappings->have_posts() ) {
			$Mappings->the_post();
			$fields = array();
			foreach ( get_post_meta( get_the_ID() ) as $key => $value ) {
				if ( ! preg_match( '%^_%' , $key ) ) {
					$fields[ $key ] = $value[0];
				}
			}
			$schema[] = array(
				'@type'  => get_the_title(),
				'@id'    => '#mapping-' . get_the_ID(),
				'fields' => $fields,
			);
		}
		wp_reset_postdata();
		return $schema;
	}
}
