<?php
/**
 * Plugin Name:       Infinite Marquee Slider Extended
 * Plugin URI:        https://example.com/
 * Description:       Provides a shortcode for displaying an infinitely scrolling marquee built with Swiper.js.  In addition to the
 *                    original static marquee, this extended version introduces a custom post type for creating your own slider groups.
 *                    Each slider can be populated with any number of images selected from the Media Library and a unique
 *                    shortcode is shown in the admin list.  Paste the shortcode into any post or page to render that specific
 *                    slider.  If no images are configured, the shortcode falls back to a set of sample SVG logos.
 * Version:           1.1.0
 * Author:            Your Name
 * License:           GPL2
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       infinite-marquee-slider
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Enqueue Swiper assets and inline styles/scripts on the front‑end.
 *
 * Loads Swiper's CSS and JS from a CDN.  Adds custom CSS to create
 * a fade mask at the edges and aligns the slides.  Adds JavaScript
 * to initialise Swiper with settings appropriate for an infinite
 * marquee.  Assets are only enqueued on the front‑end.
 */
function ims_enqueue_assets() {
    // Swiper CSS and JavaScript from CDN.
    wp_enqueue_style( 'ims-swiper', 'https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css', array(), null );
    wp_enqueue_script( 'ims-swiper', 'https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js', array(), null, true );

    // Custom CSS for the marquee appearance.
    $css = <<<CSS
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
}
CSS;
    wp_add_inline_style( 'ims-swiper', $css );

    // JavaScript to initialise Swiper on marquees after the DOM loads.
    $js = <<<JS
document.addEventListener('DOMContentLoaded', function () {
    var marquees = document.querySelectorAll('.swiper.marquee-swiper');
    marquees.forEach(function (el) {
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
    });
});
JS;
    wp_add_inline_script( 'ims-swiper', $js );
}
add_action( 'wp_enqueue_scripts', 'ims_enqueue_assets' );

/**
 * Register the custom post type used to create individual marquee sliders.
 *
 * The post type is non‑public (not visible on the front‑end) but exposes
 * an admin UI so sliders can be created.  Only the post title is
 * supported, as images are added via a meta box.  No archive or
 * permalink is generated.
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
    );

    register_post_type( 'ims_slider', $args );
}
add_action( 'init', 'ims_register_slider_post_type' );

/**
 * Add the images meta box to the Marquee Slider post type edit screen.
 */
function ims_add_images_meta_box() {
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
 * Displays a button to launch the media library and a list of
 * thumbnail previews for the currently selected images.  A hidden
 * input stores the comma‑separated list of image IDs.  The JavaScript
 * responsible for interaction is enqueued separately.
 *
 * @param WP_Post $post Current post object.
 */
function ims_slider_images_meta_box_callback( $post ) {
    // Retrieve existing image IDs.
    $ids = get_post_meta( $post->ID, '_ims_slider_images', true );
    ?>
    <p>
        <input type="hidden" id="ims_slider_images_ids" name="ims_slider_images_ids" value="<?php echo esc_attr( $ids ); ?>" />
        <button type="button" class="button" id="ims-slider-add-images">
            <?php esc_html_e( 'Add Images', 'infinite-marquee-slider' ); ?>
        </button>
    </p>
    <ul id="ims-slider-image-list"></ul>
    <?php
}

/**
 * Save the selected image IDs when the slider is saved.
 *
 * @param int $post_id The ID of the post being saved.
 */
function ims_save_slider_images_meta( $post_id ) {
    // Do nothing during autosave or if the post type does not match.
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }
    if ( isset( $_POST['post_type'] ) && 'ims_slider' !== $_POST['post_type'] ) {
        return;
    }
    // Check user capabilities.
    if ( ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }
    // Save the list of IDs.
    if ( isset( $_POST['ims_slider_images_ids'] ) ) {
        $ids = sanitize_text_field( wp_unslash( $_POST['ims_slider_images_ids'] ) );
        update_post_meta( $post_id, '_ims_slider_images', $ids );
    }
}
add_action( 'save_post', 'ims_save_slider_images_meta' );

