<?php
/**
 * @package Opendata Generator
 * @version 3.0.3
 */
/*
Plugin Name: Opendata Generator
Plugin URI: https://github.com/hideokamoto/opendata-generator/
Description: This Plugin can make jsonld for Linked Open Data. Using CustomField Plugin.
Author: Hidetaka Okamoto
Version: 3.0.3
Requires at least: 5.9
Requires PHP: 7.4
Author URI: http://wp-kyoto.net/
*/

class Opendata_generator {

	/**
	 * __construct
	 */
	public function __construct() {
		require_once plugin_dir_path( __FILE__ ) . 'classes/class.config.php';
		require_once plugin_dir_path( __FILE__ ) . 'classes/admin/class.admin.panels.php';
		require_once plugin_dir_path( __FILE__ ) . 'classes/admin/class.admin.schema.php';
		require_once plugin_dir_path( __FILE__ ) . 'classes/ep/class.ep.mapping.php';
		require_once plugin_dir_path( __FILE__ ) . 'classes/ep/class.ep.schema.php';
		require_once plugin_dir_path( __FILE__ ) . 'classes/class.jsonld.content.php';
		require_once plugin_dir_path( __FILE__ ) . 'classes/class.mapping.rest.controller.php';
		require_once plugin_dir_path( __FILE__ ) . 'classes/class.block.editor.php';
		add_action( 'plugins_loaded', array( $this, 'plugins_loaded' ) );
		register_activation_hook( __FILE__ , array( $this, 'activation_callback' ) );
		//register_uninstall_hook( __FILE__, array( __CLASS__, 'uninstall' ) );
	}
	/**
	 * 翻訳ファイルの読み込み
	 */
	public function plugins_loaded() {
		load_plugin_textdomain(
			'opendata-generator',
			false,
			dirname( plugin_basename( __FILE__ ) ) . '/languages'
		);
		add_action( 'after_setup_theme', array( $this, 'after_setup_theme' ) );
	}

	/**
	 * 各クラスの読み込み
	 */
	public function after_setup_theme() {
		add_action( 'init'			 , array( $this, 'register_post_type' ) );
		add_action( 'init'			 , array( $this, 'add_endpoint' ) );
		add_action( 'wp_loaded'	   , array( $this, 'update_rewrite_rules' ) );
		add_action( 'admin_menu'	   , array( $this, 'admin_menu' ) );
		add_action( 'admin_init'	   , array( $this, 'admin_init' ) );
		add_action( 'template_redirect', array( $this, 'odg_redirect' ) );
		( new ODG_Block_Editor() )->register_hooks();
	}

	/**
	 * 有効化時の処理
	 */
	public function activation_callback() {
		$this->add_endpoint();
		flush_rewrite_rules();
	}

	 /**
	  * エンドポイントの追加
	  */
	public function add_endpoint() {
		foreach ( ODG_Config::ENDPOINTS as $name => $places ) {
			add_rewrite_endpoint( $name, $places );
		}
	}

	/**
	 * Rebuild the stored rewrite rules once after an update, which does not run the activation hook.
	 * Runs on wp_loaded, after every plugin has registered its post types on init.
	 */
	public function update_rewrite_rules() {
		if ( ODG_Config::ENDPOINTS !== get_option( 'odg-rewrite-endpoints' ) ) {
			flush_rewrite_rules( false );
			update_option( 'odg-rewrite-endpoints', ODG_Config::ENDPOINTS );
		}
	}

