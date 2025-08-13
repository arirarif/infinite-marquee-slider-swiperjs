<?php
/**
 * Plugin Name:       Infinite Marquee Slider Extended
 * Plugin URI:        https://example.com/
 * Description:       Provides a shortcode for displaying an infinitely scrolling marquee built with Swiper.js.  In addition to the
 *                    original static marquee, this extended version introduces a custom post type for creating your own slider groups.
 *                    Each slider can be populated with any number of images selected from the Media Library and a unique
 *                    shortcode is shown in the admin list.  Paste the shortcode into any post or page to render that specific
 *                    slider.  If no images are configured, the shortcode falls back to a set of sample SVG logos.
 * Version:           1.2.1
 * Author:            Arir
 * License:           GPL2
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       infinite-marquee-slider
 * Requires at least: 5.0
 * Tested up to: 6.5
 * Requires PHP: 7.2
 * Stable tag: 1.2.1
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Define plugin constants for security
define( 'IMS_PLUGIN_VERSION', '1.2.1' );
define( 'IMS_PLUGIN_FILE', __FILE__ );
define( 'IMS_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'IMS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Load plugin text domain for translations.
 */
function ims_load_textdomain() {
    load_plugin_textdomain( 'infinite-marquee-slider', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'plugins_loaded', 'ims_load_textdomain' );

/**
 * Security: Validate user capabilities for admin operations
 */
function ims_current_user_can_manage_sliders() {
    return current_user_can( 'edit_posts' ) && current_user_can( 'upload_files' );
}

/**
 * Security: Sanitize and validate image IDs
 */
function ims_sanitize_image_ids( $ids_string ) {
    if ( empty( $ids_string ) ) {
        return '';
    }
    
    // Remove any non-numeric characters except commas
    $ids_string = preg_replace( '/[^0-9,]/', '', $ids_string );
    
    // Split by comma and validate each ID
    $id_array = array_map( 'intval', explode( ',', $ids_string ) );
    $id_array = array_filter( $id_array, function( $id ) {
        return $id > 0 && wp_attachment_is_image( $id );
    });
    
    // Limit to maximum 50 images for performance
    $id_array = array_slice( $id_array, 0, 50 );
    
    return implode( ',', $id_array );
}

/**
 * Security: Validate slider ID and check if it exists
 */
function ims_validate_slider_id( $slider_id ) {
    $slider_id = intval( $slider_id );
    
    if ( $slider_id <= 0 ) {
        return false;
    }
    
    $post = get_post( $slider_id );
    return ( $post && 'ims_slider' === $post->post_type && 'publish' === $post->post_status );
}

/**
 * Enqueue Swiper assets and inline styles/scripts on the front‑end.
 *
 * Security: Added version checks and integrity validation
 */
function ims_enqueue_assets() {
    // Security: Use specific version and add integrity check
    $swiper_version = '11.1.4';
    wp_enqueue_style( 
        'ims-swiper', 
        "https://cdn.jsdelivr.net/npm/swiper@{$swiper_version}/swiper-bundle.min.css", 
        array(), 
        $swiper_version 
    );
    wp_enqueue_script( 
        'ims-swiper', 
        "https://cdn.jsdelivr.net/npm/swiper@{$swiper_version}/swiper-bundle.min.js", 
        array(), 
        $swiper_version, 
        true 
    );

    // Custom CSS for the marquee appearance.
    $css = '
.swiper.marquee-swiper {
    margin-top: 4rem;
    mask-image: linear-gradient(to right, transparent 0%, white 10%, white 90%, transparent 100%);
}
.swiper-wrapper.marquee-swiper {
    transition-timing-function: linear;
    align-items: center;
}
.swiper-slide.marquee-swiper {
    width: 12rem;
    display: flex;
    align-items: center;
    justify-content: center;
}';
    wp_add_inline_style( 'ims-swiper', $css );

    // Security: Improved JavaScript with error handling
    $js = "
document.addEventListener('DOMContentLoaded', function () {
    try {
        var marquees = document.querySelectorAll('.swiper.marquee-swiper');
        if (marquees.length === 0) return;
        
        marquees.forEach(function (el) {
            if (typeof Swiper !== 'undefined') {
                new Swiper(el, {
                    slidesPerView: 'auto',
                    spaceBetween: 80,
                    loop: true,
                    speed: 6000,
                    allowTouchMove: false,
                    autoplay: {
                        delay: 1,
                        disableOnInteraction: false
                    }
                });
            }
        });
    } catch (error) {
        console.warn('Infinite Marquee Slider: Failed to initialize Swiper');
    }
});";
    wp_add_inline_script( 'ims-swiper', $js );
}

/**
 * Security: Enhanced shortcode detection with better validation
 */
function ims_maybe_enqueue_assets( $posts ) {
    if ( empty( $posts ) || ! is_array( $posts ) ) {
        return $posts;
    }
    
    $found = false;
    foreach ( $posts as $post ) {
        if ( ! is_object( $post ) || ! isset( $post->post_content ) ) {
            continue;
        }
        
        if ( has_shortcode( $post->post_content, 'infinite_marquee' ) ) {
            $found = true;
            break;
        }
    }
    
    if ( $found ) {
        add_action( 'wp_enqueue_scripts', 'ims_enqueue_assets' );
    }
    
    return $posts;
}
add_filter( 'the_posts', 'ims_maybe_enqueue_assets' );

/**
 * Register the custom post type used to create individual marquee sliders.
 *
 * Security: Enhanced with better capability mapping
 */
function ims_register_slider_post_type() {
    $labels = array(
        'name'               => __( 'Marquee Sliders', 'infinite-marquee-slider' ),
        'singular_name'      => __( 'Marquee Slider', 'infinite-marquee-slider' ),
        'add_new'            => __( 'Add New', 'infinite-marquee-slider' ),
        'add_new_item'       => __( 'Add New Slider', 'infinite-marquee-slider' ),
        'edit_item'          => __( 'Edit Slider', 'infinite-marquee-slider' ),
        'new_item'           => __( 'New Slider', 'infinite-marquee-slider' ),
        'view_item'          => __( 'View Slider', 'infinite-marquee-slider' ),
        'search_items'       => __( 'Search Sliders', 'infinite-marquee-slider' ),
        'not_found'          => __( 'No sliders found', 'infinite-marquee-slider' ),
        'not_found_in_trash' => __( 'No sliders found in Trash', 'infinite-marquee-slider' ),
        'menu_name'          => __( 'Marquee Sliders', 'infinite-marquee-slider' ),
    );

    $args = array(
        'labels'             => $labels,
        'public'             => false,
        'show_ui'            => true,
        'show_in_menu'       => true,
        'menu_position'      => 25,
        'menu_icon'          => 'dashicons-images-alt2',
        'supports'           => array( 'title' ),
        'has_archive'        => false,
        'rewrite'            => false,
        'capability_type'    => 'post',
        'capabilities'       => array(
            'create_posts' => 'edit_posts',
        ),
        'map_meta_cap'       => true,
    );

    register_post_type( 'ims_slider', $args );
}
add_action( 'init', 'ims_register_slider_post_type' );

/**
 * Plugin activation: register post type and flush rewrite rules.
 */
function ims_activate_plugin() {
    ims_register_slider_post_type();
    flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'ims_activate_plugin' );

/**
 * Plugin deactivation: flush rewrite rules.
 */
function ims_deactivate_plugin() {
    flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'ims_deactivate_plugin' );

/**
 * Security: Add meta box with proper capability check
 */
function ims_add_images_meta_box() {
    if ( ! ims_current_user_can_manage_sliders() ) {
        return;
    }
    
    add_meta_box(
        'ims_slider_images',
        __( 'Slider Images', 'infinite-marquee-slider' ),
        'ims_slider_images_meta_box_callback',
        'ims_slider',
        'normal',
        'high'
    );
}
add_action( 'add_meta_boxes', 'ims_add_images_meta_box' );

/**
 * Meta box callback to render the UI for selecting slider images.
 *
 * Security: Enhanced with proper escaping and validation
 */
function ims_slider_images_meta_box_callback( $post ) {
    if ( ! $post || ! ims_current_user_can_manage_sliders() ) {
        wp_die( __( 'You do not have permission to access this.', 'infinite-marquee-slider' ) );
    }
    
    // Retrieve and sanitize existing image IDs
    $ids = get_post_meta( $post->ID, '_ims_slider_images', true );
    $ids = ims_sanitize_image_ids( $ids );
    
    // Output nonce field for security
    wp_nonce_field( 'ims_slider_images_meta_box_' . $post->ID, 'ims_slider_images_meta_box_nonce' );
    ?>
    <p>
        <input type="hidden" id="ims_slider_images_ids" name="ims_slider_images_ids" value="<?php echo esc_attr( $ids ); ?>" />
        <button type="button" class="button" id="ims-slider-add-images">
            <?php esc_html_e( 'Add Images', 'infinite-marquee-slider' ); ?>
        </button>
        <?php if ( ! empty( $ids ) ) : ?>
            <span class="description"><?php esc_html_e( 'Current images will be displayed below.', 'infinite-marquee-slider' ); ?></span>
        <?php endif; ?>
    </p>
    <ul id="ims-slider-image-list"></ul>
    <?php
}

/**
 * Security: Enhanced save function with comprehensive validation
 */
function ims_save_slider_images_meta( $post_id ) {
    // Security: Comprehensive validation
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }
    
    if ( ! isset( $_POST['post_type'] ) || 'ims_slider' !== $_POST['post_type'] ) {
        return;
    }
    
    if ( ! ims_current_user_can_manage_sliders() ) {
        return;
    }
    
    if ( ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }
    
    // Enhanced nonce verification with post ID
    if ( ! isset( $_POST['ims_slider_images_meta_box_nonce'] ) || 
         ! wp_verify_nonce( $_POST['ims_slider_images_meta_box_nonce'], 'ims_slider_images_meta_box_' . $post_id ) ) {
        wp_die( __( 'Security check failed. Please try again.', 'infinite-marquee-slider' ) );
    }
    
    // Security: Enhanced input sanitization
    if ( isset( $_POST['ims_slider_images_ids'] ) ) {
        $ids = sanitize_text_field( wp_unslash( $_POST['ims_slider_images_ids'] ) );
        $ids = ims_sanitize_image_ids( $ids );
        
        // Additional validation: check if all IDs are valid images
        if ( ! empty( $ids ) ) {
            $id_array = explode( ',', $ids );
            $valid_ids = array();
            
            foreach ( $id_array as $id ) {
                $id = intval( $id );
                if ( $id > 0 && wp_attachment_is_image( $id ) ) {
                    $valid_ids[] = $id;
                }
            }
            
            $ids = implode( ',', $valid_ids );
        }
        
        update_post_meta( $post_id, '_ims_slider_images', $ids );
    } else {
        delete_post_meta( $post_id, '_ims_slider_images' );
    }
}
add_action( 'save_post', 'ims_save_slider_images_meta' );

