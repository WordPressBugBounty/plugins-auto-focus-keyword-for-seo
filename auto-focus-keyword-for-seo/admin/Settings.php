<?php

namespace Pagup\AutoFocusKeyword;

use Pagup\AutoFocusKeyword\Core\Asset;

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Settings {
    public function __construct() {
        $settings = new \Pagup\AutoFocusKeyword\Controllers\SettingsController();
        $keyword = new \Pagup\AutoFocusKeyword\Controllers\KeywordController();
        $metabox = new \Pagup\AutoFocusKeyword\Controllers\MetaboxController();
        // Bulk fetch
        add_action( 'wp_ajax_bulk_fetch', array(&$keyword, 'bulk_fetch') );
        // Bulk add
        add_action( 'wp_ajax_bulk_add', array(&$keyword, 'bulk_add') );
        // Delete item
        add_action( 'wp_ajax_delete_item', array(&$keyword, 'delete_item') );
        // Sync date
        add_action( 'wp_ajax_sync_date', array(&$keyword, 'sync_date') );
        // Coverage, read again after a sync
        add_action( 'wp_ajax_afkw_coverage', array(&$keyword, 'coverage') );
        // Add settings page
        add_action( 'admin_menu', array(&$settings, 'add_settings') );
        // Add setting link to plugin page
        $plugin_base = AFKW_PLUGIN_BASE;
        add_filter( "plugin_action_links_{$plugin_base}", array(&$this, 'setting_link') );
        add_filter( 'plugin_row_meta', array(&$this, 'agent_control_row_meta'), 10, 2 );
        // Add styles and scripts
        add_action( 'admin_enqueue_scripts', array(&$this, 'assets') );
        add_filter(
            'script_loader_tag',
            array(&$this, 'add_module_to_script'),
            10,
            3
        );
    }

    public function setting_link( $links ) {
        array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . AFKW_NAME ) ) . '">Settings</a>' );
        return $links;
    }

    public function agent_control_row_meta( $links, $file ) {
        if ( AFKW_PLUGIN_BASE !== $file ) {
            return $links;
        }

        $active = defined( 'PAC_VERSION' ) || class_exists( '\\Pagup\\AgentControl\\Plugin', false );
        $url = $active ? admin_url( 'admin.php?page=pagup-agent-control' ) : 'https://wpagentcontrol.com/';
        $label = sprintf(
            /* translators: 1: Pagup ecosystem label, 2: product name. */
            __( '%1$s · %2$s', 'auto-focus-keyword-for-seo' ),
            __( 'Part of the Pagup ecosystem', 'auto-focus-keyword-for-seo' ),
            __( 'Agent Control', 'auto-focus-keyword-for-seo' )
        );
        $attributes = $active ? '' : ' target="_blank" rel="noopener noreferrer"';

        $links[] = sprintf(
            '<a href="%1$s"%2$s>%3$s</a>',
            esc_url( $url ),
            $attributes,
            esc_html( $label )
        );

        return $links;
    }

    public function assets( $hook_suffix = '' ) {
        // The settings page is the top-level menu page registered with this slug.
        if ( 'toplevel_page_' . AFKW_NAME === $hook_suffix ) {
            Asset::style_remote( 'afkw__font', 'https://fonts.googleapis.com/css2?family=Poppins:wght@400;700&display=swap' );
            Asset::style( 'afkw__flexboxgrid', 'admin/assets/flexboxgrid.min.css' );
            Asset::style( 'afkw__styles', 'admin/assets/app.css' );
            Asset::style( 'afkw__multiselect', 'vendor/js/multiselect-2.6.2.css' );
            Asset::script(
                'ails__qs',
                'vendor/js/qs.min.js',
                array(),
                true
            );
            Asset::script(
                'afkw__axios',
                'vendor/js/axios.min.js',
                array(),
                true
            );
            Asset::script(
                'afkw__vuejs',
                'vendor/js/vue.min.js',
                array(),
                true
            );
            Asset::script(
                'afkw__multiselect',
                'vendor/js/multiselect-2.6.2.js',
                array(),
                true
            );
            Asset::script(
                'afkw__script',
                'admin/assets/app.js',
                array(),
                true
            );
        }
        Asset::style( 'afkw__styles', 'admin/assets/metabox.css' );
        Asset::script(
            'afkw__metabox-script',
            'admin/assets/metabox.js',
            array('jquery'),
            true
        );
    }

    public function add_module_to_script( $tag, $handle ) {
        if ( 'afkw__script' === $handle ) {
            $tag = str_replace( 'type="text/javascript"', "", $tag );
            $tag = str_replace( "type='text/javascript'", "", $tag );
            $tag = str_replace( ' src', ' type="module" src', $tag );
            return $tag;
        }
        return $tag;
    }

}

$afkw_settings = new Settings();
