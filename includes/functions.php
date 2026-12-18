<?php


class DT_Mobile_App_Plugin_Functions
{
    const EXPO_PUSH_URL = 'https://exp.host/--/api/v2/push/send';
    const MAX_PUSH_DEVICES = 10;
    const PUSH_CONTENT_OPTION = 'dt_mobile_app_push_content';

    private static $_instance = null;
    public static function instance() {
        if ( is_null( self::$_instance ) ) {
            self::$_instance = new self();
        }
        return self::$_instance;
    } // End instance()

    public function __construct() {
        add_filter( 'dt_after_get_post_fields_filter', [ $this, 'dt_filter_get_post' ], 1, 2 );
        add_filter( 'jwt_auth_token_before_dispatch', [ $this, 'include_fields_in_login_endpoint' ], 10, 2 );
        add_action( 'dt_update_user', [ $this, 'dt_update_user' ], 10, 2 );
        add_action( 'dt_get_site_notification_options', [ $this, 'dt_get_site_notification_options' ], 10, 1 );
        add_action( 'send_notification_on_channels', [ $this, 'send_notification_on_channels' ], 20, 4 );

        add_filter( 'dt_post_type_modules_after', [ $this, 'dt_post_type_modules_after' ], 1000, 1 );

        self::delete_legacy_expo_token_file();
    }

    public function dt_post_type_modules_after( $modules ){
        if ( isset( $modules['access_module'] ) && !empty( $modules['access_module']['enabled'] ) ){
            $modules['access_module']['locked'] = true;
        }
        if ( isset( $modules['dmm_module'] ) && !empty( $modules['dmm_module']['enabled'] ) ){
            $modules['dmm_module']['locked'] = true;
        }
        return $modules;
    }

