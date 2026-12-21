<?php
namespace ALFB_Flipbook;
if ( !defined('ABSPATH') ) { exit;}

require_once __DIR__ . '/shortcode.php';

class block {

    public function __construct()
    {
        add_action('init', array( $this, 'register' ));
        add_action('enqueue_block_editor_assets', array( $this, 'editor_info' ));
        add_filter('block_editor_settings_all', array( $this, 'no_inspector_tabs' ));
        // [softicon_flipbook] for the Classic Editor and page builders
        shortcode::register();
    }

    // the block has its own General and Style tabs; without this WordPress adds its Settings/Styles tabs above them for the margin control
    public function no_inspector_tabs( $settings ) {
        $tabs = isset( $settings['blockInspectorTabs'] ) && is_array( $settings['blockInspectorTabs'] ) ? $settings['blockInspectorTabs'] : array();
        $tabs['softicon/flipbook'] = false;
        $settings['blockInspectorTabs'] = $tabs;
        return $settings;
    }

    public function register() {
        register_block_type( ALFB_PLUGIN_PATH . 'build' );
        // the block's scripts also read the translations kept in languages/
        foreach ( array( 'editorScript', 'viewScript' ) as $script ) {
            wp_set_script_translations( generate_block_asset_handle( 'softicon/flipbook', $script ), 'softicon-flipbook', ALFB_PLUGIN_PATH . 'languages' );
        }

        // the real build url for the lazy chunks and pdf.js files, JS combine plugins move view.js elsewhere
        $build_url = 'window.alfbBuildUrl = ' . wp_json_encode( ALFB_PLUGIN_URL . 'build/' ) . ';';
        wp_add_inline_script( generate_block_asset_handle( 'softicon/flipbook', 'viewScript' ), $build_url, 'before' );
        wp_add_inline_script( generate_block_asset_handle( 'softicon/flipbook', 'editorScript' ), $build_url, 'before' );
    }

    // only in the block editor: whether Pro is active, and where its Pricing page is (for the Pro notices)
    public function editor_info() {
        $editor = 'window.alfbEditor = ' . wp_json_encode( array(
            'pro'       => dashboard::is_pro(),
            'locked'    => dashboard::locked(),
            // the dashboard is for admins; other editors see the notices without a link
            'dashboard' => current_user_can( 'manage_options' ) ? dashboard::url( 'compare' ) : '',
            'pricing'   => current_user_can( 'manage_options' ) ? dashboard::url( 'pricing' ) : '',
            'defaults'  => current_user_can( 'manage_options' ) ? dashboard::url( 'defaults' ) : '',
            // "Create a flipbook" on the dashboard starts the new page with this book
            'demoPdf'   => ALFB_PLUGIN_URL . 'assets/demo/spring-catalog.pdf',
        ) ) . ';';
        wp_add_inline_script( generate_block_asset_handle( 'softicon/flipbook', 'editorScript' ), $editor, 'before' );
    }

    // a media id from the block is turned into its file only when that file is not attached, sits on a public post,
    // or this post's author may edit it; otherwise a contributor could step through ids to find files of private drafts
    public static function may_use( $id ) {
        $parent = (int) wp_get_post_parent_id( $id );
        if ( ! $parent || is_post_publicly_viewable( $parent ) ) {
            return true;
        }
        $post   = (int) get_the_ID();
        $author = $post ? (int) get_post_field( 'post_author', $post ) : 0;
        return $author && user_can( $author, 'edit_post', $id );
    }

    // the PDF url, preferring the media library file so a changed site url still works
    public static function pdf_url( $attributes ) {
        $id = isset( $attributes['pdfId'] ) ? absint( $attributes['pdfId'] ) : 0;
        if ( $id && 'application/pdf' === get_post_mime_type( $id ) && self::may_use( $id ) ) {
            $url = wp_get_attachment_url( $id );
            if ( $url ) {
                return $url;
            }
        }

        return isset( $attributes['pdfUrl'] ) ? esc_url_raw( $attributes['pdfUrl'] ) : '';
    }

