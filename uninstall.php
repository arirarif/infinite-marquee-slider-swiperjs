<?php
/**
 * Uninstall script for Infinite Marquee Slider Extended
 * 
 * This file is executed when the plugin is deleted via the WordPress admin.
 * It cleans up all plugin data from the database.
 * 
 * @package InfiniteMarqueeSlider
 * @since 1.2.1
 */

// Security: If uninstall not called from WordPress, exit immediately.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Security: Additional check to prevent direct access
if ( ! current_user_can( 'delete_plugins' ) ) {
    exit;
}

/**
 * Security: Clean up all plugin data with proper validation
 */
function ims_uninstall_cleanup() {
    global $wpdb;
    
    // Define post type constant for consistency
    $post_type = 'ims_slider';
    
    // Security: Validate post type name
    if ( empty( $post_type ) || ! preg_match( '/^[a-zA-Z_][a-zA-Z0-9_]*$/', $post_type ) ) {
        return;
    }
    
    try {
        // Get all post IDs of our custom post type with prepared statement
        $post_ids = $wpdb->get_col( 
            $wpdb->prepare( 
                "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 
                $post_type 
            ) 
        );
        
        // Security: Validate result and proceed only if we have valid data
        if ( ! empty( $post_ids ) && is_array( $post_ids ) ) {
            foreach ( $post_ids as $post_id ) {
                // Security: Validate each post ID
                $post_id = intval( $post_id );
                if ( $post_id <= 0 ) {
                    continue;
                }
                
                // Security: Verify the post exists and is of correct type before deletion
                $post = get_post( $post_id );
                if ( ! $post || $post->post_type !== $post_type ) {
                    continue;
                }
                
                // Delete post meta for slider images (with validation)
                $meta_key = '_ims_slider_images';
                if ( metadata_exists( 'post', $post_id, $meta_key ) ) {
                    delete_post_meta( $post_id, $meta_key );
                }
                
                // Security: Use wp_delete_post with force delete and verification
                $deleted = wp_delete_post( $post_id, true );
                
                // Log if deletion failed (optional - for debugging)
                if ( ! $deleted && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    error_log( "IMS Uninstall: Failed to delete post ID {$post_id}" );
                }
            }
        }
        
        // Security: Clean up any orphaned meta data
        $wpdb->query( 
            $wpdb->prepare(
                "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s",
                '_ims_slider_images'
            )
        );
        
        // Security: Clean up any remaining post type entries (failsafe)
        $wpdb->query( 
            $wpdb->prepare(
                "DELETE FROM {$wpdb->posts} WHERE post_type = %s",
                $post_type
            )
        );
        
        // Security: Clean up any plugin options (if any were added in future versions)
        $option_names = array(
            'ims_plugin_version',
            'ims_settings',
            'ims_activation_time',
            'ims_max_images',
            'ims_cache_duration'
        );
        
        foreach ( $option_names as $option_name ) {
            if ( get_option( $option_name ) !== false ) {
                delete_option( $option_name );
            }
        }
        
        // Security: Clear any cached data
        wp_cache_flush();
        
    } catch ( Exception $e ) {
        // Security: Log errors but don't expose them
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( 'IMS Uninstall Error: ' . $e->getMessage() );
        }
    }
}

// Execute the cleanup
ims_uninstall_cleanup();

// Security: Final verification - ensure we're still in uninstall context
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

function refreshPreview() {
    imageList.empty().append('<li class=\"loading\">' + '" . esc_js( __( 'Loading images...', 'infinite-marquee-slider' ) ) . "' + '</li>');
}




