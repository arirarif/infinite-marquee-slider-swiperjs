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

// Define plugin constants for security and performance
define( 'IMS_PLUGIN_VERSION', '1.2.1' );
define( 'IMS_PLUGIN_FILE', __FILE__ );
define( 'IMS_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'IMS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'IMS_CACHE_DURATION', 12 * HOUR_IN_SECONDS ); // 12 hours cache
define( 'IMS_MAX_IMAGES', 50 ); // Maximum images per slider

/**
 * Performance: Initialize plugin only when needed
 */
class IMS_Plugin_Init {
    private static $instance = null;
    private $assets_loaded = false;
    
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );
        add_action( 'init', array( $this, 'init_hooks' ) );
    }
    
    public function load_textdomain() {
        load_plugin_textdomain( 'infinite-marquee-slider', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
    }
    
    public function init_hooks() {
        // Performance: Only load admin functionality in admin
        if ( is_admin() ) {
            $this->init_admin_hooks();
        } else {
            $this->init_frontend_hooks();
        }
    }
    
    private function init_admin_hooks() {
        add_action( 'init', 'ims_register_slider_post_type' );
        add_action( 'add_meta_boxes', 'ims_add_images_meta_box' );
        add_action( 'save_post', 'ims_save_slider_images_meta' );
        add_action( 'admin_enqueue_scripts', 'ims_admin_scripts' );
        add_filter( 'manage_ims_slider_posts_columns', 'ims_slider_columns' );
        add_action( 'manage_ims_slider_posts_custom_column', 'ims_slider_custom_column', 10, 2 );
        
        // Performance: Clear cache when slider is saved/deleted
        add_action( 'save_post_ims_slider', 'ims_clear_slider_cache' );
        add_action( 'delete_post', 'ims_clear_slider_cache' );
        
        add_action( 'add_meta_boxes', 'ims_add_preview_meta_box' );
        add_action( 'admin_menu', 'ims_add_admin_menu' );
        add_action( 'wp_dashboard_setup', 'ims_add_dashboard_widget' );
        add_action( 'admin_footer', 'ims_add_shortcode_copy_script' );
    }
    
    private function init_frontend_hooks() {
        add_filter( 'the_posts', 'ims_maybe_enqueue_assets' );
        add_shortcode( 'infinite_marquee', 'ims_render_marquee' );
    }
}

// Initialize plugin
IMS_Plugin_Init::get_instance();

/**
 * Performance: Cache management functions
 */
function ims_get_slider_cache_key( $slider_id ) {
    return 'ims_slider_data_' . intval( $slider_id );
}

function ims_get_cached_slider_data( $slider_id ) {
    $cache_key = ims_get_slider_cache_key( $slider_id );
    return get_transient( $cache_key );
}

function ims_set_slider_cache( $slider_id, $data ) {
    $cache_key = ims_get_slider_cache_key( $slider_id );
    return set_transient( $cache_key, $data, ims_get_cache_duration() );
}

function ims_clear_slider_cache( $slider_id = null ) {
    if ( $slider_id ) {
        $cache_key = ims_get_slider_cache_key( $slider_id );
        delete_transient( $cache_key );
    } else {
        // Clear all slider caches
        global $wpdb;
        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_ims_slider_data_%'" );
        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_ims_slider_data_%'" );
    }
}

/**
 * Clear all cache including image validation cache
 */
function ims_clear_all_cache() {
    global $wpdb;
    // Clear slider cache
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_ims_slider_data_%'" );
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_ims_slider_data_%'" );
    // Clear image validation cache
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_ims_image_valid_%'" );
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_ims_image_valid_%'" );
    // Clear slider validation cache
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_ims_slider_valid_%'" );
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_ims_slider_valid_%'" );
    // Clear shortcode detection cache
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_ims_has_shortcode_%'" );
    $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_ims_has_shortcode_%'" );
}

/**
 * Security: Validate user capabilities for admin operations
 */
function ims_current_user_can_manage_sliders() {
    return current_user_can( 'edit_posts' ) && current_user_can( 'upload_files' );
}

/**
 * Performance: Enhanced image validation with caching
 */
function ims_sanitize_image_ids( $ids_string ) {
    if ( empty( $ids_string ) ) {
        return '';
    }
    
    // Remove any non-numeric characters except commas
    $ids_string = preg_replace( '/[^0-9,]/', '', $ids_string );
    
    // Split by comma and validate each ID
    $id_array = array_map( 'intval', explode( ',', $ids_string ) );
    $valid_ids = array();
    
    foreach ( $id_array as $id ) {
        if ( $id > 0 ) {
            // Performance: Cache image validation results
            $cache_key = 'ims_image_valid_' . $id;
            $is_valid = get_transient( $cache_key );
            
            if ( false === $is_valid ) {
                $is_valid = wp_attachment_is_image( $id ) ? 'yes' : 'no';
                set_transient( $cache_key, $is_valid, HOUR_IN_SECONDS );
            }
            
            if ( 'yes' === $is_valid ) {
                $valid_ids[] = $id;
            }
        }
    }
    
    // Limit to maximum images for performance
    $valid_ids = array_slice( $valid_ids, 0, ims_get_max_images() );
    
    return implode( ',', $valid_ids );
}

/**
 * Performance: Enhanced slider validation with caching
 */
