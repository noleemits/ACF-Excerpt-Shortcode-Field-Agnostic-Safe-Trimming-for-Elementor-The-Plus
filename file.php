/**
 * Universal excerpt shortcode - works with ACF fields, post excerpts, and post content
 *
 * Usage:
 * [acf_excerpt field="team_about" words="25" chars="0" lines="0" id="123" align="justify" size="16px" color="#6C7179" tag="p" class="my-class" coerce="0"]
 * [acf_excerpt field="excerpt" lines="3" color="#333"]
 * [acf_excerpt field="content" words="50" lines="4" color="red"]
 *
 * Params:
 * - field  (string, required-ish): ACF field name, meta key, or special values:
 *           - "excerpt" = post excerpt (falls back to content if empty)
 *           - "content" = post content
 *           - Any other value = ACF field or post meta key
 *           Default: "team_about" (for back-compat)
 * - words  (int)   : word count to trim (default 25, or 200 if lines > 0). Ignored if chars > 0
 * - chars  (int)   : character limit (optional). If > 0, takes precedence over words
 * - lines  (int)   : visual line limit using CSS (optional). If > 0, limits display to N lines with ellipsis
 * - id     (int)   : post ID (defaults to current post)
 * - align  (enum)  : left|right|center|justify (default left)
 * - size   (string): CSS font-size with units (px|em|rem|%|vw|vh). e.g., "16px", "1rem"
 * - color  (string): CSS color (hex, rgb, rgba, or named color). e.g., "#6C7179", "rgb(108,113,121)", "red"
 * - tag    (enum)  : p|div|span|small (default p)
 * - class  (string): extra CSS classes
 * - coerce (0|1)   : if 1, try to turn non-text ACF values into readable text (best-effort)
 */
add_shortcode( 'acf_excerpt', 'pp_acf_excerpt_shortcode' );
add_shortcode( 'team_about_excerpt', 'pp_acf_excerpt_shortcode' );
add_shortcode( 'universal_excerpt', 'pp_acf_excerpt_shortcode' );

