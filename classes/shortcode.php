<?php
defined( 'ABSPATH' ) || exit;

require_once( "utilities.php" );

/**
    * Reads the Gravity Forms shortcodes embedded in post content.
    *
    * Attributes are parsed with the WordPress shortcode API so they match
    * the values WordPress passes to Gravity Forms when the page renders.
*/
class GFEDF_Shortcode {
    protected $shortcode_names = array('gravityform', 'gravityforms');  //valid gravity forms shortcode names

    /**
    * Attribute arrays for every Gravity Forms shortcode found in the content, in content order.
    *
    * @var array[]
    */
    protected $shortcodes = array();

    /**
    * Find every Gravity Forms shortcode in the given post/page content
    * @param string $_content
    * @return void
    */
    function get_shortcodes_from_content( $_content ) {
        $this->shortcodes = array();
        $this->collect_shortcodes( (string) $_content );
    }

    /**
    * @return array[] Attributes of each Gravity Forms shortcode found in the content.
    */
    function get_shortcodes() {
        return $this->shortcodes;
    }

    /**
    * Form ID a shortcode displays, or 0 when the form is named by title.
    *
    * Gravity Forms uses id, falls back to name, and looks up non-numeric values by form title.
    * @param array $_attributes Parsed shortcode attributes.
    * @return int
    */
    function get_form_id( $_attributes ) {
        $form_reference = ! empty( $_attributes['id'] ) ? $_attributes['id'] : '';
        if ( $form_reference === '' && ! empty( $_attributes['name'] ) ) {
            $form_reference = $_attributes['name'];
        }

        return is_numeric( $form_reference ) ? absint( $form_reference ) : 0;
    }

    /**
    * @param string $_content
    * @return void
    */
    protected function collect_shortcodes( $_content ) {
        // Matching only Gravity Forms tags also finds forms nested inside other shortcodes.
        $pattern = get_shortcode_regex( $this->shortcode_names );
        if ( ! preg_match_all( '/' . $pattern . '/', $_content, $matches, PREG_SET_ORDER ) ) {
            return;
        }

        foreach ( $matches as $match ) {
            $attributes = shortcode_parse_atts( $match[3] );
            // Before WordPress 6.5, shortcode_parse_atts() returns a string when it cannot parse the text.
            $this->shortcodes[] = is_array( $attributes ) ? $attributes : array();

            if ( ! empty( $match[5] ) ) {
                $this->collect_shortcodes( $match[5] );
            }
        }
    }
}