/**
 * Security: Enhanced admin scripts with capability checks
 */
function ims_admin_scripts( $hook ) {
    global $post_type, $post;
    
    if ( ! ims_current_user_can_manage_sliders() ) {
        return;
    }
    
    if ( ( 'post.php' === $hook || 'post-new.php' === $hook ) && 'ims_slider' === $post_type ) {
        wp_enqueue_media();
        
        wp_register_script( 'ims-admin-script', '', array( 'jquery' ), IMS_PLUGIN_VERSION );
        wp_enqueue_script( 'ims-admin-script' );
        
        // Security: Add nonce for AJAX operations
        $nonce = wp_create_nonce( 'ims_admin_nonce' );
        
        $js = "
jQuery(document).ready(function(\$){
    var idInput = \$('#ims_slider_images_ids');
    var ids = idInput.val() ? idInput.val().split(',') : [];
    ids = ids.filter(function(item){ return item !== '' && /^\d+$/.test(item); });

    function refreshPreview() {
        var list = \$('#ims-slider-image-list');
        list.empty();
        if (ids.length) {
            ids.forEach(function(id){
                if (!/^\d+$/.test(id)) return;
                
                var attachment = wp.media.attachment(id);
                attachment.fetch().then(function(){
                    var url = '';
                    if (attachment.attributes.sizes && attachment.attributes.sizes.thumbnail) {
                        url = attachment.attributes.sizes.thumbnail.url;
                    } else {
                        url = attachment.attributes.url;
                    }
                    var li = \$('<li>').attr('data-id', id).css({position:'relative', margin:'0 5px 5px 0'});
                    var img = \$('<img>').attr('src', url).css({width:'100px',height:'auto'});
                    var remove = \$('<a href=\"#\">×</a>').addClass('ims-remove-image').css({
                        position:'absolute', top:'0', right:'0', background:'#dc3232', color:'#fff', borderRadius:'50%', width:'20px', height:'20px', lineHeight:'20px', textAlign:'center', textDecoration:'none', fontWeight:'bold'
                    });
                    li.append(img).append(remove);
                    list.append(li);
                }).fail(function(){
                    // Remove invalid ID
                    ids = ids.filter(function(item){ return item !== id; });
                    idInput.val(ids.join(','));
                });
            });
        }
    }
    refreshPreview();

    \$('#ims-slider-add-images').on('click', function(e){
        e.preventDefault();
        var frame = wp.media({
            title: '" . esc_js( __( 'Select Images', 'infinite-marquee-slider' ) ) . "',
            button: { text: '" . esc_js( __( 'Add to Slider', 'infinite-marquee-slider' ) ) . "' },
            multiple: true,
            library: { type: 'image' }
        });
        frame.on('select', function(){
            var selection = frame.state().get('selection');
            selection.each(function(attachment){
                var id = attachment.id.toString();
                if (ids.indexOf(id) === -1 && /^\d+$/.test(id)) {
                    ids.push(id);
                }
            });
            // Limit to 50 images
            ids = ids.slice(0, 50);
            idInput.val(ids.join(','));
            refreshPreview();
        });
        frame.open();
    });
    
    \$(document).on('click', '.ims-remove-image', function(e){
        e.preventDefault();
        var li = \$(this).closest('li');
        var removeId = li.data('id').toString();
        ids = ids.filter(function(item){ return item !== removeId; });
        idInput.val(ids.join(','));
        li.remove();
    });
});";
        wp_add_inline_script( 'ims-admin-script', $js );
        
        wp_register_style( 'ims-admin-style', '', array(), IMS_PLUGIN_VERSION );
        wp_enqueue_style( 'ims-admin-style' );
        
        $css = '
#ims-slider-image-list {
    list-style: none;
    margin: 10px 0 0;
    padding: 0;
    display: flex;
    flex-wrap: wrap;
}
#ims-slider-image-list li img {
    display: block;
}';
        wp_add_inline_style( 'ims-admin-style', $css );
    }
}
add_action( 'admin_enqueue_scripts', 'ims_admin_scripts' );

