<?php
/*
 * License: GPLv3
 * License URI: https://www.gnu.org/licenses/gpl.txt
 * Copyright 2012-2027 Jean-Sebastien Morisset (https://wpsso.com/)
 */

if ( ! defined( 'ABSPATH' ) ) {

	die( 'These aren\'t the droids you\'re looking for.' );
}

if ( ! defined( 'WPSSO_PLUGINDIR' ) ) {

	die( 'Do. Or do not. There is no try.' );
}

/*
 * Hooks the 'admin_head' action to output notices for WP/PHP config or version issues, pending updates, and timed notices (plugin
 * review and upsell). Loads the WpssoAdminHeadSuggest class to suggest enabling some settings or add-ons (depending on active
 * plugins found).
 */
if ( ! class_exists( 'WpssoAdminHead' ) ) {

	class WpssoAdminHead {

		private $p;	// Wpsso class object.

		/*
		 * Instantiated by WpssoAdmin->__construct().
		 */
		public function __construct( &$plugin ) {

			$this->p =& $plugin;	// Same as `$this->p = Wpsso::get_instance()`.

			if ( $this->p->debug->enabled ) {

				$this->p->debug->mark();
			}

			$doing_ajax = SucomUtilWP::doing_ajax();

			if ( ! $doing_ajax ) {

				require_once WPSSO_PLUGINDIR . 'lib/admin-head-suggest.php';

				new WpssoAdminHeadSuggest( $plugin );

				add_action( 'admin_head', array( $this, 'wp_config_check' ), -300 );
				add_action( 'admin_head', array( $this, 'wp_php_versions' ), -200 );	// Requires 'manage_options' capability.
				add_action( 'admin_head', array( $this, 'pending_updates' ), -100 );	// Requires 'update_plugins' capability.
				add_action( 'admin_head', array( $this->p->util, 'log_is_functions' ), 10 );
				add_action( 'admin_head', array( $this->p->util->cache, 'show_admin_notices' ), -1000 );
				add_action( 'admin_head', array( $this, 'timed_notices' ), 200 );	// Requires 'manage_options' capability.
			}
		}

		public function wp_config_check() {

			if ( $this->p->debug->enabled ) {

				$this->p->debug->mark();
			}

			$user_id = get_current_user_id();

			if ( ! $user_id ) {

				return;	// Stop here.

			} elseif ( ! current_user_can( 'manage_options' ) ) {

				return;	// Stop here.
			}

			global $wp_version;

			/*
			 * Skip if a previous config check for this WordPress version was successful.
			 */
			if ( $wp_version === get_option( WPSSO_WP_CONFIG_CHECK_NAME, $default = false ) ) {

				return;	// Stop here.
			}

			/*
			 * Check for a PHP variable in the WP_HOME constant value.
			 */
			if ( $file_path = SucomUtilWP::get_wp_config_file_path() ) {

				$stripped_php = SucomUtil::get_stripped_php( $file_path );

				if ( preg_match( '/define\( *[\'"]WP_HOME[\'"][^\)]*\$/', $stripped_php ) ) {

					$notice_key = 'notice-wp-config-php-variable-home';

					$notice_msg = $this->p->msgs->get( $notice_key );

					$this->p->notice->err( $notice_msg, $user_id, $notice_key );

					return;	// Stop here.
				}
			}

			/*
			 * Check for an IP address in the home URL value.
			 */
			$is_public = get_option( 'blog_public' );

			if ( $is_public ) {

				$home_url  = SucomUtilWP::raw_get_home_url();
				$home_host = wp_parse_url( $home_url, PHP_URL_HOST );

				if ( $home_host && filter_var( $home_host, FILTER_VALIDATE_IP ) ) {

					$general_settings_url = get_admin_url( $blog_id = null, 'options-general.php' );
					$reading_settings_url = get_admin_url( $blog_id = null, 'options-reading.php' );

					$notice_msg = sprintf( __( 'The WordPress <a href="%1$s">Search Engine Visibility</a> option is set to allow search engines and social sites to access this site, but your <a href="%2$s">Site Address URL</a> value is an IP address (%3$s).', 'wpsso' ), esc_url( $reading_settings_url ), esc_url( $general_settings_url ), esc_url( $home_url ) ) . ' ';

					$notice_msg .= __( 'Please update your Search Engine Visibility option to discourage search engines from indexing this site, or use a fully qualified domain name as your Site Address URL.', 'wpsso' );

					$notice_key = 'notice-wp-config-home-url-ip-address';

					$this->p->notice->warn( $notice_msg, $user_id, $notice_key );

					return;	// Stop here.
				}
			}

			/*
			 * Mark the config check for this WordPress version as successful.
			 */
			update_option( WPSSO_WP_CONFIG_CHECK_NAME, $wp_version, $autoload = false );
		}

		public function wp_php_versions() {

			if ( $this->p->debug->enabled ) {

				$this->p->debug->mark();
			}

			$user_id = get_current_user_id();

			if ( ! $user_id ) {

				return;	// Stop here.

			} elseif ( ! current_user_can( 'manage_options' ) ) {

				return;	// Stop here.
			}

			foreach ( array( 'wp', 'php' ) as $key ) {	// Static hard-coded array.

				if ( ! empty( WpssoConfig::$cf[ $key ] ) ) {	// Just in case.

					switch ( $key ) {

						case 'wp':

							global $wp_version;

							$app_version  = $wp_version;
							$dismiss_time = MONTH_IN_SECONDS;

							break;

						case 'php':

							$app_version  = phpversion();
							$dismiss_time = 3 * MONTH_IN_SECONDS;

							break;
					}

					if ( ! empty( WpssoConfig::$cf[ $key ][ 'rec_version' ] ) ) {	// Just in case.

						$rec_version = WpssoConfig::$cf[ $key ][ 'rec_version' ];

						if ( version_compare( $app_version, $rec_version, '<' ) ) {

							if ( ! empty( WpssoConfig::$cf[ $key ][ 'label' ] ) ) {	// Just in case.

								$app_label   = WpssoConfig::$cf[ $key ][ 'label' ];
								$version_url = ! empty( WpssoConfig::$cf[ $key ][ 'version_url' ] ) ?
									WpssoConfig::$cf[ $key ][ 'version_url' ] : '';

								$warn_msg = $this->p->msgs->get( 'notice-recommend-version', array(
									'app_label'   => WpssoConfig::$cf[ $key ][ 'label' ],
									'app_version' => $app_version,
									'rec_version' => $rec_version,
									'version_url' => $version_url,
								) );

								$notice_key = 'notice-recommend-version-' . $key . '-' . $rec_version;

								$this->p->notice->warn( $warn_msg, $user_id, $notice_key, $dismiss_time );
							}
						}
					}
				}
			}
		}

		/*
		 * Show a notice if there are pending WPSSO plugin updates and the user can update plugins.
		 */
		public function pending_updates() {

			if ( current_user_can( 'update_plugins' ) ) {

				$update_count = SucomPlugin::get_update_count( $plugin_prefix = 'wpsso' );

				if ( $update_count > 0 ) {

					$p_info        = $this->p->cf[ 'plugin' ][ 'wpsso' ];
					$p_name_transl = _x( $p_info[ 'name' ], 'plugin name', 'wpsso' );
					$notice_key    = 'pending-updates-for-wpsso-and-addons';
					$dismiss_time  = MONTH_IN_SECONDS;

					$notice_msg = sprintf( _n( 'There is <a href="%1$s">%2$d pending update for the %3$s plugin and its add-on(s)</a>.',
						'There are <a href="%1$s">%2$d pending updates for the %3$s plugin and its add-on(s)</a>.', $update_count, 'wpsso' ),
							self_admin_url( 'update-core.php' ), $update_count, $p_name_transl ) . ' ';

					$notice_msg .= _n( 'Please install this update at your earliest convenience.',
						'Please install these updates at your earliest convenience.', $update_count, 'wpsso' );

					$this->p->notice->inf( $notice_msg, null, $notice_key, $dismiss_time );
				}
			}
		}

		/*
		 * Show a single notice at a time.
		 */
		public function timed_notices() {

			$user_id = get_current_user_id();

			if ( $user_id && current_user_can( 'manage_options' ) ) {

				if ( ! $this->single_notice_review( $user_id ) ) {

					if ( ! $this->single_notice_upsell( $user_id ) ) {

						// Add more timed notices here as needed.
					}
				}
			}
		}

		/*
		 * This method is called by timed_notices() if WordPress can dismiss notices and the user can manage options.
		 *
		 * These private notice functions should return the number of notices shown.
		 */
		private function single_notice_review( $user_id = null ) {

			$user_id        = null === $user_id ? get_current_user_id() : $user_id;
			$ext_reg        = $this->p->util->reg->get_ext_reg();
			$week_ago_secs  = time() - ( 1 * WEEK_IN_SECONDS );
			$dismiss_time   = true;					// Allow the notice to be dismissed forever.
			$cache_md5_pre  = 'wpsso_';
			$cache_exp_secs = DAY_IN_SECONDS;			// Use the transient cache to show only one notice per day.
			$cache_salt     = __METHOD__ . '(user_id:' . $user_id . ')';
			$cache_id       = $cache_md5_pre . md5( $cache_salt );
			$showing_ext    = get_transient( $cache_id );		// Returns an empty string or the $notice_key value.

			foreach ( $this->p->cf[ 'plugin' ] as $ext => $ext_info ) {

				$notice_key = 'timed-notice-' . $ext . '-plugin-review';

				if ( empty( $ext_info[ 'name' ] ) ) {	// Just in case.

					continue;

				/*
				 * Make sure the plugin is installed (ie. it has a version number).
				 */
				} elseif ( empty( $ext_info[ 'version' ] ) ) {

					continue;	// Get the next plugin.

				/*
				 * Make sure we have wordpress.org review URL.
				 */
				} elseif ( empty( $ext_info[ 'url' ][ 'review' ] ) ) {

					continue;	// Get the next plugin.

				/*
				 * The user has already dismissed this notice.
				 */
				} elseif ( $this->p->notice->is_dismissed( $notice_key, $user_id ) ) {

					continue;	// Get the next plugin.

				/*
				 * Make sure we have an activation time.
				 */
				} elseif ( empty( $ext_reg[ $ext . '_activate_time' ] ) ) {

					continue;	// Get the next plugin.

				/*
				 * Activated less than a week ago.
				 */
				} elseif ( $ext_reg[ $ext . '_activate_time' ] > $week_ago_secs ) {

					continue;	// Get the next plugin.

				/*
				 * Make sure we only show this single notice for the next day.
				 */
				} elseif ( empty( $showing_ext ) || $showing_ext === '1' ) {

					set_transient( $cache_id, $notice_key, $cache_exp_secs );

				/*
				 * We're not showing this plugin right now.
				 */
				} elseif ( $showing_ext !== $notice_key ) {

					continue;	// Get the next plugin.
				}

				$form                = $this->p->admin->get_form_object( $menu_ext = 'wpsso' );	// Return and maybe set/reset the WpssoAdmin->form value.
				$ext_name_transl     = _x( $ext_info[ 'name' ], 'plugin name', 'wpsso' );
				$activated_ago       = human_time_diff( time(), $ext_reg[ $ext . '_activate_time' ] );
				$ext_type_transl     = WpssoConfig::get_ext_type_transl( $ext );
				$wp_plugin_link      = '<a href="' . esc_url( $ext_info[ 'url' ][ 'home' ] ) . '">' . $ext_name_transl . '</a>';

				/*
				 * Rate plugin action button.
				 *
				 * Note that SucomForm->get_button() uses SucomUtil::esc_url_encode() to escape URLs for JS.
				 */
				$rate_plugin_label   = sprintf( __( 'Rate the %1$s %2$s', 'wpsso' ), $ext_info[ 'short' ], $ext_type_transl );
				$rate_plugin_clicked = '<p>' . __( 'Thank you!', 'wpsso' ) . '</p>';
				$rate_plugin_button  = '<div class="notice-single-button">' . $form->get_button( $rate_plugin_label, 'button-primary dismiss-on-click',
					'', $ext_info[ 'url' ][ 'review' ], true, false, array( 'dismiss-msg' => $rate_plugin_clicked ) ) . '</div>';

				/*
				 * Already rated action button.
				 *
				 * Note that SucomForm->get_button() uses SucomUtil::esc_url_encode() to escape URLs for JS.
				 */
				$already_rated_label   = sprintf( __( 'I\'ve already rated the %2$s', 'wpsso' ), $ext_info[ 'short' ], $ext_type_transl );
				$already_rated_clicked = '<p>' . __( 'Thank you!', 'wpsso' ) . '</p>';
				$already_rated_button  = '<div class="notice-single-button">' . $form->get_button( $already_rated_label, 'button-secondary dismiss-on-click',
					'', '', false, false, array( 'dismiss-msg' => $already_rated_clicked ) ) . '</div>';

				/*
				 * The notice message.
				 */
				$notice_msg = '<div style="display:table-cell;">';
				$notice_msg .= '<p style="margin-right:30px;">' . $this->p->admin->get_ext_img_icon( $ext ) . '</p>';
				$notice_msg .= '</div>';
				$notice_msg .= '<div style="display:table-cell;vertical-align:top;">';
				$notice_msg .= '<p><strong>';

				// translators: %1$s is the plugin name, %2$s is the plugin type (ie. "plugin" or "add-on"), and %3$s is a measure of time.
				$notice_msg .= sprintf( __( 'The %1$s %2$s was activated %3$s ago.', 'wpsso' ),
					$wp_plugin_link, $ext_type_transl, $activated_ago ) . ' ';

				$notice_msg .= '</strong></p><p>';

				// translators: %1$s is the plugin type (ie. "plugin" or "add-on").
				$notice_msg .= sprintf( __( 'Please encourage your %1$s %2$s developers by rating the %2$s.', 'wpsso' ),
					$wp_plugin_link, $ext_type_transl ) . ' ';

				$notice_msg .= '</p><p>';

				// translators: %1$s is the plugin type (ie. "plugin" or "add-on").
				$notice_msg .= sprintf( __( 'It only takes a moment, and it really does encourage us to keep improving the %1$s.', 'wpsso' ),
					$ext_type_transl ) . ' ' . convert_smilies( ':-)' ) . ' ';

				$notice_msg .= '</p>';
				$notice_msg .= '<div class="notice-actions">';
				$notice_msg .= $rate_plugin_button . $already_rated_button;
				$notice_msg .= '</div>';
				$notice_msg .= '</div>';

				$this->p->notice->nag( $notice_msg, $user_id, $notice_key, $dismiss_time );

				return 1;	// Show only one notice at a time.
			}

			return 0;
		}

		/*
		 * This method is called by timed_notices() if WordPress can dismiss notices and the user can manage options.
		 *
		 * These private notice functions should return the number of notices shown.
		 */
		private function single_notice_upsell( $user_id = null ) {

			/*
			 * WpssoUtil->get_pkg_info() returns a multi-dimensional array of known keys (for WPSSO Core and all its
			 * add-ons) based on the static Wpsso::$cf array.
			 */
			$pkg_info = $this->p->util->get_pkg_info();	// Uses a local cache.

			if ( ! empty( $pkg_info[ 'wpsso' ][ 'pdir' ] ) ) {

				return 0;
			}

			$user_id         = null === $user_id ? get_current_user_id() : $user_id;
			$ext_reg         = $this->p->util->reg->get_ext_reg();
			$months_ago_secs = time() - ( 2 * MONTH_IN_SECONDS );
			$notice_key      = 'timed-notice-wpsso-pro-purchase-notice';

			if ( empty( $ext_reg[ 'wpsso_install_time' ] ) || $ext_reg[ 'wpsso_install_time' ] > $months_ago_secs ) {

				return 0;

			} elseif ( $this->p->notice->is_dismissed( $notice_key, $user_id ) ) {

				return 0;
			}

			$form            = $this->p->admin->get_form_object( $menu_ext = 'wpsso' );	// Return and maybe set/reset the WpssoAdmin->form value.
			$p_info          = $this->p->cf[ 'plugin' ][ 'wpsso' ];
			$p_name_transl   = _x( $p_info[ 'name' ], 'plugin name', 'wpsso' );
			$p_purchase_url  = $p_info[ 'url' ][ 'purchase' ];
			$wp_plugin_link  = '<a href="' . esc_url( $p_info[ 'url' ][ 'home' ] ) . '">' . $p_name_transl . '</a>';
			$pkg_pro_transl  = _x( $this->p->cf[ 'packages' ][ 'pro' ], 'package name', 'wpsso' );
			$pkg_std_transl  = _x( $this->p->cf[ 'packages' ][ 'std' ], 'package name', 'wpsso' );
			$dismiss_time    = true;	// Allow the notice to be dismissed forever.
			$installed_ago   = human_time_diff( time(), $ext_reg[ 'wpsso_install_time' ] );
			$ext_type_transl = WpssoConfig::get_ext_type_transl( 'wpsso' );

			/*
			 * The action buttons.
			 *
			 * Note that SucomForm->get_button() uses SucomUtil::esc_url_encode() to escape URLs for JS.
			 */
			$purchase_label   = sprintf( __( 'View the %s edition prices', 'wpsso' ), $pkg_pro_transl );
			$purchase_clicked = '<p>' . sprintf( __( 'Thank you for supporting the continued development of %s.', 'wpsso' ), $p_name_transl ) . '</p>';
			$purchase_button  = '<div class="notice-single-button">' . $form->get_button( $purchase_label, 'button-primary dismiss-on-click',
				'', $p_purchase_url, true, false, array( 'dismiss-msg' => $purchase_clicked ) ) . '</div>';

			$no_thanks_label   = sprintf( __( 'I\'ll stay with the %s edition', 'wpsso' ), $pkg_std_transl );
			$no_thanks_clicked = '<p>' . sprintf( __( 'Please consider supporting the development of %s in the future.', 'wpsso' ), $p_name_transl ) . ' ' .
				__( 'Thank you.', 'wpsso' ) . '</p>';
			$no_thanks_button  = '<div class="notice-single-button">' . $form->get_button( $no_thanks_label, 'button-secondary dismiss-on-click',
				'', '', false, false, array( 'dismiss-msg' => $no_thanks_clicked ) ) . '</div>';

			/*
			 * The notice message.
			 */
			$notice_msg = '<div style="display:table-cell;">';
			$notice_msg .= '<p style="margin-right:30px;">' . $this->p->admin->get_ext_img_icon( 'wpsso' ) . '</p>';
			$notice_msg .= '</div>';
			$notice_msg .= '<div style="display:table-cell;vertical-align:top;">';
			$notice_msg .= '<p><strong>';

			// translators: %1$s is the plugin name, %2$s is the plugin type (ie. "plugin" or "add-on"), and %3$s is a measure of time.
			$notice_msg .= sprintf( __( 'The %1$s %2$s was installed %3$s ago.', 'wpsso' ),
				$wp_plugin_link, $ext_type_transl, $installed_ago ) . ' ';

			$notice_msg .= '</strong></p><p>';

			$notice_msg .= sprintf( __( 'Have you thought about purchasing the %s edition?', 'wpsso' ), $pkg_pro_transl ) . ' ';

			$notice_msg .= sprintf( __( 'The %s edition includes loads of extra features!', 'wpsso' ), $pkg_pro_transl ) . ' ';

			$notice_msg .= convert_smilies( ':-)' ) . ' ';

			$notice_msg .= '</p>';
			$notice_msg .= '<div class="notice-actions">';
			$notice_msg .= $purchase_button . $no_thanks_button;
			$notice_msg .= '</div>';
			$notice_msg .= '</div>';

			$this->p->notice->nag( $notice_msg, $user_id, $notice_key, $dismiss_time );

			return 1;
		}
	}
}
