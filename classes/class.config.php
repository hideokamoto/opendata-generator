<?php
class ODG_Config {
	/**
	 * name
	 */
	const NAME = 'opendata-generator';

	/**
	 * display_name
	 */
	const DISPNAME = 'Opendata Generator';

	/**
	 * prefix
	 */
	const PREFIX = 'odg-';

	/**
	 * Rewrite endpoints and the URLs that accept them
	 */
	const ENDPOINTS = array(
		'odg-jsonld'         => EP_ROOT | EP_PERMALINK | EP_PAGES,
		'odg-jsonld-context' => EP_ROOT,
	);
}
