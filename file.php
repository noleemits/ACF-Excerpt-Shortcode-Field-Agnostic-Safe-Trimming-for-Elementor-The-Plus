<?php
/**
 * Plugin Name: PP — ACF Excerpt Shortcode
 * Description: Field-agnostic shortcode to output trimmed, text-only excerpts from ACF fields or post meta, with alignment and font-size controls. Safe with/without ACF. 
 * Version: 1.0.0
 * Author: Stephen Lee Hernández (Lee)
 * License: MIT
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Generic ACF excerpt shortcode
 *
 * Usage:
 * [acf_excerpt field="team_about" words="25" chars="0" id="123" align="justify" size="16px" tag="p" class="my-class" coerce="0"]
 *
 * Params:
 * - field  (string): ACF field name or meta key (default "team_about" for legacy alias)
 * - words  (int)   : word count (default 25). Ignored if chars > 0
 * - chars  (int)   : character limit (optional). If > 0, takes precedence
 * - id     (int)   : post ID (defaults to current post)
 * - align  (enum)  : left|right|center|justify (default left)
 * - size   (string): CSS font-size with units (px|em|rem|%|vw|vh)
 * - tag    (enum)  : p|div|span|small (default p)
 * - class  (string): extra CSS class names
 * - coerce (0|1)   : if 1, best-effort text from non-text ACF (image alt/title, relationship titles, scalars)
 */
add_shortcode( 'acf_excerpt', 'pp_acf_excerpt_shortcode' );
add_shortcode( 'team_about_excerpt', 'pp_acf_excerpt_shortcode' ); // Back-compat alias

function pp_acf_excerpt_shortcode( $atts ) {
    $atts = shortcode_atts( [
        'field'  => 'team_about', // legacy default for alias
        'words'  => 25,
        'chars'  => 0,
        'id'     => 0,
        'align'  => 'left',
        'size'   => '',
        'tag'    => 'p',
        'class'  => '',
        'coerce' => 0,
    ], $atts, 'acf_excerpt' );

    $post_id = (int) $atts['id'] ?: get_the_ID();
    if ( ! $post_id ) {
        return '';
    }

    $field = trim( (string) $atts['field'] );
    if ( $field === '' ) {
        return '';
    }

    // --- Fetch value: prefer ACF, fallback to native post meta ---
    $value    = null;
    $acf_type = null;

    if ( function_exists( 'get_field_object' ) ) {
        $obj = get_field_object( $field, $post_id );
        if ( $obj && is_array( $obj ) && array_key_exists( 'value', $obj ) ) {
            $value    = $obj['value'];
            $acf_type = isset( $obj['type'] ) ? $obj['type'] : null;
        }
    }

    if ( $value === null ) {
        $meta = get_post_meta( $post_id, $field, true );
        if ( $meta !== '' && $meta !== null ) {
            $value = $meta;
        }
    }

    if ( $value === null || $value === '' ) {
        return '';
    }

    // --- Normalize to text ---
    $text = '';

    if ( is_string( $value ) ) {
        $text = $value;
    } else {
        $coerce = (int) $atts['coerce'] === 1;

        if ( $coerce ) {
            if ( is_array( $value ) ) {
                // Image-like (ACF image returns array with url/title/alt)
                if ( $acf_type === 'image' || isset( $value['url'] ) ) {
                    if ( ! empty( $value['alt'] ) ) {
                        $text = (string) $value['alt'];
                    } elseif ( ! empty( $value['title'] ) ) {
                        $text = (string) $value['title'];
                    } elseif ( ! empty( $value['url'] ) ) {
                        $text = basename( parse_url( $value['url'], PHP_URL_PATH ) );
                    }
                }
                // Relationship/Post Object — collect up to 3 titles
                elseif ( $acf_type === 'relationship' || $acf_type === 'post_object' ) {
                    $titles = [];
                    $items  = is_array( $value ) ? $value : [ $value ];
                    foreach ( $items as $item ) {
                        $post_obj = null;
                        if ( $item instanceof WP_Post ) {
                            $post_obj = $item;
                        } elseif ( is_numeric( $item ) ) {
                            $post_obj = get_post( (int) $item );
                        }
                        if ( $post_obj ) {
                            $titles[] = get_the_title( $post_obj );
                        }
                        if ( count( $titles ) >= 3 ) break;
                    }
                    if ( $titles ) {
                        $text = implode( ', ', array_filter( array_map( 'wp_strip_all_tags', $titles ) ) );
                    }
                }
                // Other complex arrays (repeater/flexible/gallery) intentionally ignored.
            } else {
                if ( is_scalar( $value ) ) {
                    $text = (string) $value;
                }
            }
        }

        if ( $text === '' ) {
            return '';
        }
    }

    // Clean & trim
    $clean = wp_strip_all_tags( do_shortcode( $text ) );

    $chars = (int) $atts['chars'];
    if ( $chars > 0 ) {
        $trimmed = wp_html_excerpt( $clean, $chars, '&hellip;' );
    } else {
        $words   = max( 1, (int) $atts['words'] );
        $trimmed = wp_trim_words( $clean, $words, '&hellip;' );
    }

    // Presentation controls (validate)
    $align         = strtolower( trim( $atts['align'] ) );
    $allowed_align = [ 'left', 'right', 'center', 'justify' ];
    if ( ! in_array( $align, $allowed_align, true ) ) {
        $align = 'left';
    }

    $size     = trim( (string) $atts['size'] );
    $has_size = ( $size !== '' && preg_match( '/^\d+(\.\d+)?(px|em|rem|%|vw|vh)$/i', $size ) );

    $tag        = strtolower( trim( $atts['tag'] ) );
    $allowedTag = [ 'p', 'div', 'span', 'small' ];
    if ( ! in_array( $tag, $allowedTag, true ) ) {
        $tag = 'p';
    }

    $class = trim( preg_replace( '/[^A-Za-z0-9_\-\s]/', '', (string) $atts['class'] ) );

    $styles = [ "text-align:{$align}" ];
    if ( $has_size ) {
        $styles[] = "font-size:{$size}";
    }
    $style_attr = implode( ';', $styles );

    $html  = '<' . esc_attr( $tag );
    $html .= ' class="' . esc_attr( $class ) . '"';
    $html .= ' style="' . esc_attr( $style_attr ) . '"';
    $html .= '>' . esc_html( $trimmed ) . '</' . esc_attr( $tag ) . '>';

    return $html;
}

// End of file.
