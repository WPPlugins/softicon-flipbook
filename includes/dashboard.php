<?php
namespace ALFB_Flipbook;
if ( !defined('ABSPATH') ) { exit;}

// the Flipbook admin page; src/dashboard (React) draws it from config(), Pro adds its own tabs in PHP
class dashboard {

    const PAGE     = 'softicon-flipbook';
    const PLAYLIST = 'https://www.youtube.com/playlist?list=PLJEAefIarF4g';
    const CACHE    = 'alfb_freemius';
    // the review request: when a published flipbook was first seen, and the person's answer
    const REVIEW   = 'alfb_review';

    public function __construct()
    {
        add_action('admin_menu', array( $this, 'menu' ), 9); // before WordPress adds All Flipbooks under it
        add_action('admin_enqueue_scripts', array( $this, 'enqueue_assets' ));
        add_filter('plugin_action_links_' . plugin_basename( ALFB_PLUGIN_PATH . 'softicon-flipbook.php' ), array( $this, 'action_links' ));
        add_filter('plugin_row_meta', array( $this, 'row_meta' ), 10, 2);
    }

    public static function is_pro() {
        return defined( 'ALFB_IS_PRO' ) && ALFB_IS_PRO;
    }

    // SoftIcon Flipbook Pro installed without an active license: its features are locked and Pricing shows again
    public static function locked() {
        return self::is_pro() && (bool) apply_filters( 'alfb_pro_locked', false );
    }

    // the Freemius product id and public key, from fs lite (free) or the Freemius SDK (Pro)
    private static function product() {
        $fs = function_exists( 'alfb_fs' ) ? alfb_fs() : null;
        if ( $fs && method_exists( $fs, 'public_key' ) ) {
            return array( (string) $fs->id(), $fs->public_key() );
        }
        if ( $fs && method_exists( $fs, 'get_public_key' ) ) {
            return array( (string) $fs->get_id(), $fs->get_public_key() );
        }
        return null;
    }

    // the public plans and prices; fs lite reads them in the free plugin, the Freemius SDK's plugin scope in Pro
    private static function fetch_pricing() {
        $fs = function_exists( 'alfb_fs' ) ? alfb_fs() : null;
        if ( $fs && method_exists( $fs, 'pricing' ) ) {
            return $fs->pricing();
        }
        if ( $fs && method_exists( $fs, 'get_api_plugin_scope' ) ) {
            $result = $fs->get_api_plugin_scope()->get( 'pricing.json' );
            return is_object( $result ) && isset( $result->plans ) && is_array( $result->plans ) ? $result : null;
        }
        return null;
    }