	/**
	 * カスタム投稿タイプの登録。メニュー表示は別メソッドで実行
	 */
	public function register_post_type() {
		$labels = array(
			'name'	=> __( ODG_Config::DISPNAME, 'opendata-generator' ),
			'menu_name'	 => __( ODG_Config::DISPNAME, 'opendata-generator' ),
			'name_admin_bar'	=> __( ODG_Config::DISPNAME, 'opendata-generator' ),
			'add_new'	=> __( 'Add New', 'opendata-generator' ),
			'add_new_item'	=> __( 'Add New', 'opendata-generator' ),
			'new_item'	=> __( 'New Field', 'opendata-generator' ),
			'edit_item'	=> __( 'Edit Field', 'opendata-generator' ),
			'view_item'	=> __( 'View Field', 'opendata-generator' ),
			'all_items'	=> __( 'All Fields', 'opendata-generator' ),
			'search_items'	 => __( 'Search Fields', 'opendata-generator' ),
			'parent_item_colon'	=> __( 'Parent Fields:', 'opendata-generator' ),
			'not_found'	=> __( 'No Fields found.', 'opendata-generator' ),
			'not_found_in_trash'	=> __( 'No Fields found in Trash.', 'opendata-generator' )
		);
		$args = array(
			'label'		   => ODG_Config::DISPNAME,
			'labels'		  => $labels,
			'public'		  => false,
			'show_ui'		 => true,
			'capability_type' => 'page',
			'supports'		=> array( 'title', 'editor', 'custom-fields', 'page-attributes' ),
			'show_in_menu'	=> false,
			'show_in_rest'	=> true,
			'rest_controller_class' => 'ODG_Mapping_REST_Controller',
			'template'		=> array( array( ODG_Block_Editor::MAPPING_BLOCK ) ),
			'template_lock'	=> 'all',
		);
		register_post_type( ODG_Config::NAME, $args );
	}

	/**
	 * 管理画面にメニューを追加
	 */
	public function admin_menu() {
		$ODG_Admin_Panels = new ODG_Admin_Panels();
		add_menu_page(
			__( ODG_Config::DISPNAME , 'opendata-generator' ),
			__( ODG_Config::DISPNAME , 'opendata-generator' ),
			'manage_options',
			'odg-admin-menu',
			array( $ODG_Admin_Panels, 'odg_admin_menu' ),
			false,
			'81'
		);
		add_submenu_page(
			'odg-admin-menu',
			__( 'Schema Settings' , 'opendata-generator' ),
			__( 'Schema Settings' , 'opendata-generator' ),
			'manage_options',
			'odg-schema',
			array( $ODG_Admin_Panels, 'odg_admin_schema' )
		);
		add_submenu_page(
			'odg-admin-menu',
			__( 'Mapping List' , 'opendata-generator' ),
			__( 'Mapping List' , 'opendata-generator' ),
			'manage_options',
			'edit.php?post_type=' . ODG_Config::NAME
		);
		add_submenu_page(
			'odg-admin-menu',
			__( 'Create Mapping' , 'opendata-generator' ),
			__( 'Create Mapping' , 'opendata-generator' ),
			'manage_options',
			'post-new.php?post_type=' . ODG_Config::NAME
		);
	}

	/**
	 * 各種設定の保存処理
	 */
	public function admin_init () {
		if ( isset ( $_POST['odg-schema'] ) && $_POST['odg-schema'] ) {
			$Schema = new ODG_Admin_Schema();
			$Schema->save_schema();
		}
	}

	/**
	 * データの表示処理
	 */
	public function odg_redirect() {
		global $wp_query;
		if ( is_404() ) {
			return;
		}

		try {
			if ( isset( $wp_query->query['odg-jsonld'] ) ) {
				$json = $this->get_content();
			} elseif ( isset( $wp_query->query['odg-jsonld-context'] ) ) {
				$json = $this->get_context();
			} else {
				return;
			}
			echo $json;
		} catch ( Exception $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'OpenData Generator Error: ' . $e->getMessage() );
			}
			$wp_query->set_404();
			status_header( 404 );
		}
		exit;
	}

	private function get_content() {
		$mappings = ( new ODG_Ep_Mapping() )->get_schema();
		if ( ! $mappings ) {
			throw new Exception( 'No mapping schema defined' );
		}

		$this->send_headers();

		$content = new ODG_JSONLD_Content();
		$items   = is_singular() || $GLOBALS['wp_query']->is_posts_page
			? $content->get_post_content( $mappings, get_queried_object_id() )
			: $content->get_content( $mappings );
		if ( ! $items ) {
			throw new Exception( 'No content found' );
		}

		$json = json_encode( $items, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( false === $json ) {
			throw new Exception( 'JSON encoding error: ' . json_last_error_msg() );
		}
		return $json;
	}

	private function get_context() {
		$context = ( new ODG_Ep_Schema() )->get_context();
		if ( ! $context ) {
			throw new Exception( 'Context generation failed' );
		}

		$this->send_headers();
		return $context;
	}

	/**
	 * CORS is opened for the JSON-LD endpoints only, not for every front-end page.
	 */
	private function send_headers() {
		header( 'Access-Control-Allow-Origin: *' );
		header( 'Content-type: application/ld+json; charset=UTF-8' );
	}

}

new Opendata_generator();
