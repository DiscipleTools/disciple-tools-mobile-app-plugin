<?php
/**
 * DT_Mobile_App_Menu class for the admin page
 *
 * @class       DT_Mobile_App_Menu
 * @version     0.1.0
 * @since       0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) { exit; // Exit if accessed directly
}

/**
 * Initialize menu class
 */
DT_Mobile_App_Menu::instance();

/**
 * Class DT_Mobile_App_Menu
 */
class DT_Mobile_App_Menu {

    public $token = 'dt_mobile_app';

    private static $_instance = null;

    /**
     * DT_Mobile_App_Menu Instance
     *
     * Ensures only one instance of DT_Mobile_App_Menu is loaded or can be loaded.
     *
     * @since 0.1.0
     * @static
     * @return DT_Mobile_App_Menu instance
     */
    public static function instance() {
        if ( is_null( self::$_instance ) ) {
            self::$_instance = new self();
        }
        return self::$_instance;
    } // End instance()


    /**
     * Constructor function.
     * @access  public
     * @since   0.1.0
     */
    public function __construct() {

        add_action( 'admin_menu', array( $this, 'register_menu' ) );
    } // End __construct()

    /**
     * Loads the subnav page
     * @since 0.1
     */
    public function register_menu() {
        add_submenu_page( 'dt_extensions', __( 'DT Mobile App', 'dt_mobile_app' ), __( 'DT Mobile App', 'dt_mobile_app' ), 'manage_dt', $this->token, [ $this, 'content' ] );
    }

    /**
     * Menu stub. Replaced when Disciple.Tools Theme fully loads.
     */
    public function extensions_menu() {}

    /**
     * Builds page contents
     * @since 0.1
     */
    public function content() {

        if ( !current_user_can( 'manage_dt' ) ) { // manage dt is a permission that is specific to Disciple.Tools and allows admins, strategists and dispatchers into the wp-admin
            wp_die( esc_attr__( 'You do not have sufficient permissions to access this page.' ) );
        }

        if ( isset( $_POST['dt_mobile_app_settings_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['dt_mobile_app_settings_nonce'] ) ), 'dt_mobile_app_settings' ) ) {
            if ( isset( $_POST['push_content'] ) && sanitize_key( wp_unslash( $_POST['push_content'] ) ) === 'full' ) {
                update_option( DT_Mobile_App_Plugin_Functions::PUSH_CONTENT_OPTION, 'full' );
            } else {
                delete_option( DT_Mobile_App_Plugin_Functions::PUSH_CONTENT_OPTION );
            }
        }
        $push_content = DT_Mobile_App_Plugin_Functions::get_push_content_setting();

        ?>
        <div class="wrap">
            <h2><?php esc_attr_e( 'DT Mobile App', 'dt_mobile_app' ) ?></h2>
            <hr style="border-top:1px solid darkgray">
            <span>&#x2705; Installed</span>

            <form method="post">
                <?php wp_nonce_field( 'dt_mobile_app_settings', 'dt_mobile_app_settings_nonce' ); ?>
                <h3><?php esc_html_e( 'Push notification content', 'dt_mobile_app' ) ?></h3>
                <p><?php esc_html_e( 'Push notifications are delivered through Expo, Google and Apple, and appear on the lock screen.', 'dt_mobile_app' ) ?></p>
                <p>
                    <label>
                        <input type="radio" name="push_content" value="generic" <?php checked( $push_content, 'generic' ) ?>>
                        <?php esc_html_e( 'Generic message ("You have a new notification"), with no names or comment text', 'dt_mobile_app' ) ?>
                    </label>
                </p>
                <p>
                    <label>
                        <input type="radio" name="push_content" value="full" <?php checked( $push_content, 'full' ) ?>>
                        <?php esc_html_e( 'Full notification text, including names and comment text', 'dt_mobile_app' ) ?>
                    </label>
                </p>
                <?php submit_button( __( 'Save', 'dt_mobile_app' ) ); ?>
            </form>

        </div><!-- End wrap -->
        <?php
    }
}