    // the tutorials; a click plays one in a popup on the dashboard. Free shows what Pro adds in one video, Pro each Pro feature
    public static function videos() {
        $videos = array(
            'https://www.youtube.com/watch?v=5geq69DXoN8' => __('Overview in one minute', 'softicon-flipbook'),
            'https://www.youtube.com/watch?v=KGP_xpi8NGo' => __('Add a flipbook', 'softicon-flipbook'),
            'https://www.youtube.com/watch?v=XBJuUV9HpkA' => __('Lightbox: covers that open a popup', 'softicon-flipbook'),
            'https://www.youtube.com/watch?v=qqQeZQkX5ms' => __('Hardcover design', 'softicon-flipbook'),
            'https://www.youtube.com/watch?v=1J7wCaUvugc' => __('Reading features', 'softicon-flipbook'),
            'https://www.youtube.com/watch?v=A_lgGx9x3Ew' => __('What\'s new: every new option, step by step', 'softicon-flipbook'),
            'https://www.youtube.com/watch?v=9o7efHaG-YM' => __('What\'s new in 30 seconds', 'softicon-flipbook'),
            'https://www.youtube.com/watch?v=H9IxgIocY68' => __('Every setting explained', 'softicon-flipbook'),
            'https://www.youtube.com/watch?v=slQlR4GTghg' => __('Shortcode: the Classic Editor and Elementor', 'softicon-flipbook'),
            'https://www.youtube.com/watch?v=bkuMUupI92Y' => __('Autoplay', 'softicon-flipbook'),
            'https://www.youtube.com/watch?v=MzZs4jJInFA' => __('Right to left and fullscreen on phones', 'softicon-flipbook'),
            'https://www.youtube.com/watch?v=LtCj7-J2qXI' => __('Pro: every Pro feature in one minute', 'softicon-flipbook'),
            'https://www.youtube.com/watch?v=esGMJ8md4HA' => __('Pro: the Room shelf', 'softicon-flipbook'),
            'https://www.youtube.com/watch?v=GFwM7UV59NA' => __('The plugin in 12 languages', 'softicon-flipbook'),
            'https://www.youtube.com/watch?v=VgHloxZaF0w' => __('Pro: PDFs from Google Drive', 'softicon-flipbook'),
            'https://www.youtube.com/watch?v=pznoAE3-JzQ' => __('Pro: the book in each reader\'s language', 'softicon-flipbook'),
        );
        if ( self::is_pro() ) {
            $videos += array(
                'https://www.youtube.com/watch?v=9UY2KNYzkGk' => __('Pro: a shelf of books', 'softicon-flipbook'),
                'https://www.youtube.com/watch?v=fS5RMGkPQXk' => __('Pro: page buttons', 'softicon-flipbook'),
                'https://www.youtube.com/watch?v=GxbrW_pyAdA' => __('Pro: lead capture', 'softicon-flipbook'),
                'https://www.youtube.com/watch?v=5UNgRO22s_Q' => __('Pro: protection and password', 'softicon-flipbook'),
                'https://www.youtube.com/watch?v=D7WiNswbHi8' => __('Pro: hotspots', 'softicon-flipbook'),
                'https://www.youtube.com/watch?v=iOr2NJ0yaAA' => __('Pro: branding', 'softicon-flipbook'),
                'https://www.youtube.com/watch?v=ET4JXhOO-2s' => __('Pro: reading analytics', 'softicon-flipbook'),
                'https://www.youtube.com/watch?v=BGlS_IKKagM' => __('Pro: each post\'s own PDF (Meta Box, ACF)', 'softicon-flipbook'),
                'https://www.youtube.com/watch?v=4-D5HxqV1yg' => __('Pro: bookmarks and selectable text', 'softicon-flipbook'),
            );
        }
        return $videos;
    }

    /* ----- plans, features and prices, all set in Freemius ----- */

    // kept for 12 hours (1 hour after a failed read); $fetch false only reads what is kept, for the editor
    public static function freemius( $fetch = true ) {
        $data = get_transient( self::CACHE );
        if ( false === $data && $fetch && ( ! self::is_pro() || self::locked() ) ) {
            $data = self::parse( self::fetch_pricing() );
            // no paid plan yet (plans not released in Freemius): ask again within the hour
            set_transient( self::CACHE, $data, $data['error'] || ! $data['pro'] ? HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS );
        }
        return is_array( $data ) ? $data : self::parse( false );
    }