    public static function images( $attributes ) {
        $images = array();
        $items  = isset( $attributes['images'] ) && is_array( $attributes['images'] ) ? $attributes['images'] : array();

        // one query for every page's alt text instead of one per image
        $ids = array_filter( array_map( function ( $item ) { return isset( $item['id'] ) ? absint( $item['id'] ) : 0; }, $items ) );
        if ( $ids ) {
            update_meta_cache( 'post', $ids );
        }

        foreach ( $items as $item ) {
            $id = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
            if ( $id && wp_attachment_is_image( $id ) && self::may_use( $id ) ) {
                $src = wp_get_attachment_image_src( $id, 'full' );
                if ( $src ) {
                    // smaller copy for the thumbnail panel
                    $thumb    = wp_get_attachment_image_src( $id, 'medium' );
                    $images[] = array(
                        'url'    => $src[0],
                        'thumb'  => $thumb ? $thumb[0] : $src[0],
                        'width'  => (int) $src[1],
                        'height' => (int) $src[2],
                        'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
                    );
                }
                continue;
            }

            if ( ! empty( $item['url'] ) ) {
                $images[] = array(
                    'url'    => esc_url_raw( $item['url'] ),
                    'width'  => isset( $item['width'] ) ? absint( $item['width'] ) : 0,
                    'height' => isset( $item['height'] ) ? absint( $item['height'] ) : 0,
                    'alt'    => isset( $item['alt'] ) ? sanitize_text_field( $item['alt'] ) : '',
                );
            }
        }

        return $images;
    }

    // hex, a color name or color functions (theme palettes use color-mix() and var()), anything else is dropped;
    // no quotes, colons or semicolons, and only color function names, so no url() either
    public static function color( $value ) {
        $value = is_string( $value ) ? trim( $value ) : '';
        if ( preg_match( '/^(#[0-9a-f]{3,8}|[a-z]+)$/i', $value ) ) {
            return $value;
        }
        if ( ! preg_match( '/^[a-z-]+\([a-z0-9\s,.%#()\/-]+\)$/i', $value ) || ! preg_match_all( '/([a-z-]*)\(/i', $value, $names ) ) {
            return '';
        }
        $allowed = array( 'rgb', 'rgba', 'hsl', 'hsla', 'hwb', 'lab', 'lch', 'oklab', 'oklch', 'color', 'color-mix', 'var' );
        foreach ( $names[1] as $name ) {
            if ( ! in_array( strtolower( $name ), $allowed, true ) ) {
                return '';
            }
        }
        return $value;
    }

    // get_block_wrapper_attributes() passes the style through safecss_filter_attr(), which drops
    // rgba(), hsl() and color-mix() values, so the checked variables go in after it
    public static function wrapper_attributes( $extra, $vars ) {
        $attributes = get_block_wrapper_attributes( $extra );
        if ( '' === $vars ) {
            return $attributes;
        }
        $vars = esc_attr( $vars );
        if ( preg_match( '/(^|\s)style="/', $attributes ) ) {
            return preg_replace_callback( '/(^|\s)style="/', function ( $match ) use ( $vars ) { return $match[0] . $vars; }, $attributes, 1 );
        }
        return $attributes . ' style="' . $vars . '"';
    }

