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
	 * Increase this when add_endpoint() changes, so that updated sites rebuild their rewrite rules.
	 */
	const REWRITE_VERSION = '2';
}