    // the free plan's features, and the first paid plan with its features and prices
    private static function parse( $result ) {
        $data = array( 'error' => ! is_object( $result ), 'free' => array(), 'pro' => null, 'money_back' => 0 );
        if ( ! is_object( $result ) ) {
            return $data;
        }
        $data['money_back'] = isset( $result->plugin->money_back_period ) ? absint( $result->plugin->money_back_period ) : 0;

        foreach ( $result->plans as $plan ) {
            $features = array();
            foreach ( isset( $plan->features ) && is_array( $plan->features ) ? $plan->features : array() as $feature ) {
                if ( ! empty( $feature->title ) ) {
                    $features[] = array(
                        'title'    => sanitize_text_field( $feature->title ),
                        'text'     => isset( $feature->description ) ? sanitize_text_field( $feature->description ) : '',
                        'featured' => ! empty( $feature->is_featured ),
                    );
                }
            }

            $prices = array();
            foreach ( isset( $plan->pricing ) && is_array( $plan->pricing ) ? $plan->pricing : array() as $price ) {
                foreach ( array( 'lifetime', 'annual', 'monthly' ) as $cycle ) {
                    if ( isset( $price->{ $cycle . '_price' } ) && is_numeric( $price->{ $cycle . '_price' } ) ) {
                        $prices[] = array(
                            'licenses' => empty( $price->licenses ) ? 'unlimited' : absint( $price->licenses ),
                            'price'    => (float) $price->{ $cycle . '_price' },
                            'cycle'    => $cycle,
                            'currency' => isset( $price->currency ) ? sanitize_key( $price->currency ) : 'usd',
                        );
                        break;
                    }
                }
            }

            if ( $prices && null === $data['pro'] ) {
                // fewest sites first, unlimited last
                usort( $prices, function ( $a, $b ) {
                    $a = 'unlimited' === $a['licenses'] ? PHP_INT_MAX : $a['licenses'];
                    $b = 'unlimited' === $b['licenses'] ? PHP_INT_MAX : $b['licenses'];
                    return $a - $b;
                } );
                $data['pro'] = array(
                    'id'       => isset( $plan->id ) ? absint( $plan->id ) : 0,
                    'title'    => isset( $plan->title ) ? sanitize_text_field( $plan->title ) : '',
                    'text'     => isset( $plan->description ) ? sanitize_text_field( $plan->description ) : '',
                    'features' => $features,
                    'prices'   => $prices,
                    // the free trial set in Freemius: its days (0: none), and whether it asks for a card first
                    'trial'      => isset( $plan->trial_period ) ? absint( $plan->trial_period ) : 0,
                    'trial_card' => ! empty( $plan->is_require_subscription ),
                );
            } elseif ( ! $prices && isset( $plan->name ) && 'free' === $plan->name ) {
                $data['free'] = $features;
            }
        }
        return $data;
    }

    // the Pro features the free plan does not have
    public static function pro_only( $data ) {
        if ( ! $data['pro'] ) {
            return array();
        }
        $free = array_map( 'strtolower', wp_list_pluck( $data['free'], 'title' ) );
        return array_values( array_filter( $data['pro']['features'], function ( $feature ) use ( $free ) {
            return ! in_array( strtolower( $feature['title'] ), $free, true );
        } ) );
    }


    // the dashboard is one page; each tab is a #/route in it
    public static function url( $tab = '' ) {
        return admin_url( 'admin.php?page=' . self::PAGE ) . ( $tab ? '#/' . $tab : '' );
    }

    public function menu() {
        add_menu_page(
            __('SoftIcon Flipbook', 'softicon-flipbook'),
            __('Flipbook', 'softicon-flipbook'),
            'manage_options',
            self::PAGE,
            array( $this, 'render' ),
            'dashicons-book-alt',
            58
        );
        // with All Flipbooks under it (includes/shortcode.php) the menu needs its own first item
        add_submenu_page( self::PAGE, __('SoftIcon Flipbook', 'softicon-flipbook'), __('Dashboard', 'softicon-flipbook'), 'manage_options', self::PAGE, array( $this, 'render' ) );
    }