    // settings read by view.js, the same shape the editor preview builds in JS
    public static function config( $attributes ) {
        $source = ( isset( $attributes['source'] ) && 'images' === $attributes['source'] ) ? 'images' : 'pdf';
        $style  = isset( $attributes['bookStyle'] ) && 'hardcover' === $attributes['bookStyle'] ? 'hardcover' : 'flat';
        $mode   = isset( $attributes['pageMode'] ) && in_array( $attributes['pageMode'], array( 'auto', 'double', 'single' ), true ) ? $attributes['pageMode'] : 'auto';

        $config = array(
            'source'         => $source,
            'pdf'            => 'pdf' === $source ? self::pdf_url( $attributes ) : '',
            'images'         => 'images' === $source ? self::images( $attributes ) : array(),
            'pageMode'       => $mode,
            'bookStyle'      => $style,
            'viewMode'       => isset( $attributes['viewMode'] ) && in_array( $attributes['viewMode'], array( 'scroll', 'phone' ), true ) ? $attributes['viewMode'] : 'flip',
            'sideArrows'     => ! empty( $attributes['sideArrows'] ),
            'showCover'      => ! isset( $attributes['showCover'] ) || (bool) $attributes['showCover'],
            'pageHint'       => ! isset( $attributes['pageHint'] ) || (bool) $attributes['pageHint'],
            'startPage'      => isset( $attributes['startPage'] ) ? max( 1, absint( $attributes['startPage'] ) ) : 1,
            'theme'          => isset( $attributes['theme'] ) && in_array( $attributes['theme'], array( 'dark', 'auto' ), true ) ? $attributes['theme'] : 'light',
            'startWith'      => isset( $attributes['startWith'] ) && in_array( $attributes['startWith'], array( 'thumbnails', 'contents' ), true ) ? $attributes['startWith'] : 'book',
            'title'          => isset( $attributes['bookTitle'] ) && is_string( $attributes['bookTitle'] ) ? mb_substr( sanitize_text_field( $attributes['bookTitle'] ), 0, 200 ) : '',
            'autoplay'        => ! empty( $attributes['autoplay'] ),
            'autoplaySeconds' => isset( $attributes['autoplaySeconds'] ) ? min( 60, max( 2, absint( $attributes['autoplaySeconds'] ) ) ) : 4,
            'autoplayLoop'    => ! isset( $attributes['autoplayLoop'] ) || (bool) $attributes['autoplayLoop'],
            'rtl'             => ! empty( $attributes['rtl'] ),
            'phoneFullscreen' => ! empty( $attributes['phoneFullscreen'] ),
            'maxHeight'      => isset( $attributes['maxHeight'] ) ? min( 2000, max( 200, absint( $attributes['maxHeight'] ) ) ) : 700,
            // 0: the same as maxHeight
            'maxHeightTablet' => ! empty( $attributes['maxHeightTablet'] ) ? min( 2000, max( 200, absint( $attributes['maxHeightTablet'] ) ) ) : 0,
            'maxHeightPhone'  => ! empty( $attributes['maxHeightPhone'] ) ? min( 2000, max( 200, absint( $attributes['maxHeightPhone'] ) ) ) : 0,
            'showDownload'   => ! isset( $attributes['showDownload'] ) || (bool) $attributes['showDownload'],
            'showPrint'      => ! empty( $attributes['showPrint'] ),
            'showFirstLast'  => ! empty( $attributes['showFirstLast'] ),
            'showSeek'       => ! empty( $attributes['showSeek'] ),
            'showFullscreen' => ! isset( $attributes['showFullscreen'] ) || (bool) $attributes['showFullscreen'],
            'showZoom'       => ! isset( $attributes['showZoom'] ) || (bool) $attributes['showZoom'],
            'showThumbnails' => ! isset( $attributes['showThumbnails'] ) || (bool) $attributes['showThumbnails'],
            'showContents'   => ! isset( $attributes['showContents'] ) || (bool) $attributes['showContents'],
            'toc'            => self::toc( $attributes ),
            'showLinks'      => ! isset( $attributes['showLinks'] ) || (bool) $attributes['showLinks'],
            'markLinks'      => ! empty( $attributes['markLinks'] ),
            'showSearch'     => ! isset( $attributes['showSearch'] ) || (bool) $attributes['showSearch'],
            'showShare'      => ! empty( $attributes['showShare'] ),
            'flipSound'      => ! isset( $attributes['flipSound'] ) || (bool) $attributes['flipSound'],
            'lightboxSize'     => isset( $attributes['lightboxSize'] ) && in_array( $attributes['lightboxSize'], array( 'large', 'medium' ), true ) ? $attributes['lightboxSize'] : 'full',
            'lightboxBackdrop' => isset( $attributes['lightboxBackdrop'] ) && in_array( $attributes['lightboxBackdrop'], array( 'light', 'blur' ), true ) ? $attributes['lightboxBackdrop'] : 'dark',
            'pageOffset'     => isset( $attributes['pageOffset'] ) ? min( 50, absint( $attributes['pageOffset'] ) ) : 0,
            'pageUrl'        => ! empty( $attributes['pageUrl'] ),
            'fitWidth'       => ! empty( $attributes['fitWidth'] ),
            'showSpread'     => ! empty( $attributes['showSpread'] ),
            'showTheme'      => ! empty( $attributes['showTheme'] ),
            'lightboxFullscreen' => ! empty( $attributes['lightboxFullscreen'] ),
        );

        return apply_filters( 'alfb_config', $config, $attributes );
    }