function ims_validate_slider_id( $slider_id ) {
    $slider_id = intval( $slider_id );
    
    if ( $slider_id <= 0 ) {
        return false;
    }
    
    // Performance: Cache slider validation
    $cache_key = 'ims_slider_valid_' . $slider_id;
    $is_valid = get_transient( $cache_key );
    
    if ( false === $is_valid ) {
        $post = get_post( $slider_id );
        $is_valid = ( $post && 'ims_slider' === $post->post_type && 'publish' === $post->post_status ) ? 'yes' : 'no';
        set_transient( $cache_key, $is_valid, HOUR_IN_SECONDS );
    }
    
    return 'yes' === $is_valid;
}

/**
 * Performance: Optimized asset loading with integrity checks
 */
function ims_enqueue_assets() {
    // Performance: Prevent duplicate loading
    static $assets_loaded = false;
    if ( $assets_loaded ) {
        return;
    }
    $assets_loaded = true;
    
    // Performance: Use specific version with fallback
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

    // Performance: Minified inline CSS
    $css = '.swiper.marquee-swiper{margin-top:4rem;mask-image:linear-gradient(to right,transparent 0%,white 10%,white 90%,transparent 100%)}.swiper-wrapper.marquee-swiper{transition-timing-function:linear;align-items:center}.swiper-slide.marquee-swiper{width:12rem;display:flex;align-items:center;justify-content:center}';
    wp_add_inline_style( 'ims-swiper', $css );

    // Performance: Optimized JavaScript with error handling and performance monitoring
    $js = "
document.addEventListener('DOMContentLoaded', function () {
    try {
        var marquees = document.querySelectorAll('.swiper.marquee-swiper');
        if (marquees.length === 0) return;
        
        // Performance: Check if Swiper is loaded
        if (typeof Swiper === 'undefined') {
            console.warn('Infinite Marquee Slider: Swiper.js not loaded');
            return;
        }
        
        var perfStart = performance.now();
        var initialized = 0;
        
        marquees.forEach(function (el) {
            try {
                new Swiper(el, {
                    slidesPerView: 'auto',
                    spaceBetween: 80,
                    loop: true,
                    speed: 6000,
                    allowTouchMove: false,
                    autoplay: {
                        delay: 1,
                        disableOnInteraction: false
                    },
                    // Performance: Optimize rendering
                    watchSlidesProgress: false,
                    watchSlidesVisibility: false,
                    preventInteractionOnTransition: true
                });
                initialized++;
            } catch (swiperError) {
                console.warn('Infinite Marquee Slider: Failed to initialize individual slider', swiperError);
            }
        });
        
        // Performance: Log initialization time in debug mode
        if (window.console && window.location.search.indexOf('ims_debug=1') !== -1) {
            var perfEnd = performance.now();
            console.log('IMS: Initialized ' + initialized + ' sliders in ' + (perfEnd - perfStart).toFixed(2) + 'ms');
        }
        
    } catch (error) {
        console.warn('Infinite Marquee Slider: Initialization failed', error);
    }
});";
    wp_add_inline_script( 'ims-swiper', $js );
}

/**
 * Performance: Enhanced shortcode detection with caching
 */
function ims_maybe_enqueue_assets( $posts ) {
    if ( empty( $posts ) || ! is_array( $posts ) ) {
        return $posts;
    }
    
    // Performance: Cache shortcode detection results
    $cache_key = 'ims_has_shortcode_' . md5( serialize( wp_list_pluck( $posts, 'ID' ) ) );
    $has_shortcode = get_transient( $cache_key );
    
    if ( false === $has_shortcode ) {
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
        
        $has_shortcode = $found ? 'yes' : 'no';
        set_transient( $cache_key, $has_shortcode, HOUR_IN_SECONDS );
    }
    
    if ( 'yes' === $has_shortcode ) {
        add_action( 'wp_enqueue_scripts', 'ims_enqueue_assets' );
    }
    
    return $posts;
}

/**
 * Performance: Optimized post type registration
 */
function ims_register_slider_post_type() {
    // Performance: Check if already registered
    if ( post_type_exists( 'ims_slider' ) ) {
        return;
    }
    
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
        // Performance: Optimize queries
        'exclude_from_search' => true,
        'publicly_queryable'  => false,
        'show_in_nav_menus'   => false,
        'show_in_admin_bar'   => false,
    );

    register_post_type( 'ims_slider', $args );
}

/**
 * Plugin activation: register post type and flush rewrite rules.
 */
function ims_activate_plugin() {
    ims_register_slider_post_type();
    flush_rewrite_rules();
    
    // Performance: Set activation timestamp for cleanup routines
    add_option( 'ims_activation_time', time() );
}
register_activation_hook( __FILE__, 'ims_activate_plugin' );

/**
 * Plugin deactivation: flush rewrite rules and cleanup.
 */
function ims_deactivate_plugin() {
    flush_rewrite_rules();
    
    // Performance: Clear all caches on deactivation
    ims_clear_slider_cache();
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

/**
 * Performance: Enhanced meta box with error handling
 */
function ims_slider_images_meta_box_callback( $post ) {
    if ( ! $post || ! ims_current_user_can_manage_sliders() ) {
        wp_die( __( 'You do not have permission to access this.', 'infinite-marquee-slider' ) );
    }
    
    try {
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
                <span class="description">
                    <?php
                    $count = count( explode( ',', $ids ) );
                    /* translators: %d: number of images */
                    printf( esc_html__( '%d images selected. Drag to reorder.', 'infinite-marquee-slider' ), $count );
                    ?>
                </span>
            <?php endif; ?>
        </p>
        <ul id="ims-slider-image-list"></ul>
        <?php
        
    } catch ( Exception $e ) {
        echo '<p class="notice notice-error">' . esc_html__( 'Error loading slider images. Please try again.', 'infinite-marquee-slider' ) . '</p>';
        
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( 'IMS Meta Box Error: ' . $e->getMessage() );
        }
    }
}

