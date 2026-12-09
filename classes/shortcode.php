<?php
defined( 'ABSPATH' ) || exit;

require_once( __DIR__ . '/utilities.php' );

/**
 * Reads the Gravity Forms shortcodes embedded in post content.
 *
 * Attributes are parsed with the WordPress shortcode API so they match
 * the values WordPress passes to Gravity Forms when the page renders.
 */
class GFEDF_Shortcode {
    /**
     * Shortcode tag names this class recognizes.
     *
     * @var string[]
     */
    protected $shortcode_names = array( 'gravityform', 'gravityforms' );

    /**
     * Attribute arrays for every Gravity Forms shortcode found in the content, in content order.
     *
     * @var array[]
     */
    protected $shortcodes = array();

    /**
     * Find every Gravity Forms shortcode in the given post/page content.
     *
     * Replaces any previously collected shortcodes.
     *
     * @param string $_content Post or page content that may contain shortcodes.
     * @return void
     */
    function get_shortcode_from_content( $_content ) {
        $this->shortcodes = array();

        $pattern = get_shortcode_regex( $this->shortcode_names );
        if ( ! preg_match_all( '/' . $pattern . '/', (string) $_content, $matches, PREG_SET_ORDER ) ) {
            return;
        }

        foreach ( $matches as $match ) {
            $attributes = shortcode_parse_atts( $match[3] );
            // Before WordPress 6.5, shortcode_parse_atts() returns a string when it cannot parse the text.
            $this->shortcodes[] = is_array( $attributes ) ? $attributes : array();
        }
    }

    /**
     * Return every Gravity Forms shortcode found by the last content scan.
     *
     * Each item is the attribute array from shortcode_parse_atts() for one shortcode.
     *
     * @return array[] Parsed attribute arrays, in content order. Empty if nothing was found.
     */
    function get_shortcodes() {
        return $this->shortcodes;
    }

    /**
     * Return one attribute value from the first Gravity Forms shortcode in the content.
     *
     * Call get_shortcode_from_content() first. Attribute names are matched
     * case-insensitively. Returns null when the attribute is missing or no
     * shortcode was found.
     *
     * @param string $_attribute Attribute name (for example allow or id).
     * @return string|null Attribute value, or null if not found.
     */
    function get_attribute_value( $_attribute ) {
        if ( empty( $_attribute ) ) {
            return null;
        }

        $attributes = isset( $this->shortcodes[0] ) ? $this->shortcodes[0] : array();
        $lookup_key = strtolower( $_attribute );

        if ( isset( $attributes[ $lookup_key ] ) ) {
            return $attributes[ $lookup_key ];
        }

        if ( isset( $attributes[ $_attribute ] ) ) {
            return $attributes[ $_attribute ];
        }

        return null;
    }

    /**
     * Resolve the numeric form ID from a shortcode's parsed attributes.
     *
     * Uses id when present, otherwise name. Non-numeric values (form titles)
     * return 0; callers that need title lookup must resolve that themselves.
     *
     * @param array $_attributes Parsed shortcode attributes from get_shortcodes().
     * @return int Form ID, or 0 when the shortcode names the form by title only.
     */
    function get_form_id( $_attributes ) {
        $form_reference = ! empty( $_attributes['id'] ) ? $_attributes['id'] : '';
        if ( $form_reference === '' && ! empty( $_attributes['name'] ) ) {
            $form_reference = $_attributes['name'];
        }

        return is_numeric( $form_reference ) ? absint( $form_reference ) : 0;
    }
}