function pp_acf_excerpt_shortcode( $atts ) {
    // ===== SAFETY FEATURE 1: Recursion Depth Limiting =====
    static $recursion_depth = 0;
    static $max_depth = 5;
    
    if ( $recursion_depth >= $max_depth ) {
        if ( defined('WP_DEBUG') && WP_DEBUG ) {
            error_log( sprintf(
                'ACF Excerpt: Maximum recursion depth (%d) reached. Possible infinite loop prevented.',
                $max_depth
            ) );
        }
        return '';
    }
    
    $recursion_depth++;
    
    // ===== SAFETY FEATURE 2: Result Caching =====
    static $cache = [];
    $cache_key = md5( serialize( $atts ) . get_the_ID() );
    
    if ( isset( $cache[$cache_key] ) ) {
        $recursion_depth--;
        return $cache[$cache_key];
    }
    
    // Parse attributes
    $atts = shortcode_atts( [
        'field'  => 'team_about',
        'words'  => 25,
        'chars'  => 0,
        'lines'  => 0,
        'id'     => 0,
        'align'  => 'left',
        'size'   => '',
        'color'  => '',
        'tag'    => 'p',
        'class'  => '',
        'coerce' => 0,
    ], $atts, 'acf_excerpt' );

    $post_id = (int) $atts['id'] ?: get_the_ID();
    if ( ! $post_id ) {
        $recursion_depth--;
        return '';
    }

    $field = trim( (string) $atts['field'] );
    if ( $field === '' ) {
        $recursion_depth--;
        return '';
    }

    // --- Fetch the value ---
    $value = null;
    $acf_type = null;

    // Handle special field names for post excerpt and content
    if ( strtolower( $field ) === 'excerpt' ) {
        $post = get_post( $post_id );
        if ( $post ) {
            $value = $post->post_excerpt;
            if ( empty( $value ) ) {
                $value = $post->post_content;
            }
        }
    } elseif ( strtolower( $field ) === 'content' ) {
        $post = get_post( $post_id );
        if ( $post ) {
            $value = $post->post_content;
        }
    } else {
        // Try ACF first, then native post meta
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
                $value    = $meta;
                $acf_type = null;
            }
        }
    }

    if ( $value === null || $value === '' ) {
        $recursion_depth--;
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
                // Image array
                if ( $acf_type === 'image' || isset( $value['url'] ) ) {
                    if ( ! empty( $value['alt'] ) ) {
                        $text = (string) $value['alt'];
                    } elseif ( ! empty( $value['title'] ) ) {
                        $text = (string) $value['title'];
                    } elseif ( ! empty( $value['url'] ) ) {
                        $text = basename( parse_url( $value['url'], PHP_URL_PATH ) );
                    }
                }
                // Relationship / Post Object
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
            } else {
                if ( is_scalar( $value ) ) {
                    $text = (string) $value;
                }
            }
        }

        if ( $text === '' ) {
            $recursion_depth--;
            return '';
        }
    }

    // ===== SAFETY FEATURE 3: Self-Reference Detection =====
    $shortcode_names = [ 'acf_excerpt', 'team_about_excerpt', 'universal_excerpt' ];
    foreach ( $shortcode_names as $sc_name ) {
        if ( strpos( $text, "[{$sc_name}" ) !== false || strpos( $text, "[{$sc_name} " ) !== false ) {
            if ( defined('WP_DEBUG') && WP_DEBUG ) {
                error_log( sprintf(
                    'ACF Excerpt: Self-referencing shortcode detected in field "%s" (Post ID: %d). Shortcodes will be stripped.',
                    $field,
                    $post_id
                ) );
            }
            break; // Found at least one, that's enough to know we need to strip
        }
    }

    // ===== FIX: Remove shortcodes WITHOUT processing them to prevent infinite recursion =====
    $clean = wp_strip_all_tags( strip_shortcodes( $text ) );

    // Determine word count based on whether lines is being used
    $lines = (int) $atts['lines'];
    $chars = (int) $atts['chars'];
    
    $default_words = ( $lines > 0 ) ? 200 : 25;
    $words = ( isset( $atts['words'] ) && $atts['words'] != 25 ) ? (int) $atts['words'] : $default_words;
    
    // Trim by chars or words
    if ( $chars > 0 ) {
        $trimmed = wp_html_excerpt( $clean, $chars, '...' );
    } else {
        $words   = max( 1, $words );
        $trimmed = wp_trim_words( $clean, $words, '...' );
    }

    // ----- Presentation controls -----
    $align         = strtolower( trim( $atts['align'] ) );
    $allowed_align = [ 'left', 'right', 'center', 'justify' ];
    if ( ! in_array( $align, $allowed_align, true ) ) {
        $align = 'left';
    }

    $size     = trim( (string) $atts['size'] );
    $has_size = ( $size !== '' && preg_match( '/^\d+(\.\d+)?(px|em|rem|%|vw|vh)$/i', $size ) );

    $color     = trim( (string) $atts['color'] );
    $has_color = false;
    if ( $color !== '' ) {
        $color_pattern = '/^(#[0-9a-f]{3,8}|rgba?\([^)]+\)|hsla?\([^)]+\)|[a-z]+)$/i';
        if ( preg_match( $color_pattern, $color ) ) {
            $has_color = true;
        }
    }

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
    if ( $has_color ) {
        $styles[] = "color:{$color}";
    }
    
    // Add line-clamp CSS if lines parameter is set
    if ( $lines > 0 ) {
        $styles[] = "display:-webkit-box";
        $styles[] = "-webkit-box-orient:vertical";
        $styles[] = "-webkit-line-clamp:{$lines}";
        $styles[] = "overflow:hidden";
    }
    
    $style_attr = implode( ';', $styles );

    // Final HTML
    $html  = '<' . esc_attr( $tag );
    if ( ! empty( $class ) ) {
        $html .= ' class="' . esc_attr( $class ) . '"';
    }
    $html .= ' style="' . esc_attr( $style_attr ) . '"';
    $html .= '>' . esc_html( $trimmed ) . '</' . esc_attr( $tag ) . '>';

    // ===== SAFETY FEATURE 2: Cache the result =====
    $cache[$cache_key] = $html;
    
    // Clear old cache entries if cache gets too large (prevent memory issues)
    if ( count( $cache ) > 100 ) {
        $cache = array_slice( $cache, -50, 50, true ); // Keep only last 50 entries
    }

    $recursion_depth--;
    return $html;
}

/**
 * Optional: Clear cache on post save
 */
add_action( 'save_post', 'pp_clear_acf_excerpt_cache' );
function pp_clear_acf_excerpt_cache( $post_id ) {
    // This doesn't actually clear the static cache (can't do that easily)
    // But it serves as a hook point if you want to implement persistent caching
    do_action( 'acf_excerpt_cache_clear', $post_id );
}