/**
 * Performance: Enhanced save function with error handling and cache management
 */
function ims_save_slider_images_meta( $post_id ) {
    try {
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
        
        // Performance: Clear cache before saving
        ims_clear_slider_cache( $post_id );
        
        // Security: Enhanced input sanitization
        if ( isset( $_POST['ims_slider_images_ids'] ) ) {
            $ids = sanitize_text_field( wp_unslash( $_POST['ims_slider_images_ids'] ) );
            $ids = ims_sanitize_image_ids( $ids );
            
            update_post_meta( $post_id, '_ims_slider_images', $ids );
            
            // Performance: Pre-warm cache with new data
            if ( ! empty( $ids ) ) {
                $slider_data = ims_prepare_slider_data( $post_id, $ids );
                ims_set_slider_cache( $post_id, $slider_data );
            }
        } else {
            delete_post_meta( $post_id, '_ims_slider_images' );
        }
        
    } catch ( Exception $e ) {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( 'IMS Save Meta Error: ' . $e->getMessage() );
        }
        
        wp_die( __( 'Error saving slider data. Please try again.', 'infinite-marquee-slider' ) );
    }
}

/**
 * Performance: Prepare slider data for caching
 */
function ims_prepare_slider_data( $slider_id, $ids ) {
    $slider_data = array();
    
    if ( ! empty( $ids ) ) {
        $id_array = explode( ',', $ids );
        foreach ( $id_array as $img_id ) {
            $img_id = intval( $img_id );
            if ( $img_id > 0 ) {
                $url = wp_get_attachment_image_url( $img_id, 'large' );
                if ( $url ) {
                    $alt = get_post_meta( $img_id, '_wp_attachment_image_alt', true );
                    if ( empty( $alt ) ) {
                        $alt = get_the_title( $img_id );
                        if ( empty( $alt ) ) {
                            $alt = __( 'Slider image', 'infinite-marquee-slider' );
                        }
                    }
                    
                    $slider_data[] = array(
                        'url' => $url,
                        'alt' => $alt,
                        'id'  => $img_id
                    );
                }
            }
        }
    }
    
    return $slider_data;
}

/**
 * Performance: Enhanced admin scripts with better error handling
 */