/**
 * Enqueue media uploader and custom admin script/style on slider edit screens.
 *
 * The inline JavaScript uses the WordPress media API to allow selecting
 * multiple images.  Selected images are shown as thumbnails with a remove
 * link and stored as a comma‑separated string of IDs.  CSS is added to
 * style the thumbnail list.
 *
 * @param string $hook The current admin page hook.
 */
function ims_admin_scripts( $hook ) {
    global $post_type;
    if ( ( 'post.php' === $hook || 'post-new.php' === $hook ) && 'ims_slider' === $post_type ) {
        // Enqueue the media uploader.
        wp_enqueue_media();
        // Register a dummy script handle so we can attach inline JS.
        wp_register_script( 'ims-admin-script', '' );
        wp_enqueue_script( 'ims-admin-script' );
        $js = <<<'JS'
jQuery(document).ready(function($){
    var idInput = $('#ims_slider_images_ids');
    // Parse existing IDs into an array.
    var ids = idInput.val() ? idInput.val().split(',') : [];
    ids = ids.filter(function(item){ return item !== ''; });

    function refreshPreview() {
        var list = $('#ims-slider-image-list');
        list.empty();
        if (ids.length) {
            ids.forEach(function(id){
                var attachment = wp.media.attachment(id);
                attachment.fetch().then(function(){
                    var url = '';
                    if (attachment.attributes.sizes && attachment.attributes.sizes.thumbnail) {
                        url = attachment.attributes.sizes.thumbnail.url;
                    } else {
                        url = attachment.attributes.url;
                    }
                    var li = $('<li>').attr('data-id', id).css({position:'relative', margin:'0 5px 5px 0'});
                    var img = $('<img>').attr('src', url).css({width:'100px',height:'auto'});
                    var remove = $('<a href="#">×</a>').addClass('ims-remove-image').css({
                        position:'absolute', top:'0', right:'0', background:'#dc3232', color:'#fff', borderRadius:'50%', width:'20px', height:'20px', lineHeight:'20px', textAlign:'center', textDecoration:'none', fontWeight:'bold'
                    });
                    li.append(img).append(remove);
                    list.append(li);
                });
            });
        }
    }
    refreshPreview();

    $('#ims-slider-add-images').on('click', function(e){
        e.preventDefault();
        var frame = wp.media({
            title: 'Select Images',
            button: { text: 'Add to Slider' },
            multiple: true
        });
        frame.on('select', function(){
            var selection = frame.state().get('selection');
            selection.each(function(attachment){
                var id = attachment.id.toString();
                if (ids.indexOf(id) === -1) {
                    ids.push(id);
                }
            });
            idInput.val(ids.join(','));
            refreshPreview();
        });
        frame.open();
    });
    $(document).on('click', '.ims-remove-image', function(e){
        e.preventDefault();
        var li = $(this).closest('li');
        var removeId = li.data('id').toString();
        ids = ids.filter(function(item){ return item !== removeId; });
        idInput.val(ids.join(','));
        li.remove();
    });
});
JS;
        wp_add_inline_script( 'ims-admin-script', $js );
        // Register and enqueue a style handle to attach inline CSS.
        wp_register_style( 'ims-admin-style', '' );
        wp_enqueue_style( 'ims-admin-style' );
        $css = <<<'CSS'
#ims-slider-image-list {
    list-style: none;
    margin: 10px 0 0;
    padding: 0;
    display: flex;
    flex-wrap: wrap;
}
#ims-slider-image-list li img {
    display: block;
}
CSS;
        wp_add_inline_style( 'ims-admin-style', $css );
    }
}
add_action( 'admin_enqueue_scripts', 'ims_admin_scripts' );

/**
 * Add a "Shortcode" column to the sliders list table.
 *
 * Displays the shortcode for each slider so the user can easily copy it.
 *
 * @param array $columns Existing column definitions.
 * @return array Modified column definitions.
 */
function ims_slider_columns( $columns ) {
    $columns['shortcode'] = __( 'Shortcode', 'infinite-marquee-slider' );
    return $columns;
}
add_filter( 'manage_ims_slider_posts_columns', 'ims_slider_columns' );

/**
 * Output the content of custom columns on the sliders list table.
 *
 * @param string $column  Column ID.
 * @param int    $post_id Post ID.
 */