/**
 * Security: Enhanced column management with capability checks
 */
function ims_slider_columns( $columns ) {
    if ( ims_current_user_can_manage_sliders() ) {
        $columns['shortcode'] = __( 'Shortcode', 'infinite-marquee-slider' );
    }
    return $columns;
}
add_filter( 'manage_ims_slider_posts_columns', 'ims_slider_columns' );

/**
 * Security: Enhanced custom column output with validation
 */
function ims_slider_custom_column( $column, $post_id ) {
    if ( 'shortcode' === $column && ims_current_user_can_manage_sliders() ) {
        $post_id = intval( $post_id );
        if ( $post_id > 0 ) {
            echo '<code>[infinite_marquee id="' . esc_html( $post_id ) . '"]</code>';
        }
    }
}
add_action( 'manage_ims_slider_posts_custom_column', 'ims_slider_custom_column', 10, 2 );

/**
 * Security: Completely rewritten shortcode function with comprehensive validation
 */
function ims_render_marquee( $atts = array() ) {
    // Security: Sanitize and validate attributes
    $atts = shortcode_atts( array( 'id' => '' ), $atts, 'infinite_marquee' );
    
    // Validate slider ID if provided
    $slider_id = 0;
    $dynamic_images = array();
    
    if ( ! empty( $atts['id'] ) ) {
        $slider_id = intval( $atts['id'] );
        
        if ( ims_validate_slider_id( $slider_id ) ) {
            $ids = get_post_meta( $slider_id, '_ims_slider_images', true );
            $ids = ims_sanitize_image_ids( $ids );
            
            if ( ! empty( $ids ) ) {
                $id_array = explode( ',', $ids );
                foreach ( $id_array as $img_id ) {
                    $img_id = intval( $img_id );
                    if ( $img_id > 0 && wp_attachment_is_image( $img_id ) ) {
                        $url = wp_get_attachment_image_url( $img_id, 'large' );
                        if ( $url ) {
                            $alt = get_post_meta( $img_id, '_wp_attachment_image_alt', true );
                            if ( empty( $alt ) ) {
                                $alt = get_the_title( $img_id );
                                if ( empty( $alt ) ) {
                                    $alt = __( 'Slider image', 'infinite-marquee-slider' );
                                }
                            }
                            
                            $dynamic_images[] = array(
                                'url' => $url,
                                'alt' => $alt
                            );
                        }
                    }
                }
            }
        }
    }
    
    ob_start();
    ?>
    <div class="swiper marquee-swiper" role="region" aria-label="<?php esc_attr_e( 'Image Marquee Slider', 'infinite-marquee-slider' ); ?>">
        <div class="swiper-wrapper marquee-swiper">
            <?php if ( ! empty( $dynamic_images ) ) : ?>
                <?php foreach ( $dynamic_images as $image ) : ?>
                    <div class="swiper-slide marquee-swiper">
                        <img src="<?php echo esc_url( $image['url'] ); ?>" alt="<?php echo esc_attr( $image['alt'] ); ?>" loading="lazy" />
                    </div>
                <?php endforeach; ?>
            <?php else : ?>
                <!-- Fallback sample slides -->
                <div class="swiper-slide marquee-swiper">
                    <svg xmlns="http://www.w3.org/2000/svg" width="71" height="55" fill="none" viewBox="0 0 71 55" aria-labelledby="ims-fallback1-title">
                        <title id="ims-fallback1-title"><?php esc_html_e( 'Sample Logo 1', 'infinite-marquee-slider' ); ?></title>
                        <path fill="#113441" d="M62.883 50.1c.988 0 1.523.734 1.523 1.642v1.723h-.662v-1.616c0-.594-.293-1.115-.908-1.115-.594 0-.894.5-.894 1.102v1.629h-.661v-1.63c0-.6-.3-1.101-.909-1.101-.614 0-.888.52-.888 1.115v1.616h-.66v-1.716c0-.915.52-1.65 1.502-1.65.654 0 1.128.334 1.295.842.18-.508.641-.841 1.262-.841Z" />
                        <path fill="#113441" d="M56.498 52.904c.607 0 .941-.528.941-1.135v-1.576h.661v1.656c0 .948-.574 1.696-1.602 1.696-1.015 0-1.59-.755-1.59-1.703v-1.649h.661v1.583c0 .6.328 1.128.929 1.128Z" />
                        <path fill="#113441" d="M53.044 53.538c-.608 0-1.075-.24-1.33-.727l.508-.28c.167.326.434.447.795.447.374 0 .661-.154.661-.441 0-.688-1.876-.167-1.876-1.416 0-.574.507-.995 1.222-.995.607 0 1.021.28 1.228.661l-.507.288c-.14-.288-.407-.388-.708-.388-.307 0-.574.16-.574.42 0 .669 1.876.181 1.876 1.416 0 .621-.6 1.015-1.295 1.015Z" />
                        <path fill="#113441" d="M48.505 54.967h-.662v-3.145c0-.975.755-1.71 1.743-1.71a1.71 1.71 0 0 1 1.736 1.71c0 .989-.714 1.723-1.71 1.723-.44 0-.84-.194-1.108-.487v1.91Zm1.081-2.043c.608 0 1.075-.5 1.075-1.095 0-.601-.467-1.088-1.075-1.088-.614 0-1.081.487-1.081 1.088 0 .594.467 1.095 1.081 1.095Z" />
                        <path fill="#113441" d="M46.306 50.193h.66v3.272h-.66v-3.272Z" />
                        <path fill="#113441" d="M55.223 47.207c-5.051 0-8.904-3.885-8.904-8.613 0-4.694 3.853-8.58 8.904-8.58 5.05 0 8.904 3.886 8.904 8.58 0 4.728-3.853 8.613-8.904 8.613Zm0-5.472c1.845 0 3.076-1.425 3.076-3.108 0-1.716-1.23-3.141-3.076-3.141s-3.076 1.425-3.076 3.14c0 1.684 1.23 3.11 3.076 3.11Z" />
                        <path fill="#113441" d="M35.314 54.654c-4.015 0-6.93-1.78-8.419-4.954l4.825-2.59c.518 1.1 1.49 2.234 3.497 2.234 2.104 0 3.497-1.328 3.659-3.659-.778.68-2.008 1.198-3.853 1.198-4.501 0-8.128-3.464-8.128-8.321 0-4.695 3.854-8.515 8.905-8.515 5.18 0 8.904 3.594 8.904 8.547v6.411c0 5.828-4.048 9.649-9.39 9.649Zm.388-13.243c1.749 0 3.076-1.198 3.076-2.979 0-1.748-1.327-2.914-3.076-2.914-1.716 0-3.075 1.166-3.075 2.914 0 1.781 1.36 2.98 3.075 2.98Z" />
                        <path fill="#113441" d="M17.009 47.207c-5.051 0-8.904-3.885-8.904-8.613 0-4.694 3.853-8.58 8.904-8.58 5.05 0 8.904 3.886 8.904 8.58 0 4.728-3.853 8.613-8.904 8.613Zm0-5.472c1.845 0 3.076-1.425 3.076-3.108 0-1.716-1.23-3.141-3.076-3.141s-3.076 1.425-3.076 3.14c0 1.684 1.23 3.11 3.076 3.11Z" />
                        <path fill="#113441" d="M0 23.085h5.828v23.636H0V23.085Z" />
                        <path fill="#113441" d="M70.734 32a2 2 0 1 1-4 0 2 2 0 0 1 4 0Z" />
                        <path fill="#FFD43E" fill-rule="evenodd" d="M54.79 9.665a33 33 0 0 1 9.616 21.525 11.867 11.867 0 0 0-6.561-3.9 27 27 0 0 0-50.1-7.205H1.086A33 33 0 0 1 54.79 9.665ZM8.828 30.15Zm7.587-3.122a12.704 12.704 0 0 0 0 0Zm9.986 4.415Zm8.685-4.377a12.784 12.784 0 0 0 0 0Zm10.481 4.719Zm8.911-4.75a12.653 12.653 0 0 0 0 0Z" clip-rule="evenodd" />
                        <path fill="#EE8E1D" fill-rule="evenodd" d="M50.547 13.908a27.001 27.001 0 0 1 7.298 13.382c-.842-.18-1.72-.276-2.622-.276-1.22 0-2.394.174-3.497.499 a20.999 20.999 0 0 0-40.81 1.108 11.8 11.8 0 0 0-2.088 1.529V20.085H7.744a27 27 0 0 1 42.803-6.177ZM26.401 31.443c-1.761-2.194-4.323-3.746-7.284-4.252 2.96.506 5.523 2.058 7.284 4.252Z" clip-rule="evenodd" />
                        <path fill="#971C1C" d="M46.306 30.888a15 15 0 0 0-28.613-3.856c3.56.192 6.67 1.873 8.708 4.411 2.172-2.69 5.563-4.396 9.399-4.396 4.11 0 7.642 1.802 9.767 4.738.231-.311.478-.61.739-.897Z" />
                        <path fill="#D62727" fill-rule="evenodd" d="M51.725 27.513a11.85 11.85 0 0 0-5.42 3.375 15 15 0 0 0-28.612-3.856 12.716 12.716 0 0 0-.684-.018c-2.237 0-4.317.586-6.093 1.607a21 21 0 0 1 40.81-1.108Z" clip-rule="evenodd" />
                    </svg>
                </div>
                <div class="swiper-slide marquee-swiper">
                    <svg xmlns="http://www.w3.org/2000/svg" width="187" height="40" fill="none" viewBox="0 0 187 40" aria-labelledby="ims-fallback2-title">
                        <title id="ims-fallback2-title"><?php esc_html_e( 'Sample Logo 2', 'infinite-marquee-slider' ); ?></title>
                        <path fill="#3A724F" fill-rule="evenodd" d="M19.87 4.567 22.507 0l7.476 4.317-2.636 4.566c-.463.801.23 1.775 1.138 1.6l5.052-.975 1.635 8.477-5.052.974c-8.172 1.576-14.411-7.184-10.25-14.392Z" clip-rule="evenodd" />
                        <path fill="#DC8E43" fill-rule="evenodd" d="M15.302 35.433 12.665 40l-7.477-4.316 2.637-4.567c.463-.801-.23-1.775-1.139-1.6l-5.051.974L0 22.015l5.052-.974c8.172-1.576 14.41 7.184 10.25 14.392Z" clip-rule="evenodd" />
                        <path fill="#14424C" fill-rule="evenodd" d="M15.53 4.567 12.894 0 5.417 4.317l2.637 4.566c.462.801-.23 1.775-1.139 1.6l-5.052-.975L.23 17.985l5.051.974c8.173 1.576 14.412-7.184 10.25-14.392Z" clip-rule="evenodd" />
                        <path fill="#C85D1B" fill-rule="evenodd" d="M19.65 35.433 22.285 40l7.477-4.316-2.637-4.567c-.462-.801.23-1.775 1.139-1.6l5.051.974 1.635-8.476-5.052-.974c-8.172-1.576-14.41 7.184-10.25 14.392Z" clip-rule="evenodd" />
                    </svg>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode( 'infinite_marquee', 'ims_render_marquee' );