    public function action_links( $links ) {
        array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__('Dashboard', 'softicon-flipbook') . '</a>' );
        if ( ! self::is_pro() ) {
            $links[] = '<a href="' . esc_url( self::url( 'compare' ) ) . '" style="color:#b45309;font-weight:600">' . esc_html__('Free vs Pro', 'softicon-flipbook') . '</a>';
        }
        return $links;
    }

    public function row_meta( $links, $file ) {
        if ( plugin_basename( ALFB_PLUGIN_PATH . 'softicon-flipbook.php' ) === $file ) {
            $links[] = '<a href="' . esc_url( self::url( 'videos' ) ) . '">' . esc_html__('Video tutorials', 'softicon-flipbook') . '</a>';
        }
        return $links;
    }

    // a new file gets a new URL, so a browser never keeps an old copy after an update
    public static function version( $file ) {
        $time = file_exists( ALFB_PLUGIN_PATH . $file ) ? filemtime( ALFB_PLUGIN_PATH . $file ) : false;
        return $time ? ALFB_PLUGIN_VERSION . '.' . $time : ALFB_PLUGIN_VERSION;
    }

    public function enqueue_assets( $hook ) {
        if ( 'toplevel_page_' . self::PAGE !== $hook ) {
            return;
        }
        wp_enqueue_style( 'alfb-dashboard', ALFB_PLUGIN_URL . 'assets/css/dashboard.css', array(), self::version( 'assets/css/dashboard.css' ) );
        $script = file_exists( ALFB_PLUGIN_PATH . 'build/dashboard.asset.php' ) ? require ALFB_PLUGIN_PATH . 'build/dashboard.asset.php' : array( 'dependencies' => array(), 'version' => ALFB_PLUGIN_VERSION );
        wp_enqueue_script( 'alfb-dashboard', ALFB_PLUGIN_URL . 'build/dashboard.js', $script['dependencies'], $script['version'], true );
        wp_set_script_translations( 'alfb-dashboard', 'softicon-flipbook', ALFB_PLUGIN_PATH . 'languages' );
        wp_add_inline_script( 'alfb-dashboard', 'window.alfbDashboard = ' . wp_json_encode( self::config() ) . ';', 'before' );
        // the demos are real flipbooks, drawn by src/dashboard/Demos.js
        wp_enqueue_style( generate_block_asset_handle( 'softicon/flipbook', 'style' ) );
        wp_enqueue_script( generate_block_asset_handle( 'softicon/flipbook', 'viewScript' ) );
        // add-ons enqueue their tabs here; a script that adds tabs makes itself a dependency of alfb-dashboard
        do_action( 'alfb_dashboard_assets' );
    }

    // tabs shown as one in the header, with a menu beside their pages (src/dashboard/App.js)
    public static function groups() {
        $item = function ( $key, $icon, $label, $text ) {
            return array( 'key' => $key, 'icon' => $icon, 'label' => $label, 'text' => $text );
        };
        return array( array( 'key' => 'manage', 'label' => __('Manage', 'softicon-flipbook'), 'items' => array(
            $item( 'analytics', 'chart-bar', __('Analytics', 'softicon-flipbook'), __('Opens and pages read', 'softicon-flipbook') ),
            $item( 'leads', 'email-alt', __('Leads', 'softicon-flipbook'), __('Emails from your readers', 'softicon-flipbook') ),
            $item( 'defaults', 'admin-appearance', __('Defaults', 'softicon-flipbook'), __('One look for every book', 'softicon-flipbook') ),
            $item( 'settings', 'admin-generic', __('Settings', 'softicon-flipbook'), __('Analytics and lead emails', 'softicon-flipbook') ),
        ) ) );
    }

    // the tab names; their content is React (src/dashboard), Pro adds its own through the alfb.dashboard.tabs JS filter
    public static function tabs() {
        $tabs = array(
            'welcome' => __('Welcome', 'softicon-flipbook'),
            'demos'   => __('Demos', 'softicon-flipbook'),
        );
        // the Pro pages, under Manage (self::groups()); the free plugin shows what each one does
        if ( ! self::is_pro() ) {
            foreach ( self::groups()[0]['items'] as $item ) {
                $tabs[ $item['key'] ] = $item['label'];
            }
        }
        if ( ! self::is_pro() || self::locked() ) {
            $tabs['pricing'] = __('Pricing', 'softicon-flipbook');
            $tabs['compare'] = __('Free vs Pro', 'softicon-flipbook');
        }
        $tabs['help'] = __('Help', 'softicon-flipbook');
        return apply_filters( 'alfb_dashboard_tabs', $tabs );
    }

    // a tab placed just before Help
    public static function before_help( $tabs, $key, $label ) {
        $at = array_search( 'help', array_keys( $tabs ), true );
        $at = false === $at ? count( $tabs ) : $at;
        return array_slice( $tabs, 0, $at, true ) + array( $key => $label ) + array_slice( $tabs, $at, null, true );
    }

    private static function config() {
        $tabs = array();
        foreach ( self::tabs() as $key => $label ) {
            $tabs[] = array( 'key' => $key, 'label' => $label );
        }
        $videos = array();
        foreach ( self::videos() as $url => $title ) {
            $videos[] = array( 'url' => $url, 'title' => $title );
        }
        $config = array(
            'tabs'    => $tabs,
            'pro'     => self::is_pro(),
            'version' => ALFB_PLUGIN_VERSION,
            'icon'    => ALFB_PLUGIN_URL . 'assets/images/icon-128x128.png',
            'videos'  => $videos,
            'notice'  => method_exists( alfb_fs(), 'notice' ) ? alfb_fs()->notice() : null,
            'review'  => self::review(),
            // Pro without a license: these tabs open the "this is a Pro feature" popup instead
            'locked'     => self::locked(),
            'lockedTabs' => self::locked() ? array_values( (array) apply_filters( 'alfb_dashboard_locked_tabs', array() ) ) : array(),
            'activate'   => self::locked() ? esc_url_raw( (string) apply_filters( 'alfb_activate_url', '' ) ) : '',
            'urls'    => array(
                // a new page that starts with a flipbook of the demo PDF (src/index.js)
                'newPage'  => admin_url( 'post-new.php?post_type=page&alfb_start=1' ),
                // the sample PDFs the Demos tab shows
                'demo'     => ALFB_PLUGIN_URL . 'assets/demo/',
                'playlist' => self::PLAYLIST,
            ),
            'start'   => self::start(),
            'more'    => self::more(),
            'groups'  => self::groups(),
            // the Help tab's "Your site details", copied into a support ticket (only copied, never sent)
            'site'    => array( 'wp' => get_bloginfo( 'version' ), 'php' => PHP_VERSION, 'theme' => wp_get_theme()->get( 'Name' ) ),
        );
        return apply_filters( 'alfb_dashboard_config', $config );
    }

    // More from SoftIcon on the Welcome tab (src/dashboard/Welcome.js): Document Viewer, with the next step for this site:
    // open it when it is on, activate it when it is installed, else install it (or its WordPress.org page without the right)
    private static function more() {
        $file = 'softicon-document-viewer/softicon-document-viewer.php';
        $page = 'https://wordpress.org/plugins/softicon-document-viewer/';
        if ( defined( 'ALDV_PLUGIN_VERSION' ) ) {
            $state = 'active';
            $url   = current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=softicon-document-viewer' ) : $page;
        } elseif ( file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
            $state = 'installed';
            // a raw url for React (wp_nonce_url() would give &amp;)
            $url   = current_user_can( 'activate_plugin', $file ) ? admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $file ) . '&_wpnonce=' . wp_create_nonce( 'activate-plugin_' . $file ) ) : $page;
        } else {
            $state = 'none';
            $url   = current_user_can( 'install_plugins' ) ? admin_url( 'plugin-install.php?s=softicon-document-viewer&tab=search&type=term' ) : $page;
        }
        return array(
            'state' => $state,
            'url'   => $url,
            'page'  => $page,
            'icon'  => ALFB_PLUGIN_URL . 'assets/images/document-viewer-128x128.png',
        );
    }

    // Getting started (src/dashboard/GettingStarted.js): the editors on this site, and the newest flipbooks with their shortcodes
    private static function start() {
        $books = array();
        foreach ( get_posts( array(
            'post_type'        => shortcode::TYPE,
            'post_status'      => 'publish',
            'numberposts'      => 5,
            'orderby'          => 'modified',
            'suppress_filters' => false,
        ) ) as $book ) {
            // plain text for React, which escapes it: get_the_title() turns & into &#038;
            $title   = html_entity_decode( wp_strip_all_tags( get_the_title( $book ) ), ENT_QUOTES, 'UTF-8' );
            $books[] = array(
                'id'    => (int) $book->ID,
                'title' => '' !== $title ? $title : __('(no title)', 'softicon-flipbook'),
                'edit'  => (string) get_edit_post_link( $book->ID, 'raw' ),
            );
        }
        $count = wp_count_posts( shortcode::TYPE );
        return array(
            'books'      => $books,
            'total'      => isset( $count->publish ) ? (int) $count->publish : 0,
            'newBook'    => admin_url( 'post-new.php?post_type=' . shortcode::TYPE ),
            'allBooks'   => admin_url( 'edit.php?post_type=' . shortcode::TYPE ),
            'elementor'  => did_action( 'elementor/loaded' ) > 0,
            'classic'    => class_exists( 'Classic_Editor' ),
            'blockTheme' => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
            'siteEditor' => admin_url( 'site-editor.php' ),
        );
    }

    // registered on every request (REST calls are not admin pages), see softicon-flipbook.php
    public static function routes() {
        $admin = function () {
            return current_user_can( 'manage_options' );
        };
        register_rest_route( 'alfb/v1', '/dashboard/plans', array(
            'methods'             => 'GET',
            'callback'            => array( __CLASS__, 'plans' ),
            'permission_callback' => $admin,
        ) );
        register_rest_route( 'alfb/v1', '/dashboard/review', array(
            'methods'             => 'POST',
            'callback'            => array( __CLASS__, 'review_answer' ),
            'permission_callback' => $admin,
            'args'                => array(
                'answer' => array( 'required' => true, 'enum' => array( 'later', 'done' ) ),
            ),
        ) );
    }

    // a short review request on this dashboard only: 3 days after a published flipbook is first seen, until
    // the person reviews, says they did, or asks again later (30 days)
    public static function review() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return null;
        }
        $review = wp_parse_args( get_option( self::REVIEW, array() ), array( 'since' => 0, 'checked' => 0, 'later' => 0, 'done' => false ) );
        if ( $review['done'] || $review['later'] > time() ) {
            return null;
        }
        // a published page or post with the block, looked for at most once a day until one is found
        if ( ! $review['since'] && $review['checked'] < time() - DAY_IN_SECONDS ) {
            $found = new \WP_Query( array(
                'post_type'      => 'any',
                'post_status'    => 'publish',
                's'              => 'wp:softicon/flipbook',
                'sentence'       => true,
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'no_found_rows'  => true,
            ) );
            $review['checked'] = time();
            $review['since']   = $found->posts ? time() : 0;
            update_option( self::REVIEW, $review, false );
        }
        if ( ! $review['since'] || $review['since'] > time() - 3 * DAY_IN_SECONDS ) {
            return null;
        }
        return array( 'url' => 'https://wordpress.org/support/plugin/softicon-flipbook/reviews/#new-post' );
    }

    public static function review_answer( $request ) {
        $review = wp_parse_args( get_option( self::REVIEW, array() ), array( 'since' => 0, 'checked' => 0, 'later' => 0, 'done' => false ) );
        if ( 'done' === $request->get_param( 'answer' ) ) {
            $review['done'] = true;
        } else {
            $review['later'] = time() + 30 * DAY_IN_SECONDS;
        }
        update_option( self::REVIEW, $review, false );
        return rest_ensure_response( array( 'ok' => true ) );
    }

    // the Pricing and Free vs Pro tabs: the plans from Freemius and what the checkout needs;
    // ?cached=1 only reads what is kept and never asks Freemius
    public static function plans( $request = null ) {
        $data             = self::freemius( ! ( $request && $request->get_param( 'cached' ) ) );
        $data['pro_only'] = self::pro_only( $data );
        $product          = ( self::is_pro() && ! self::locked() ) ? null : self::product();
        $data['checkout'] = ! $product ? null : array(
            'product' => $product[0],
            'key'     => $product[1],
            // no image: the checkout shows the product icon set in Freemius (a remote image address is not
            // allowed in a WordPress.org plugin, and the site's own address is not sent)
            'base'    => 'https://checkout.freemius.com/plugin/' . $product[0] . '/',
            'coupon'  => black_friday::coupon(),
            // the percent off, for the sale prices on the cards
            'off'     => black_friday::coupon() ? (int) black_friday::OFF : 0,
            // the sale's name, beside the percent off
            'sale'    => black_friday::coupon() ? black_friday::label() : '',
        );
        return rest_ensure_response( $data );
    }

    // React draws the whole page into #alfb-dashboard
    public function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        ?>
        <div class="wrap alfb-dash-notices">
            <h1 class="screen-reader-text"><?php echo esc_html( self::is_pro() ? __('SoftIcon Flipbook Pro', 'softicon-flipbook') : __('SoftIcon Flipbook', 'softicon-flipbook') ); ?></h1>
            <hr class="wp-header-end">
        </div>
        <div id="alfb-dashboard" class="alfb-dash">
            <noscript><p><?php esc_html_e('The Flipbook dashboard needs JavaScript.', 'softicon-flipbook'); ?></p></noscript>
        </div>
        <?php
    }
}