    private function get_group_baptized( $group_id ){
        //get members who are baptized,
        //get group member count

        $member_count = get_post_meta( $group_id, 'member_count', true );
        global $wpdb;
        $baptized = $wpdb->get_var( $wpdb->prepare( "
            SELECT COUNT(*)
            FROM $wpdb->p2p as p2p
            INNER JOIN $wpdb->postmeta pm ON ( p2p.p2p_from = pm.post_id AND pm.meta_key = 'milestones' )
            WHERE p2p_type = 'contacts_to_groups' and p2p_to = %s
            AND pm.meta_value = 'milestone_baptized'
        ", $group_id ) );
        return [
            'member_count' => $member_count,
            'baptized' => $baptized
        ];
    }

    public function dt_filter_get_post( array $fields, string $post_type = '' ){
        if ( $post_type === 'groups' ){
            $counts = $this->get_group_baptized( $fields['ID'] );
            $fields['baptized_member_count'] = $counts['baptized'];
            foreach ( $fields['parent_groups'] as &$g ){
                if ( !DT_Posts::can_view( 'groups', $g['ID'] ) ){
                    continue;
                }
                $counts = $this->get_group_baptized( $g['ID'] );
                $g['baptized_member_count'] = $counts['baptized'];
                $g['member_count'] = $counts['member_count'];
                $g['is_church'] = $this->is_church( $g['ID'] );
            }
            foreach ( $fields['child_groups'] as &$g ){
                if ( !DT_Posts::can_view( 'groups', $g['ID'] ) ){
                    continue;
                }
                $counts = $this->get_group_baptized( $g['ID'] );
                $g['baptized_member_count'] = $counts['baptized'];
                $g['member_count'] = $counts['member_count'];
                $g['is_church'] = $this->is_church( $g['ID'] );
            }
            foreach ( $fields['peer_groups'] as &$g ){
                if ( !DT_Posts::can_view( 'groups', $g['ID'] ) ){
                    continue;
                }
                $counts = $this->get_group_baptized( $g['ID'] );
                $g['baptized_member_count'] = $counts['baptized'];
                $g['member_count'] = $counts['member_count'];
                $g['is_church'] = $this->is_church( $g['ID'] );
            }
        }

        return $fields;
    }

    private function is_church( $post_id ){
        $health_metrics = get_post_meta( $post_id, 'health_metrics' );
        $group_type = get_post_meta( $post_id, 'group_type', true );
        return $group_type === 'church' || in_array( 'church_commitment', $health_metrics );
    }


    public function include_fields_in_login_endpoint( $data, $user ){
        $data['locale'] = get_user_locale( $user->ID );
        return $data;
    }

    public function dt_update_user( $user, $fields ){
        if ( ( isset( $fields['add_push_token'] ) || isset( $fields['remove_push_token'] ) ) && (int) $user->ID !== get_current_user_id() ){
            throw new Exception( 'Push notification devices can only be changed by the user', 403 );
        }
        if ( isset( $fields['add_push_token'] ) ) {
            $push_tokens = get_user_option( 'dt_push_tokens', $user->ID );
            if ( !is_array( $push_tokens ) ){
                $push_tokens = [];
            }
            if ( isset( $fields['add_push_token']['token'], $fields['add_push_token']['device_id'] ) ){
                $token = self::get_expo_token( $fields['add_push_token']['token'] );
                $device_id = $fields['add_push_token']['device_id'];
                if ( $token === null || !is_scalar( $device_id ) || strlen( (string) $device_id ) > 100 ){
                    throw new Exception( 'Invalid "token" or "device_id" field', 400 );
                }
                $stored_tokens = $push_tokens;
                unset( $push_tokens[$device_id] );
                $push_tokens[$device_id] = [
                    'token' => $token
                ];
                //keep the most recently registered devices
                $push_tokens = array_slice( $push_tokens, -self::MAX_PUSH_DEVICES, null, true );
                if ( $push_tokens !== $stored_tokens ){
                    $update = update_user_option( $user->ID, 'dt_push_tokens', $push_tokens );
                    if ( $update === false ){
                        throw new Exception( 'Something went wrong updating the push notification token', 500 );
                    }
                }
            } else {
                throw new Exception( 'Required "token" and "device_id" field', 400 );
            }
        }
        if ( isset( $fields['remove_push_token'] ) ) {
            $push_tokens = get_user_option( 'dt_push_tokens', $user->ID );
            if ( !is_array( $push_tokens ) ){
                $push_tokens = [];
            }
            if ( isset( $fields['remove_push_token']['device_id'] ) && is_scalar( $fields['remove_push_token']['device_id'] ) && isset( $push_tokens[$fields['remove_push_token']['device_id']] ) ) {
                unset( $push_tokens[$fields['remove_push_token']['device_id']] );
                update_user_option( $user->ID, 'dt_push_tokens', $push_tokens );
            }
        }
    }

    public static function dt_get_site_notification_options( $notifications ){
        if ( !isset( $notifications['channels']['push_notifications'] ) ) {
            $notifications['channels']['push_notifications'] = [
                'label' => __( 'Push Notifications', 'disciple_tools' )
            ];
            foreach ( $notifications['types'] as $type_key => $type_value ){
                $notifications['types'][$type_key]['push_notifications'] = false;
            }
        }
        return $notifications;
    }

    /**
     * Called when any notification is sent from the theme
     */
    public static function send_notification_on_channels( $user_id, $notification, $notification_type, $already_sent = [] ) {
        $user = get_user_by( 'ID', $user_id );
        //if the user is a member of this site and is receiving notifications of this type
        if ( $user && Disciple_Tools_Users::is_instance_user( $user->ID ) && dt_user_notification_is_enabled( $notification_type, 'push_notifications', null, $user_id ) ) {
            $message = self::get_push_content_setting() === 'full'
                ? Disciple_Tools_Notifications::get_notification_message_html( $notification, false )
                : __( 'You have a new notification', 'dt_mobile_app' );
            $push_tokens = get_user_option( 'dt_push_tokens', $user->ID );
            if ( !is_array( $push_tokens ) ){
                $push_tokens = [];
            }
            $stored_tokens = $push_tokens;
            $recipients = [];
            foreach ( $push_tokens as $device_id => $value ){
                $token = self::get_expo_token( is_array( $value ) ? ( $value['token'] ?? null ) : null );
                //drop old-format entries and tokens Expo can't deliver to
                if ( is_numeric( $device_id ) || $token === null ){
                    unset( $push_tokens[$device_id] );
                    continue;
                }
                $recipients[$device_id] = $token;
            }

            if ( !empty( $recipients ) ) {
                $data = json_encode( array( 'id' => $notification['post_id'], 'type' => get_post_type( $notification['post_id'] ) ) );
                $messages = [];
                foreach ( $recipients as $token ){
                    $messages[] = [ 'body' => $message, 'data' => $data, 'to' => $token ];
                }
                $response = wp_remote_post( self::EXPO_PUSH_URL, [
                    'timeout' => 5,
                    'headers' => [
                        'Accept' => 'application/json',
                        'Content-Type' => 'application/json',
                    ],
                    'body' => wp_json_encode( $messages ),
                ] );
                $tickets = is_wp_error( $response ) ? null : ( json_decode( wp_remote_retrieve_body( $response ), true )['data'] ?? null );
                if ( !is_array( $tickets ) ){
                    dt_write_log( 'Push notification failed: ' . ( is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $response ) ) );
                } else {
                    $device_ids = array_keys( $recipients );
                    foreach ( $tickets as $index => $ticket ){
                        if ( ( $ticket['status'] ?? '' ) === 'error' ){
                            $error = $ticket['details']['error'] ?? 'unknown';
                            dt_write_log( 'Push notification error: ' . $error );
                            if ( $error === 'DeviceNotRegistered' && isset( $device_ids[$index] ) ){
                                unset( $push_tokens[ $device_ids[$index] ] );
                            }
                        }
                    }
                }
            }

            if ( $push_tokens !== $stored_tokens ){
                update_user_option( $user->ID, 'dt_push_tokens', $push_tokens );
            }
        }
    }

    /**
     * 'full' when pushes carry the notification text, 'generic' (the default) when they carry a generic message
     */
    public static function get_push_content_setting(){
        return get_option( self::PUSH_CONTENT_OPTION ) === 'full' ? 'full' : 'generic';
    }

    /**
     * The Expo push token in a stored token value (a string, or an array with the token in 'data'), or null
     */
    private static function get_expo_token( $token ){
        if ( is_array( $token ) ){
            $token = $token['data'] ?? null;
        }
        if ( is_string( $token ) && preg_match( '/^Expo(nent)?PushToken\[[A-Za-z0-9_-]{1,100}\]$/', $token ) ){
            return $token;
        }
        return null;
    }

    /**
     * Removes the push subscription file written by the Expo SDK that earlier releases bundled
     */
    private static function delete_legacy_expo_token_file(){
        $file = dirname( __DIR__ ) . '/vendor/alymosul/exponent-server-sdk-php/storage/tokens.json';
        if ( file_exists( $file ) ){
            wp_delete_file( $file );
        }
    }
}
