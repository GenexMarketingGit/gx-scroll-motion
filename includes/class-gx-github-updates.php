<?php
/**
 * Native WordPress updates from this plugin's public GitHub releases.
 * Each release must have a versioned install ZIP and update.json.
 * Existing installs must first install an updater-enabled version; WP 5.8+
 * checks Update URI, and automatic installation follows site auto-update settings.
 * On multisite, the updater must be loaded on the main site/network admin.
 */
defined( 'ABSPATH' ) || exit;

final class GX_Scroll_Motion_Github_Updates {
    const REPO = 'https://github.com/GenexMarketingGit/gx-scroll-motion';
    const SLUG = 'gx-scroll-motion';
    const MAIN = 'gx-scroll-motion.php';
    private static $file;
    private static $latest;
    private static $checked = false;

    public static function hooks( $file ) {
        // Never replace a development checkout or an independently renamed folder.
        if ( file_exists( dirname( $file ) . '/.source' ) || file_exists( dirname( $file ) . '/.git' )
            || self::SLUG . '/' . self::MAIN !== plugin_basename( $file ) ) {
            return;
        }
        self::$file = $file;
        add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
        add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
    }

    private static function latest() {
        if ( self::$checked ) {
            return self::$latest;
        }
        self::$checked = true;
        $response = wp_safe_remote_get(
            self::REPO . '/releases/latest/download/update.json',
            array( 'timeout' => wp_doing_cron() ? 15 : 5, 'limit_response_size' => 65536 )
        );
        if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
            return null;
        }
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $data ) || ! is_string( $data['version'] ?? null )
            || ! preg_match( '/^\d+\.\d+\.\d+$/D', $data['version'] ) ) {
            return null;
        }
        $text = static function ( $key ) use ( $data ) {
            return is_string( $data[ $key ] ?? null ) ? sanitize_text_field( $data[ $key ] ) : '';
        };
        self::$latest = array(
            'version'      => $data['version'],
            // Never accept a package URL from update.json.
            'package'      => self::REPO . '/releases/download/v' . $data['version'] . '/' . self::SLUG . '.zip',
            'requires'     => $text( 'requires' ),
            'requires_php' => $text( 'requires_php' ),
            'tested'       => $text( 'tested' ),
            'released'     => $text( 'released' ),
            'changes'      => array_filter( (array) ( $data['changes'] ?? array() ), 'is_string' ),
        );
        return self::$latest;
    }

    public static function check( $update, $plugin_data, $plugin_file ) {
        if ( plugin_basename( self::$file ) !== $plugin_file ) {
            return $update;
        }
        $new = self::latest();
        if ( ! $new ) {
            return $update;
        }
        return array(
            'slug' => self::SLUG,
            'version' => $new['version'],
            'url' => self::REPO,
            'package' => $new['package'],
            'requires' => $new['requires'],
            'requires_php' => $new['requires_php'],
            'tested' => $new['tested'],
        );
    }

    public static function details( $result, $action, $args ) {
        if ( 'plugin_information' !== $action || self::SLUG !== ( $args->slug ?? '' ) ) {
            return $result;
        }
        $new = self::latest();
        if ( ! $new ) {
            return new WP_Error( 'gx_plugin_updates', 'The latest version could not be read from GitHub. Try again later.' );
        }
        $plugin = get_plugin_data( self::$file, false, false );
        return (object) array(
            'name' => $plugin['Name'],
            'slug' => self::SLUG,
            'version' => $new['version'],
            'author' => esc_html( $plugin['Author'] ),
            'homepage' => self::REPO,
            'requires' => $new['requires'],
            'requires_php' => $new['requires_php'],
            'tested' => $new['tested'],
            'last_updated' => $new['released'],
            'download_link' => $new['package'],
            'sections' => array(
                'description' => '<p>' . esc_html( $plugin['Description'] ) . '</p>',
                'changelog' => '<h4>' . esc_html( $new['version'] ) . '</h4><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $new['changes'] ) ) . '</li></ul>',
            ),
        );
    }
}