    // the book's own table of contents: entries with a title and a page, at most 200 (ownToc in src/utils/functions.js)
    public static function toc( $attributes ) {
        $toc = array();
        foreach ( isset( $attributes['toc'] ) && is_array( $attributes['toc'] ) ? $attributes['toc'] : array() as $entry ) {
            $title = is_array( $entry ) && isset( $entry['title'] ) && is_string( $entry['title'] ) ? mb_substr( trim( sanitize_text_field( $entry['title'] ) ), 0, 200 ) : '';
            $page  = is_array( $entry ) && isset( $entry['page'] ) ? absint( $entry['page'] ) : 0;
            if ( '' !== $title && $page >= 1 && count( $toc ) < 200 ) {
                $toc[] = array( 'title' => $title, 'page' => $page );
            }
        }
        return $toc;
    }

    // what opens the lightbox; the cover is the chosen image, else WordPress's preview of the PDF
    // (servers with Imagick make one on upload), else the first page image, else view.js draws page 1
    public static function lightbox( $attributes, $config ) {
        $trigger = isset( $attributes['lightboxTrigger'] ) && in_array( $attributes['lightboxTrigger'], array( 'cover', 'button', 'text', 'anchor' ), true ) ? $attributes['lightboxTrigger'] : 'cover';
        $align   = isset( $attributes['lightboxAlign'] ) && in_array( $attributes['lightboxAlign'], array( 'left', 'center', 'right' ), true ) ? $attributes['lightboxAlign'] : 'center';
        $text    = isset( $attributes['lightboxText'] ) ? trim( sanitize_text_field( $attributes['lightboxText'] ) ) : '';

        $image = '';
        $alt   = '';
        if ( 'cover' === $trigger ) {
            $chosen = isset( $attributes['lightboxImage'] ) && is_array( $attributes['lightboxImage'] ) ? $attributes['lightboxImage'] : array();
            $id     = isset( $chosen['id'] ) ? absint( $chosen['id'] ) : 0;
            if ( $id && wp_attachment_is_image( $id ) && self::may_use( $id ) ) {
                $src   = wp_get_attachment_image_src( $id, 'large' );
                $image = $src ? $src[0] : '';
                $alt   = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
            } elseif ( ! empty( $chosen['url'] ) ) {
                $image = esc_url_raw( $chosen['url'] );
            } elseif ( 'pdf' === $config['source'] && empty( $config['protect'] ) && ! empty( $attributes['pdfId'] ) && self::may_use( absint( $attributes['pdfId'] ) ) ) {
                // not for a protected book: the preview image sits next to the PDF and gives its address away
                $src   = wp_get_attachment_image_src( absint( $attributes['pdfId'] ), 'large' );
                $image = $src ? $src[0] : '';
            } elseif ( 'images' === $config['source'] ) {
                $image = $config['images'][0]['url'];
                $alt   = $config['images'][0]['alt'];
            }
        }

        return array(
            'trigger' => $trigger,
            'align'   => $align,
            'text'    => $text,
            'image'   => $image,
            'alt'     => $alt,
            'rel'     => empty( $attributes['lightboxNofollow'] ) ? '' : ' rel="nofollow"',
            // "Any link": links to #name anywhere on the page open the book (anchorOf() in JS)
            'anchor'  => substr( trim( preg_replace( '/[^a-z0-9-]+/', '-', strtolower( isset( $attributes['lightboxAnchor'] ) && is_string( $attributes['lightboxAnchor'] ) ? $attributes['lightboxAnchor'] : '' ) ), '-' ), 0, 40 ),
            'width'   => isset( $attributes['lightboxWidth'] ) ? min( 600, max( 120, absint( $attributes['lightboxWidth'] ) ) ) : 260,
            // without JavaScript the trigger still opens the PDF or the first page, unless an add-on protects it
            'href'    => ! empty( $config['protect'] ) ? '#' : ( 'pdf' === $config['source'] ? $config['pdf'] : $config['images'][0]['url'] ),
        );
    }
}