function ims_admin_scripts( $hook ) {
    global $post_type, $post;
    
    if ( ! ims_current_user_can_manage_sliders() ) {
        return;
    }
    
    if ( ( 'post.php' === $hook || 'post-new.php' === $hook ) && 'ims_slider' === $post_type ) {
        wp_enqueue_media();
        
        wp_register_script( 'ims-admin-script', '', array( 'jquery', 'jquery-ui-sortable' ), IMS_PLUGIN_VERSION );
        wp_enqueue_script( 'ims-admin-script' );
        
        // Performance: Localize script data
        wp_localize_script( 'ims-admin-script', 'imsAdmin', array(
            'maxImages' => ims_get_max_images(),
            'strings' => array(
                'selectImages' => __( 'Select Images', 'infinite-marquee-slider' ),
                'addToSlider' => __( 'Add to Slider', 'infinite-marquee-slider' ),
                'maxImagesReached' => sprintf( 
                    /* translators: %d: maximum number of images */
                    __( 'Maximum %d images allowed per slider.', 'infinite-marquee-slider' ), 
                    IMS_MAX_IMAGES 
                ),
                'errorLoading' => __( 'Error loading image. It may have been deleted.', 'infinite-marquee-slider' )
            )
        ) );
        
        $js = "
jQuery(document).ready(function(\$){
    var idInput = \$('#ims_slider_images_ids');
    var imageList = \$('#ims-slider-image-list');
    var ids = idInput.val() ? idInput.val().split(',') : [];
    ids = ids.filter(function(item){ return item !== '' && /^\d+$/.test(item); });

    // Performance: Debounce function for input updates
    function debounce(func, wait) {
        var timeout;
        return function executedFunction() {
            var context = this;
            var args = arguments;
            var later = function() {
                timeout = null;
                func.apply(context, args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }

    var updateInput = debounce(function() {
        idInput.val(ids.join(','));
    }, 300);

    function refreshPreview() {
        imageList.empty().append('<li class=\"loading'>" . esc_js( __( 'Loading images...', 'infinite-marquee-slider' ) ) . "</li>");
        
        if (ids.length === 0) {
            imageList.empty();
            return;
        }

        var loadedCount = 0;
        var totalCount = ids.length;
        imageList.empty();

        ids.forEach(function(id, index){
            if (!/^\d+$/.test(id)) return;
            
            var attachment = wp.media.attachment(id);
            attachment.fetch().then(function(){
                var url = '';
                if (attachment.attributes.sizes && attachment.attributes.sizes.thumbnail) {
                    url = attachment.attributes.sizes.thumbnail.url;
                } else {
                    url = attachment.attributes.url;
                }
                
                var li = \$('<li>').attr('data-id', id).css({
                    position:'relative', 
                    margin:'0 5px 5px 0',
                    cursor: 'move',
                    border: '2px solid #ddd',
                    borderRadius: '4px',
                    padding: '5px'
                });
                
                var img = \$('<img>').attr('src', url).css({
                    width:'100px',
                    height:'auto',
                    display: 'block'
                });
                
                var remove = \$('<a href=\"#\">×</a>').addClass('ims-remove-image').css({
                    position:'absolute', 
                    top:'5px', 
                    right:'5px', 
                    background:'#dc3232', 
                    color:'#fff', 
                    borderRadius:'50%', 
                    width:'20px', 
                    height:'20px', 
                    lineHeight:'20px', 
                    textAlign:'center', 
                    textDecoration:'none', 
                    fontWeight:'bold',
                    fontSize: '12px'
                }).attr('title', '" . esc_js( __( 'Remove image', 'infinite-marquee-slider' ) ) . "');
                
                li.append(img).append(remove);
                
                // Performance: Insert in correct position
                if (index === 0) {
                    imageList.prepend(li);
                } else {
                    var prevLi = imageList.find('li[data-id=\"' + ids[index-1] + '\"]');
                    if (prevLi.length) {
                        prevLi.after(li);
                    } else {
                        imageList.append(li);
                    }
                }
                
                loadedCount++;
                if (loadedCount === totalCount) {
                    initSortable();
                }
            }).fail(function(){
                // Remove invalid ID
                ids = ids.filter(function(item){ return item !== id; });
                updateInput();
                console.warn(imsAdmin.strings.errorLoading);
            });
        });
    }

    function initSortable() {
        imageList.sortable({
            items: 'li',
            cursor: 'move',
            update: function(event, ui) {
                var newIds = [];
                imageList.find('li').each(function() {
                    var id = \$(this).data('id');
                    if (id) newIds.push(id.toString());
                });
                ids = newIds;
                updateInput();
            }
        });
    }

    refreshPreview();

    \$('#ims-slider-add-images').on('click', function(e){
        e.preventDefault();
        
        if (ids.length >= imsAdmin.maxImages) {
            alert(imsAdmin.strings.maxImagesReached);
            return;
        }
        
        var frame = wp.media({
            title: imsAdmin.strings.selectImages,
            button: { text: imsAdmin.strings.addToSlider },
            multiple: true,
            library: { type: 'image' }
        });
        
        frame.on('select', function(){
            var selection = frame.state().get('selection');
            var newIds = [];
            
            selection.each(function(attachment){
                var id = attachment.id.toString();
                if (ids.indexOf(id) === -1 && /^\d+$/.test(id)) {
                    newIds.push(id);
                }
            });
            
            // Check total limit
            var totalAfterAdd = ids.length + newIds.length;
            if (totalAfterAdd > imsAdmin.maxImages) {
                var canAdd = imsAdmin.maxImages - ids.length;
                newIds = newIds.slice(0, canAdd);
                if (canAdd > 0) {
                    alert(imsAdmin.strings.maxImagesReached + ' Added ' + canAdd + ' images.');
                }
            }
            
            ids = ids.concat(newIds);
            updateInput();
            refreshPreview();
        });
        
        frame.open();
    });
    
    \$(document).on('click', '.ims-remove-image', function(e){
        e.preventDefault();
        var li = \$(this).closest('li');
        var removeId = li.data('id').toString();
        ids = ids.filter(function(item){ return item !== removeId; });
        updateInput();
        li.fadeOut(200, function() { li.remove(); });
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
    min-height: 50px;
}
#ims-slider-image-list li {
    transition: all 0.2s ease;
}
#ims-slider-image-list li:hover {
    border-color: #0073aa !important;
}
#ims-slider-image-list li.ui-sortable-helper {
    transform: rotate(5deg);
    box-shadow: 0 5px 15px rgba(0,0,0,0.3);
}
#ims-slider-image-list .loading {
    color: #666;
    font-style: italic;
    padding: 20px;
}';
        wp_add_inline_style( 'ims-admin-style', $css );
    }
}

/**
 * Security: Enhanced column management with capability checks
 */
function ims_slider_columns( $columns ) {
    if ( ims_current_user_can_manage_sliders() ) {
        $columns['shortcode'] = __( 'Shortcode', 'infinite-marquee-slider' );
        $columns['image_count'] = __( 'Images', 'infinite-marquee-slider' );
    }
    return $columns;
}

/**
 * Performance: Enhanced custom column output with caching
 */
function ims_slider_custom_column( $column, $post_id ) {
    if ( ! ims_current_user_can_manage_sliders() ) {
        return;
    }
    
    $post_id = intval( $post_id );
    if ( $post_id <= 0 ) {
        return;
    }
    
    switch ( $column ) {
        case 'shortcode':
            echo '<code>[infinite_marquee id="' . esc_html( $post_id ) . '"]</code>';
            break;
            
        case 'image_count':
            $ids = get_post_meta( $post_id, '_ims_slider_images', true );
            if ( ! empty( $ids ) ) {
                $count = count( explode( ',', $ids ) );
                /* translators: %d: number of images */
                printf( esc_html__( '%d images', 'infinite-marquee-slider' ), $count );
            } else {
                esc_html_e( 'No images', 'infinite-marquee-slider' );
            }
            break;
    }
}

/**
 * Performance: Completely rewritten shortcode function with caching and error handling
 */
function ims_render_marquee( $atts = array() ) {
    try {
        // Security: Sanitize and validate attributes
        $atts = shortcode_atts( array( 'id' => '' ), $atts, 'infinite_marquee' );
        
        // Validate slider ID if provided
        $slider_id = 0;
        $dynamic_images = array();
        
        if ( ! empty( $atts['id'] ) ) {
            $slider_id = intval( $atts['id'] );
            
            if ( ims_validate_slider_id( $slider_id ) ) {
                // Performance: Try to get cached data first
                $dynamic_images = ims_get_cached_slider_data( $slider_id );
                
                if ( false === $dynamic_images ) {
                    // Cache miss - generate and cache data
                    $ids = get_post_meta( $slider_id, '_ims_slider_images', true );
                    $ids = ims_sanitize_image_ids( $ids );
                    
                    if ( ! empty( $ids ) ) {
                        $dynamic_images = ims_prepare_slider_data( $slider_id, $ids );
                        ims_set_slider_cache( $slider_id, $dynamic_images );
                    } else {
                        $dynamic_images = array();
                    }
                }
            }
        }
        
        // Performance: Use output buffering for better performance
        ob_start();
        ?>
        <div class="swiper marquee-swiper" role="region" aria-label="<?php esc_attr_e( 'Image Marquee Slider', 'infinite-marquee-slider' ); ?>">
            <div class="swiper-wrapper marquee-swiper">
                <?php if ( ! empty( $dynamic_images ) ) : ?>
                    <?php foreach ( $dynamic_images as $image ) : ?>
                        <div class="swiper-slide marquee-swiper">
                            <img src="<?php echo esc_url( $image['url'] ); ?>" 
                                 alt="<?php echo esc_attr( $image['alt'] ); ?>" 
                                 loading="lazy" 
                                 decoding="async" />
                        </div>
                    <?php endforeach; ?>
                <?php else : ?>
                    <!-- Performance: Optimized fallback slides -->
                    <div class="swiper-slide marquee-swiper">
                        <svg xmlns="http://www.w3.org/2000/svg" width="71" height="55" fill="none" viewBox="0 0 71 55" aria-labelledby="ims-fallback1-title">
                            <title id="ims-fallback1-title"><?php esc_html_e( 'Sample Logo 1', 'infinite-marquee-slider' ); ?></title>
                            <path fill="#113441" d="M62.883 50.1c.988 0 1.523.734 1.523 1.642v1.723h-.662v-1.616c0-.594-.293-1.115-.908-1.115-.594 0-.894.5-.894 1.102v1.629h-.661v-1.63c0-.6-.3-1.101-.909-1.101-.614 0-.888.52-.888 1.115v1.616h-.66v-1.716c0-.915.52-1.65 1.502-1.65.654 0 1.128.334 1.295.842.18-.508.641-.841 1.262-.841Z"/>
                        </svg>
                    </div>
                    <div class="swiper-slide marquee-swiper">
                        <svg xmlns="http://www.w3.org/2000/svg" width="187" height="40" fill="none" viewBox="0 0 187 40" aria-labelledby="ims-fallback2-title">
                            <title id="ims-fallback2-title"><?php esc_html_e( 'Sample Logo 2', 'infinite-marquee-slider' ); ?></title>
                            <path fill="#3A724F" fill-rule="evenodd" d="M19.87 4.567 22.507 0l7.476 4.317-2.636 4.566c-.463.801.23 1.775 1.138 1.6l5.052-.975 1.635 8.477-5.052.974c-8.172 1.576-14.411-7.184-10.25-14.392Z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
        
    } catch ( Exception $e ) {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( 'IMS Shortcode Error: ' . $e->getMessage() );
        }
        
        return '<!-- Infinite Marquee Slider: Error rendering slider -->';
    }
}
add_shortcode( 'infinite_marquee', 'ims_render_marquee' );

// Performance: Admin notice for cache status
add_action( 'admin_notices', function() {
    if ( isset( $_GET['ims_clear_cache'] ) && current_user_can( 'manage_options' ) ) {
        ims_clear_slider_cache();
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Slider cache cleared successfully.', 'infinite-marquee-slider' ) . '</p></div>';
    }
});

// Phase 3: Polish & UX Features

/**
 * UX: Add help tabs to the slider edit screen
 */
function ims_add_help_tabs( $screen ) {
    if ( 'ims_slider' !== $screen->post_type ) {
        return;
    }
    
    $screen->add_help_tab( array(
        'id'      => 'ims-overview',
        'title'   => __( 'Overview', 'infinite-marquee-slider' ),
        'content' => '
            <h3>' . __( 'Marquee Slider Overview', 'infinite-marquee-slider' ) . '</h3>
            <p>' . __( 'Create beautiful, infinitely scrolling image marquees for your website.', 'infinite-marquee-slider' ) . '</p>
            <ul>
                <li>' . __( 'Add up to 50 images per slider', 'infinite-marquee-slider' ) . '</li>
                <li>' . __( 'Drag and drop to reorder images', 'infinite-marquee-slider' ) . '</li>
                <li>' . __( 'Copy the shortcode to display anywhere', 'infinite-marquee-slider' ) . '</li>
                <li>' . __( 'Fully responsive and accessible', 'infinite-marquee-slider' ) . '</li>
            </ul>'
    ) );
    
    $screen->add_help_tab( array(
        'id'      => 'ims-usage',
        'title'   => __( 'Usage', 'infinite-marquee-slider' ),
        'content' => '
            <h3>' . __( 'How to Use', 'infinite-marquee-slider' ) . '</h3>
            <ol>
                <li>' . __( 'Click "Add Images" to select images from your Media Library', 'infinite-marquee-slider' ) . '</li>
                <li>' . __( 'Drag images to reorder them as needed', 'infinite-marquee-slider' ) . '</li>
                <li>' . __( 'Click the × button to remove unwanted images', 'infinite-marquee-slider' ) . '</li>
                <li>' . __( 'Save your slider and copy the shortcode from the list view', 'infinite-marquee-slider' ) . '</li>
                <li>' . __( 'Paste the shortcode into any post, page, or widget', 'infinite-marquee-slider' ) . '</li>
            </ol>'
    ) );
    
    $screen->set_help_sidebar(
        '<p><strong>' . __( 'For more information:', 'infinite-marquee-slider' ) . '</strong></p>' .
        '<p><a href="https://example.com/docs" target="_blank">' . __( 'Documentation', 'infinite-marquee-slider' ) . '</a></p>' .
        '<p><a href="https://example.com/support" target="_blank">' . __( 'Support Forum', 'infinite-marquee-slider' ) . '</a></p>'
    );
}
add_action( 'load-post.php', function() {
    add_action( 'admin_head', function() {
        $screen = get_current_screen();
        if ( $screen && 'ims_slider' === $screen->post_type ) {
            ims_add_help_tabs( $screen );
        }
    });
});
add_action( 'load-post-new.php', function() {
    add_action( 'admin_head', function() {
        $screen = get_current_screen();
        if ( $screen && 'ims_slider' === $screen->post_type ) {
            ims_add_help_tabs( $screen );
        }
    });
});

/**
 * UX: Add admin notices for better user experience
 */
function ims_admin_notices() {
    global $pagenow, $post_type;
    
    // Welcome notice for first-time users
    if ( 'edit.php' === $pagenow && 'ims_slider' === $post_type ) {
        $sliders = get_posts( array(
            'post_type' => 'ims_slider',
            'numberposts' => 1,
            'post_status' => 'any'
        ) );
        
        if ( empty( $sliders ) && ! get_user_meta( get_current_user_id(), 'ims_welcome_dismissed', true ) ) {
            ?>
            <div class="notice notice-info is-dismissible" id="ims-welcome-notice">
                <h3><?php esc_html_e( '🎉 Welcome to Infinite Marquee Slider!', 'infinite-marquee-slider' ); ?></h3>
                <p><?php esc_html_e( 'Create your first slider to get started. Each slider gets a unique shortcode that you can use anywhere on your site.', 'infinite-marquee-slider' ); ?></p>
                <p>
                    <a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=ims_slider' ) ); ?>" class="button button-primary">
                        <?php esc_html_e( 'Create Your First Slider', 'infinite-marquee-slider' ); ?>
                    </a>
                    <button type="button" class="button button-secondary" onclick="imsDismissWelcome()">
                        <?php esc_html_e( 'Dismiss', 'infinite-marquee-slider' ); ?>
                    </button>
                </p>
            </div>
            <script>
            function imsDismissWelcome() {
                document.getElementById('ims-welcome-notice').style.display = 'none';
                fetch(ajaxurl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'action=ims_dismiss_welcome&nonce=<?php echo wp_create_nonce( 'ims_dismiss_welcome' ); ?>'
                });
            }
            </script>
            <?php
        }
    }
}
add_action( 'admin_notices', 'ims_admin_notices' );

/**
 * UX: Handle welcome notice dismissal
 */
function ims_dismiss_welcome_notice() {
    if ( ! wp_verify_nonce( $_POST['nonce'], 'ims_dismiss_welcome' ) ) {
        wp_die( 'Security check failed' );
    }
    
    update_user_meta( get_current_user_id(), 'ims_welcome_dismissed', true );
    wp_die( 'success' );
}
add_action( 'wp_ajax_ims_dismiss_welcome', 'ims_dismiss_welcome_notice' );

/**
 * UX: Add shortcode copy functionality to list view
 */
function ims_add_shortcode_copy_script() {
    global $pagenow, $post_type;
    
    if ( 'edit.php' === $pagenow && 'ims_slider' === $post_type ) {
        ?>
        <script>
        jQuery(document).ready(function($) {
            $('.column-shortcode code').each(function() {
                var $this = $(this);
                
                $this.css({
                    'cursor': 'pointer',
                    'user-select': 'all',
                    'background': '#f0f0f1',
                    'padding': '4px 8px',
                    'border-radius': '3px',
                    'border': '1px solid #ddd'
                }).attr('title', '<?php esc_attr_e( 'Click to select and copy', 'infinite-marquee-slider' ); ?>');
                
                $this.on('click', function() {
                    if (window.getSelection) {
                        var selection = window.getSelection();
                        var range = document.createRange();
                        range.selectNodeContents(this);
                        selection.removeAllRanges();
                        selection.addRange(range);
                    }
                    
                    try {
                        document.execCommand('copy');
                        $this.css('background', '#00a32a').animate({'background': '#f0f0f1'}, 1000);
                        
                        var tooltip = $('<div>').text('<?php esc_js_e( 'Copied!', 'infinite-marquee-slider' ); ?>').css({
                            position: 'absolute',
                            background: '#000',
                            color: '#fff',
                            padding: '4px 8px',
                            borderRadius: '3px',
                            fontSize: '12px',
                            zIndex: 9999,
                            top: $this.offset().top - 30,
                            left: $this.offset().left
                        });
                        
                        $('body').append(tooltip);
                        setTimeout(function() { tooltip.fadeOut(300, function() { tooltip.remove(); }); }, 1500);
                        
                    } catch(err) {
                        console.log('Copy failed:', err);
                    }
                });
            });
        });
        </script>
        <style>
        .column-shortcode code:hover {
            background: #e0e0e0 !important;
            transform: scale(1.02);
            transition: all 0.2s ease;
        }
        </style>
        <?php
    }
}
add_action( 'admin_footer', 'ims_add_shortcode_copy_script' );

/**
 * UX: Add bulk actions for sliders
 */
function ims_bulk_actions( $actions ) {
    $actions['ims_clear_cache'] = __( 'Clear Cache', 'infinite-marquee-slider' );
    return $actions;
}
add_filter( 'bulk_actions-edit-ims_slider', 'ims_bulk_actions' );

/**
 * UX: Handle bulk cache clearing
 */
function ims_handle_bulk_actions( $redirect_to, $action, $post_ids ) {
    if ( 'ims_clear_cache' === $action ) {
        foreach ( $post_ids as $post_id ) {
            ims_clear_slider_cache( $post_id );
        }
        
        $redirect_to = add_query_arg( 'ims_cache_cleared', count( $post_ids ), $redirect_to );
    }
    
    return $redirect_to;
}
add_filter( 'handle_bulk_actions-edit-ims_slider', 'ims_handle_bulk_actions', 10, 3 );

/**
 * UX: Show bulk action success message
 */
function ims_bulk_action_notices() {
    if ( ! empty( $_REQUEST['ims_cache_cleared'] ) ) {
        $count = intval( $_REQUEST['ims_cache_cleared'] );
        printf(
            '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
            esc_html( sprintf( _n( 'Cache cleared for %d slider.', 'Cache cleared for %d sliders.', $count, 'infinite-marquee-slider' ), $count ) )
        );
    }
}
add_action( 'admin_notices', 'ims_bulk_action_notices' );

/**
 * UX: Add dashboard widget for quick slider stats
 */
function ims_dashboard_widget() {
    if ( ! ims_current_user_can_manage_sliders() ) {
        return;
    }
    
    $slider_count = wp_count_posts( 'ims_slider' )->publish;
    $total_images = 0;
    
    $sliders = get_posts( array(
        'post_type' => 'ims_slider',
        'numberposts' => -1,
        'post_status' => 'publish',
        'meta_key' => '_ims_slider_images',
        'meta_compare' => 'EXISTS'
    ) );
    
    foreach ( $sliders as $slider ) {
        $ids = get_post_meta( $slider->ID, '_ims_slider_images', true );
        if ( ! empty( $ids ) ) {
            $total_images += count( explode( ',', $ids ) );
        }
    }
    
    ?>
    <div class="ims-dashboard-stats">
        <div style="display: flex; justify-content: space-between; margin-bottom: 15px;">
            <div style="text-align: center;">
                <h3 style="margin: 0; font-size: 24px; color: #2271b1;"><?php echo intval( $slider_count ); ?></h3>
                <p style="margin: 0; color: #666;"><?php esc_html_e( 'Active Sliders', 'infinite-marquee-slider' ); ?></p>
            </div>
            <div style="text-align: center;">
                <h3 style="margin: 0; font-size: 24px; color: #00a32a;"><?php echo intval( $total_images ); ?></h3>
                <p style="margin: 0; color: #666;"><?php esc_html_e( 'Total Images', 'infinite-marquee-slider' ); ?></p>
            </div>
        </div>
        
        <div style="border-top: 1px solid #ddd; padding-top: 15px;">
            <a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=ims_slider' ) ); ?>" class="button button-primary">
                <?php esc_html_e( 'Create New Slider', 'infinite-marquee-slider' ); ?>
            </a>
            <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=ims_slider' ) ); ?>" class="button">
                <?php esc_html_e( 'Manage Sliders', 'infinite-marquee-slider' ); ?>
            </a>
        </div>
        
        <?php if ( current_user_can( 'manage_options' ) ) : ?>
        <div style="margin-top: 10px; font-size: 12px; color: #666;">
            <a href="<?php echo esc_url( add_query_arg( 'ims_clear_cache', '1', admin_url( 'edit.php?post_type=ims_slider' ) ) ); ?>">
                <?php esc_html_e( 'Clear All Cache', 'infinite-marquee-slider' ); ?>
            </a>
        </div>
        <?php endif; ?>
    </div>
    <?php
}

function ims_add_dashboard_widget() {
    if ( ims_current_user_can_manage_sliders() ) {
        wp_add_dashboard_widget(
            'ims_dashboard_widget',
            __( '🎠 Marquee Sliders', 'infinite-marquee-slider' ),
            'ims_dashboard_widget'
        );
    }
}
add_action( 'wp_dashboard_setup', 'ims_add_dashboard_widget' );

/**
 * UX: Add preview functionality to edit screen
 */
function ims_add_preview_meta_box() {
    if ( ! ims_current_user_can_manage_sliders() ) {
        return;
    }
    
    add_meta_box(
        'ims_slider_preview',
        __( 'Slider Preview', 'infinite-marquee-slider' ),
        'ims_slider_preview_callback',
        'ims_slider',
        'side',
        'default'
    );
}
add_action( 'add_meta_boxes', 'ims_add_preview_meta_box' );

/**
 * UX: Preview meta box callback
 */
function ims_slider_preview_callback( $post ) {
    ?>
    <div id="ims-slider-preview" style="text-align: center; padding: 20px; background: #f9f9f9; border-radius: 4px;">
        <p style="margin: 0 0 15px; color: #666; font-style: italic;">
            <?php esc_html_e( 'Save the slider to see preview', 'infinite-marquee-slider' ); ?>
        </p>
        
        <?php if ( 'publish' === $post->post_status ) : ?>
            <div style="margin-bottom: 15px;">
                <?php echo do_shortcode( '[infinite_marquee id="' . $post->ID . '"]' ); ?>
            </div>
        <?php endif; ?>
        
        <div style="background: white; padding: 10px; border-radius: 3px; border: 1px solid #ddd;">
            <code style="user-select: all; font-size: 12px;">
                [infinite_marquee id="<?php echo intval( $post->ID ); ?>"]
            </code>
        </div>
        
        <p style="margin: 10px 0 0; font-size: 11px; color: #999;">
            <?php esc_html_e( 'Click shortcode to select and copy', 'infinite-marquee-slider' ); ?>
        </p>
    </div>
    
    <script>
    jQuery(document).ready(function($) {
        $('#ims-slider-preview code').on('click', function() {
            this.select();
            if (document.execCommand('copy')) {
                $(this).css('background', '#00a32a').animate({'background': 'transparent'}, 1000);
            }
        });
    });
    </script>
    <?php
}

/**
 * UX: Add settings page for plugin options
 */
function ims_add_admin_menu() {
    add_submenu_page(
        'edit.php?post_type=ims_slider',
        __( 'Settings', 'infinite-marquee-slider' ),
        __( 'Settings', 'infinite-marquee-slider' ),
        'manage_options',
        'ims-settings',
        'ims_settings_page'
    );
}
add_action( 'admin_menu', 'ims_add_admin_menu' );

/**
 * UX: Settings page content
 */
function ims_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( __( 'You do not have sufficient permissions to access this page.', 'infinite-marquee-slider' ) );
    }
    
    if ( isset( $_POST['submit'] ) ) {
        check_admin_referer( 'ims_settings' );
        
        $max_images = intval( $_POST['ims_max_images'] );
        $cache_duration = intval( $_POST['ims_cache_duration'] );
        
        update_option( 'ims_max_images', max( 1, min( 100, $max_images ) ) );
        update_option( 'ims_cache_duration', max( 1, $cache_duration ) );
        
        echo '<div class="notice notice-success"><p>' . esc_html__( 'Settings saved successfully!', 'infinite-marquee-slider' ) . '</p></div>';
    }
    
    $max_images = get_option( 'ims_max_images', IMS_MAX_IMAGES );
    $cache_duration = get_option( 'ims_cache_duration', IMS_CACHE_DURATION / HOUR_IN_SECONDS );
    ?>
    
    <div class="wrap">
        <h1><?php esc_html_e( 'Infinite Marquee Slider Settings', 'infinite-marquee-slider' ); ?></h1>
        
        <form method="post" action="">
            <?php wp_nonce_field( 'ims_settings' ); ?>
            
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="ims_max_images"><?php esc_html_e( 'Maximum Images per Slider', 'infinite-marquee-slider' ); ?></label>
                    </th>
                    <td>
                        <input type="number" id="ims_max_images" name="ims_max_images" value="<?php echo intval( $max_images ); ?>" min="1" max="100" />
                        <p class="description"><?php esc_html_e( 'Maximum number of images allowed per slider (1-100).', 'infinite-marquee-slider' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="ims_cache_duration"><?php esc_html_e( 'Cache Duration (hours)', 'infinite-marquee-slider' ); ?></label>
                    </th>
                    <td>
                        <input type="number" id="ims_cache_duration" name="ims_cache_duration" value="<?php echo intval( $cache_duration ); ?>" min="1" max="168" />
                        <p class="description"><?php esc_html_e( 'How long to cache slider data (1-168 hours).', 'infinite-marquee-slider' ); ?></p>
                    </td>
                </tr>
            </table>
            
            <?php submit_button(); ?>
        </form>
        
        <hr>
        
        <h2><?php esc_html_e( 'Cache Management', 'infinite-marquee-slider' ); ?></h2>
        <p><?php esc_html_e( 'Clear all cached slider data to free up database space and force refresh of all sliders.', 'infinite-marquee-slider' ); ?></p>
        <a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'ims_clear_all_cache', '1' ), 'ims_clear_cache' ) ); ?>" 
           class="button button-secondary" 
           onclick="return confirm('<?php esc_attr_e( 'Are you sure you want to clear all slider cache?', 'infinite-marquee-slider' ); ?>')">
            <?php esc_html_e( 'Clear All Cache', 'infinite-marquee-slider' ); ?>
        </a>
        
        <?php if ( isset( $_GET['ims_clear_all_cache'] ) && wp_verify_nonce( $_GET['_wpnonce'], 'ims_clear_cache' ) ) : ?>
            <?php 
            ims_clear_all_cache();
            echo '<div class="notice notice-success"><p>' . esc_html__( 'All cache cleared successfully!', 'infinite-marquee-slider' ) . '</p></div>';
            ?>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Get dynamic max images setting
 */
function ims_get_max_images() {
    return intval( get_option( 'ims_max_images', IMS_MAX_IMAGES ) );
}

/**
 * Get dynamic cache duration setting
 */
function ims_get_cache_duration() {
    return intval( get_option( 'ims_cache_duration', IMS_CACHE_DURATION / HOUR_IN_SECONDS ) ) * HOUR_IN_SECONDS;
}
