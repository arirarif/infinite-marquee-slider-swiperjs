=== Infinite Marquee Slider Extended ===
Contributors: ashrafulislam
Donate link: https://example.com/donate
Tags: slider, marquee, swiper, images, custom post type, shortcode, carousel, gallery, responsive
Requires at least: 5.0
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create beautiful, infinitely scrolling image marquees with Swiper.js. Secure, performance-optimized, and production-ready.

== Description ==

**Infinite Marquee Slider Extended** provides a secure and performance-optimized solution for creating beautiful, infinitely scrolling image marquees using the powerful Swiper.js library.

This plugin introduces a custom post type for managing multiple slider groups, each with its own unique shortcode. Simply add images from your Media Library and display stunning marquee sliders anywhere on your website.

= ✨ Key Features =

* **🔒 Production-Ready Security** - Built with WordPress security best practices
* **🚀 Performance Optimized** - Assets load only when shortcodes are present
* **📱 Fully Responsive** - Works perfectly on all device sizes
* **♿ Accessibility Compliant** - ARIA roles, alt text, and keyboard navigation
* **🎨 Infinitely Scrolling Marquees** - Powered by Swiper.js 11.1.4
* **🖼️ Custom Post Type Management** - Easy-to-use admin interface
* **📸 Media Library Integration** - Select images with WordPress media picker
* **🔗 Unique Shortcodes** - Each slider gets its own shortcode
* **🎭 Elegant Fallback** - Beautiful SVG logos when no images are set
* **🌐 Translation Ready** - Full internationalization support
* **🎚️ Customizable Styling** - Override CSS to match your theme

= 🛡️ Security Features =

* Comprehensive input validation and sanitization
* Nonce verification for all admin operations
* Capability checks and user permission validation
* Protection against XSS and CSRF attacks
* Secure database operations with prepared statements

= ⚡ Performance Features =

* Conditional asset loading (only when shortcode is present)
* Optimized image handling with lazy loading
* Efficient database queries
* Minimal resource footprint
* CDN-optimized Swiper.js delivery

= 📱 Responsive & Accessible =

* Mobile-first responsive design
* Touch-friendly interaction
* ARIA labels and roles for screen readers
* Semantic HTML structure
* Keyboard navigation support

= 🎯 Use Cases =

* Client logo carousels
* Product showcases
* Brand partner displays
* Image galleries
* Testimonial carousels
* Portfolio showcases

== Installation ==

= Automatic Installation =
1. Log in to your WordPress admin dashboard
2. Navigate to Plugins → Add New
3. Search for "Infinite Marquee Slider Extended"
4. Click "Install Now" and then "Activate"

= Manual Installation =
1. Download the plugin zip file
2. Upload to `/wp-content/plugins/infinite-marquee-slider/`
3. Activate through the 'Plugins' menu in WordPress

= Getting Started =
1. Go to **Marquee Sliders** in your WordPress admin menu
2. Click **Add New** to create your first slider
3. Use the **Add Images** button to select images from your Media Library
4. Copy the unique shortcode displayed in the admin list
5. Paste the shortcode `[infinite_marquee id="123"]` into any post or page

== Frequently Asked Questions ==

= How do I add images to a slider? =
Edit or create a Marquee Slider, then click the **Add Images** button to select images from your Media Library. You can select multiple images at once.

= Can I have multiple sliders on the same page? =
Yes! Each slider you create gets its own unique shortcode. You can use multiple shortcodes on the same page.

= What happens if I don't add any images? =
The plugin displays beautiful sample SVG logos as a fallback, so your slider will always look professional.

= Can I customize the appearance? =
Absolutely! You can override the plugin's CSS in your theme's style.css file or use WordPress Customizer's Additional CSS section.

= Is the plugin secure for production use? =
Yes! This plugin is built with WordPress security best practices, including input validation, nonce verification, capability checks, and protection against common vulnerabilities.

= Does it work with caching plugins? =
Yes! The plugin is optimized to work with popular caching plugins like WP Rocket, W3 Total Cache, and WP Super Cache.

= Can I limit the number of images? =
The plugin automatically limits sliders to 50 images for optimal performance. This limit can be modified by developers if needed.

= Is it compatible with page builders? =
Yes! The shortcode works with all major page builders including Elementor, Gutenberg, Visual Composer, and Beaver Builder.

= Does it support lazy loading? =
Yes! Images are automatically lazy-loaded for better performance and faster page load times.

= Can I translate the plugin? =
Yes! The plugin is fully translation-ready with proper text domain implementation. Translation files can be added to the `/languages/` directory.

== Screenshots ==

1. **Admin Interface** - Clean, intuitive interface for managing slider images
2. **Media Library Integration** - Select multiple images easily from WordPress Media Library
3. **Shortcode Display** - Each slider shows its unique shortcode in the admin list
4. **Front-end Display** - Beautiful marquee slider with smooth infinite scrolling
5. **Responsive Design** - Perfect display on mobile, tablet, and desktop devices
6. **Fallback Display** - Elegant SVG logos when no custom images are added

== Changelog ==

= 1.2.1 =
**🔒 Major Security & Performance Update - Production Ready!**

* **Security Hardening:**
  - Enhanced input validation and sanitization for all user inputs
  - Comprehensive nonce verification with post-specific tokens
  - Strengthened capability checks and user permission validation
  - Protection against XSS, CSRF, and SQL injection attacks
  - Secure database operations with prepared statements

* **Performance Optimization:**
  - Conditional asset loading (scripts/styles load only when shortcode is present)
  - Optimized image validation and processing
  - Enhanced error handling with graceful fallbacks
  - Improved JavaScript with better error catching
  - Limited image count to 50 for optimal performance

* **Code Quality Improvements:**
  - Enhanced code documentation and commenting
  - Better error logging for debugging
  - Improved uninstall process with comprehensive cleanup
  - Strengthened activation/deactivation hooks
  - Enhanced admin interface with better user feedback

* **Accessibility & Standards:**
  - Added ARIA labels and roles for screen readers
  - Improved semantic HTML structure
  - Enhanced keyboard navigation support
  - Better alt text handling for images
  - Loading="lazy" attribute for performance

= 1.2.0 =
* Improved plugin professionalism and robustness
* Added text domain loader for translations
* Added nonce and capability checks for meta box saving
* Added activation/deactivation hooks for rewrite rules
* Added uninstall script for data cleanup
* Optimized asset loading (only when shortcode is present)
* Improved accessibility (alt text, ARIA roles, SVG titles)
* Updated plugin header tags and documentation

= 1.1.0 =
* Initial public release with custom post type, image selection, and Swiper.js integration
* Basic security and functionality implementation
* Core marquee slider functionality

== Upgrade Notice ==

= 1.2.1 =
**Critical Security & Performance Update!** This version includes major security hardening, performance optimizations, and production-ready enhancements. Strongly recommended for all users, especially for production websites.

= 1.2.0 =
Major improvements to security, performance, and accessibility. Recommended upgrade for all users.

== Security ==

This plugin follows WordPress security best practices:
- All user inputs are validated and sanitized
- Database queries use prepared statements
- Nonce verification for all admin operations
- Capability checks for user permissions
- Protection against XSS and CSRF attacks
- Secure file handling and image validation

== Privacy ==

This plugin does not:
- Collect any personal data
- Store user information
- Make external API calls
- Track user behavior
- Use cookies or sessions
- Connect to third-party services (except CDN for Swiper.js)

== Support ==

For support, feature requests, or bug reports:
- WordPress.org Support Forum
- Plugin documentation and FAQ
- GitHub repository (if available)

== License ==

This plugin is licensed under the GPLv2 or later.