function ims_slider_custom_column( $column, $post_id ) {
    if ( 'shortcode' === $column ) {
        echo '<code>[infinite_marquee id="' . esc_html( $post_id ) . '"]</code>';
    }
}
add_action( 'manage_ims_slider_posts_custom_column', 'ims_slider_custom_column', 10, 2 );

/**
 * Render the marquee slider on the front‑end.
 *
 * Accepts an optional `id` attribute referring to a Marquee Slider
 * post.  If valid and the slider has images assigned, those images
 * are output as slides.  Otherwise a set of default SVG logos is
 * rendered instead.  The markup matches the structure required by
 * Swiper, with custom classes applied so the CSS and JavaScript
 * enqueueing functions can target it correctly.
 *
 * @param array $atts Shortcode attributes.
 * @return string HTML for the marquee slider.
 */
function ims_render_marquee( $atts = array() ) {
    $atts = shortcode_atts( array( 'id' => '' ), $atts, 'infinite_marquee' );
    ob_start();
    ?>
    <div class="swiper marquee-swiper">
        <div class="swiper-wrapper marquee-swiper">
            <?php
            $added_dynamic = false;
            // Attempt to load images from a custom slider if an ID is provided.
            if ( ! empty( $atts['id'] ) ) {
                $slider_id = intval( $atts['id'] );
                if ( 'ims_slider' === get_post_type( $slider_id ) ) {
                    $ids = get_post_meta( $slider_id, '_ims_slider_images', true );
                    if ( ! empty( $ids ) ) {
                        $id_array = array_filter( array_map( 'trim', explode( ',', $ids ) ) );
                        foreach ( $id_array as $img_id ) {
                            $url = wp_get_attachment_image_url( $img_id, 'full' );
                            if ( ! $url ) {
                                continue;
                            }
                            $alt = get_post_meta( $img_id, '_wp_attachment_image_alt', true );
                            $added_dynamic = true;
                            ?>
                            <div class="swiper-slide marquee-swiper">
                                <img src="<?php echo esc_url( $url ); ?>" alt="<?php echo esc_attr( $alt ); ?>" />
                            </div>
                            <?php
                        }
                    }
                }
            }
            // Fallback sample slides if no dynamic content was added.
            if ( ! $added_dynamic ) :
                ?>
                <div class="swiper-slide marquee-swiper">
                    <svg xmlns="http://www.w3.org/2000/svg" width="71" height="55" fill="none" viewBox="0 0 71 55">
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
                    <svg xmlns="http://www.w3.org/2000/svg" width="187" height="40" fill="none" viewBox="0 0 187 40">
                        <path fill="#3A724F" fill-rule="evenodd" d="M19.87 4.567 22.507 0l7.476 4.317-2.636 4.566c-.463.801.23 1.775 1.138 1.6l5.052-.975 1.635 8.477-5.052.974c-8.172 1.576-14.411-7.184-10.25-14.392Z" clip-rule="evenodd" />
                        <path fill="#DC8E43" fill-rule="evenodd" d="M15.302 35.433 12.665 40l-7.477-4.316 2.637-4.567c.463-.801-.23-1.775-1.139-1.6l-5.051.974L0 22.015l5.052-.974c8.172-1.576 14.41 7.184 10.25 14.392Z" clip-rule="evenodd" />
                        <path fill="#14424C" fill-rule="evenodd" d="M15.53 4.567 12.894 0 5.417 4.317l2.637 4.566c.462.801-.23 1.775-1.139 1.6l-5.052-.975L.23 17.985l5.051.974c8.173 1.576 14.412-7.184 10.25-14.392Z" clip-rule="evenodd" />
                        <path fill="#C85D1B" fill-rule="evenodd" d="M19.65 35.433 22.285 40l7.477-4.316-2.637-4.567c-.462-.801.23-1.775 1.139-1.6l5.051.974 1.635-8.476-5.052-.974c-8.172-1.576-14.41 7.184-10.25 14.392Z" clip-rule="evenodd" />
                        <!-- Additional logo paths can be added here. -->
                    </svg>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode( 'infinite_marquee', 'ims_render_marquee' );
