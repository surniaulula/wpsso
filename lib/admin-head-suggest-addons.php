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

if ( ! class_exists( 'WpssoAdminHeadSuggestAddons' ) ) {

	class WpssoAdminHeadSuggestAddons {

		private $p;	// Wpsso class object.

		/*
		 * Instantiated by WpssoAdminHeadSuggest->__construct().
		 */
		public function __construct( &$plugin ) {

			$this->p =& $plugin;	// Same as `$this->p = Wpsso::get_instance()`.
		}

		public function suggest( $suggest_max = 2 ) {

			if ( $this->p->debug->enabled ) {

				$this->p->debug->log_args( array(
					'suggest_max' => $suggest_max,
				) );
			}

			if ( $suggest_max <= 0 ) {	// Optimize and return early.

				return 0;
			}

			$suggested = 0;

			/*
			 * Suggest update manager, woocommerce, sitemaps addons, in that order.
			 */
			foreach ( array( 'update_manager', 'woocommerce', 'sitemaps' ) as $suffix ) {

				$methodname = 'suggest_addons_' . $suffix;
				$suggested  += $this->$methodname( $suggest_max - $suggested );

				if ( $this->p->debug->enabled ) {

					$this->p->debug->log( $methodname . ' suggested = ' . $suggested );
				}

				if ( $suggested >= $suggest_max ) {

					break;
				}
			}

			if ( $this->p->debug->enabled ) {

				$this->p->debug->log( 'return suggested = ' . $suggested );
			}

			return $suggested;
		}

		/*
		 * Check for the Update Manager add-on, which is required to update Pro / Premium plugins.
		 */
		private function suggest_addons_update_manager( $suggest_max ) {

			/*
			 * WpssoUtil->get_pkg_info() returns a multi-dimensional array of known keys (for WPSSO Core and all its
			 * add-ons) based on the static Wpsso::$cf array.
			 */
			$pkg_info  = $this->p->util->get_pkg_info();	// Uses a local cache.
			$suggested = 0;

			if ( ! isset( $this->p->cf[ 'plugin' ][ 'wpssoum' ] ) ) {	// Always available, but just in case.

				return $suggested;
			}

			$um_info   = $this->p->cf[ 'plugin' ][ 'wpssoum' ];
			$have_tid  = false;

			foreach ( $this->p->cf[ 'plugin' ] as $ext => $ext_info ) {

				if ( empty( $ext_info[ 'base' ] ) ) {

					continue;	// Just in case.

				} elseif ( empty( $this->p->options[ 'plugin_' . $ext . '_tid' ] ) ) {	// No authentication id.

					continue;
				}

				$have_tid = true;	// Found at least one plugin or add-on with an authentication id.

				if ( empty( $um_info[ 'version' ] ) ) {	// Update manager not active.

					break;	// No need to keep checking - the Update Manager add-ons needs to be activated.

				} elseif ( ! empty( $pkg_info[ $ext ][ 'pdir' ] ) ) {	// Plugin or add-on Pro / Premium version already installed.

					continue;	// Check the next plugin or add-on.

				} elseif ( SucomPlugin::is_plugin_installed( $ext_info[ 'base' ] ) ) {

					/*
					 * Example message: An Authentication ID for %1$s has been entered in the %2$s settings
					 * page but the %3$s version has not been installed yet. Don't forget to update the plugin
					 * to install the latest %3$s version.
					 */
					$this->p->notice->warn( $this->p->msgs->get( 'notice-pro-not-updated', array( 'plugin_id' => $ext ) ) );

				} else {

					/*
					 * Example message: An Authentication ID for %1$s has been entered in the %2$s settings
					 * page but the plugin has not been installed yet. You can install and activate the %3$s
					 * plugin from the %2$s settings page.
					 */
					$this->p->notice->warn( $this->p->msgs->get( 'notice-pro-not-installed', array( 'plugin_id' => $ext ) ) );
				}

				if ( ++$suggested >= $suggest_max ) {

					return $suggested;
				}
			}

			if ( $have_tid ) {	// One or more authentication ids have been found.

				if ( empty( $um_info[ 'version' ] ) || ! class_exists( 'WpssoUm' ) ) {	// Update manager is not active.

					if ( SucomPlugin::is_plugin_installed( $um_info[ 'base' ] ) ) {	// Update manager is installed.

						/*
						 * Example message: An Authentication ID has been entered in the %1$s settings
						 * page, but the %2$s add-on is not active. The %1$s add-on is required to enable
						 * %2$s features and get %2$s updates. You can activate the %1$s add-on from <a
						 * href="%2$s">the WordPress Plugins page</a>. Once the %1$s add-on is active, %2$s
						 * updates may be available for the %3$s plugin.
						 */
						$this->p->notice->warn( $this->p->msgs->get( 'notice-um-activate-add-on' ) );

					} else {

						/*
						 * Example message: An Authentication ID has been entered in the %1$s settings
						 * page, but the %2$s add-on is not active. The %1$s add-on is required to enable
						 * %2$s features and get %2$s updates. You can install and activate the %1$s add-on
						 * from the %2$s settings page. Once the %1$s add-on is active, %2$s updates may be
						 * available for the %3$s plugin.
						 */
						$this->p->notice->warn( $this->p->msgs->get( 'notice-um-add-on-required' ) );	// Update manager is not installed.
					}

					if ( ++$suggested >= $suggest_max ) {

						return $suggested;
					}

				} else {

					$um_rec_ver = isset( WpssoConfig::$cf[ 'um' ][ 'rec_version' ] ) ? WpssoConfig::$cf[ 'um' ][ 'rec_version' ] : 0;
					$um_min_ver = isset( WpssoConfig::$cf[ 'um' ][ 'min_version' ] ) ? WpssoConfig::$cf[ 'um' ][ 'min_version' ] : 0;

					if ( version_compare( $um_info[ 'version' ], $um_rec_ver, '<' ) ) {

						if ( version_compare( $um_info[ 'version' ], $um_min_ver, '<' ) ) {

							/*
							 * Example message: %1$s version %2$s requires the use of %3$s version %4$s
							 * or newer (version %5$s is currently installed). If an update for the
							 * %1$s add-on is not available under the WordPress %2$s page, use the
							 * <em>%3$s</em> button in the %4$s settings page to force an immediate
							 * refresh of the plugin update information.
							 */
							$this->p->notice->err( $this->p->msgs->get( 'notice-um-update-required' ) );

						} else {

							$this->p->notice->warn( $this->p->msgs->get( 'notice-um-update-recommended' ) );
						}

						if ( ++$suggested >= $suggest_max ) {

							return $suggested;
						}
					}
				}
			}

			return $suggested;
		}

		private function suggest_addons_woocommerce( $suggest_max ) {

			$suggested = 0;

			if ( empty( $this->p->avail[ 'ecom' ][ 'woocommerce' ] ) ) {	// WooCommerce is not active.

				return $suggested;

			} elseif ( empty( $this->p->avail[ 'p' ][ 'schema' ] ) ) {	// Schema markup is disabled.

				return $suggested;
			}

			// translators: Please ignore - translation uses a different text domain.
			$ecom_plugin_name = __( 'WooCommerce', 'woocommerce' );

			foreach ( array( 'wcmd', 'wcsdt', 'gmf', 'mrp', 'cmcf' ) as $p_ext ) {

				$ext        = 'wpsso' . $p_ext;
				$notice_key = 'suggest-' . $ext. '-for-woocommerce';

				if ( empty( $this->p->cf[ 'plugin' ][ $ext ] ) ) {	// Always available, but just in case.

					continue;

				} elseif ( ! empty( $this->p->avail[ 'p_ext' ][ $p_ext ] ) ) {

					continue;

				} elseif ( ! $this->p->notice->is_admin_pre_notices( $notice_key ) ) {

					continue;
				}

				$ext_info        = $this->p->cf[ 'plugin' ][ $ext ];
				$ext_name_transl = _x( $ext_info[ 'name' ], 'plugin name', 'wpsso' );
				$ext_addons_link = $this->p->util->get_admin_url( 'addons#' . $ext, $ext_name_transl );	// Returns a link with escaped values.
				$notice_msg      = '';

				switch ( $p_ext ) {

					case 'cmcf':

						$notice_msg = sprintf( __( 'If you advertise or sell items on Facebook and Instagram, the %s add-on can provide a product feed for Meta\'s Commerce Manager.', 'wpsso' ), esc_html( $ext_name_transl ) ) . ' ';

						$notice_msg .= sprintf( __( 'You should activate the %s add-on if you don\'t already have a plugin to manage your Commerce Manager product feed XML.', 'wpsso' ), $ext_addons_link ) . ' ';

						break;

					case 'gmf':

						$notice_msg = sprintf( __( 'If you have created an account with Google Merchant Center, the %s add-on can provide a product feed for Google Merchant Center.', 'wpsso' ), esc_html( $ext_name_transl ) ) . ' ';

						$notice_msg .= sprintf( __( 'You should activate the %s add-on if you don\'t already have a plugin to manage your Google merchant feed XML.', 'wpsso' ), $ext_addons_link ) . ' ';

						break;

					case 'mrp':

						$notice_msg = __( 'Google suggests including a merchant return policy in Schema Product offers markup.', 'wpsso' ) . ' ';

						$notice_msg .= sprintf( __( 'If you have not created a return policy in Google Merchant Center, you should activate the %s add-on to manage return policies and select a return policy for your product offers.', 'wpsso' ), $ext_addons_link ) . ' ';

						break;

					case 'wcmd':

						if ( ! empty( $this->p->avail[ 'ecom' ][ 'woo-add-gtin' ] ) ||
							! empty( $this->p->avail[ 'ecom' ][ 'wpm-product-gtin-wc' ] ) ) continue 2;	// Get another $ext.

						$notice_msg = __( 'Google requires at least one unique product identifier for Schema Product markup, like the product MPN (Manufacturer Part Number), UPC, EAN, GTIN, or ISBN.', 'wpsso' ) . ' ';

						$notice_msg .= sprintf( __( 'The product SKU (Stock Keeping Unit) from %s is not a unique product identifier.',
							'wpsso' ), $ecom_plugin_name ) . ' ';

						$notice_msg .= sprintf( __( 'You should activate the %s add-on if you don\'t already have a plugin to manage unique product identifiers for WooCommerce.', 'wpsso' ), $ext_addons_link ) . ' ';

						break;

					case 'wcsdt':

						$wc = function_exists( 'WC' ) ? WC() : null;

						if ( empty( $wc->countries ) ) {

							continue 2; // Get another $ext.
						}

						$shipping_continents = $wc->countries->get_shipping_continents();	// Since WC v3.6.0.
						$shipping_countries  = $wc->countries->get_shipping_countries();
						$shipping_enabled    = $shipping_continents || $shipping_countries;

						if ( ! $shipping_enabled ) {

							continue 2;	// Get another $ext.
						}

						$notice_msg = sprintf( __( 'Product shipping features are enabled in %1$s but the %2$s add-on is not active.',
							'wpsso' ), $ecom_plugin_name, esc_html( $ext_name_transl ) ) . ' ';

						$notice_msg .= __( 'Adding shipping details to your Schema Product markup is important if you offer free or low-cost shipping options, as this will make your products more appealing in Google search results.', 'wpsso' ) . ' ';

						break;
				}

				if ( ! empty( $notice_msg ) ) {

					if ( $install_activate_link = $this->get_install_activate_addon_link( $ext ) ) {

						$notice_msg .= SucomUtil::array_to_list_html( array( $install_activate_link ) );
					}

					$this->p->notice->warn( $notice_msg, null, $notice_key, $dismiss_time = true );

					if ( ++$suggested >= $suggest_max ) {

						return $suggested;
					}
				}
			}

			return $suggested;
		}

		private function suggest_addons_sitemaps( $suggest_max ) {

			$suggested  = 0;
			$notice_key = 'suggest-wpssowpsm';

			if ( ! empty( $this->p->avail[ 'p_ext' ][ 'wpsm' ] ) ) {	// Already active.

				return $suggested;

			} elseif ( SucomUtilWP::sitemaps_disabled() ) {

				return $suggested;

			} elseif ( $this->p->util->robots->is_disabled() ) {

				return $suggested;

			} elseif ( ! $this->p->notice->is_admin_pre_notices( $notice_key ) ) {

				return $suggested;
			}

			$ext_info        = $this->p->cf[ 'plugin' ][ 'wpssowpsm' ];
			$ext_name_transl = _x( $ext_info[ 'name' ], 'plugin name', 'wpsso' );
			$sitemaps_url    = get_site_url( $blog_id = null, $path = '/wp-sitemap.xml' );

			$notice_msg = sprintf( __( 'The <a href="%1$s">WordPress sitemaps XML</a> is enabled, but the %2$s add-on is not active.', 'wpsso' ), esc_url( $sitemaps_url ), esc_html( $ext_name_transl ) ) . ' ';

			$notice_msg .= __( 'You can activate this add-on to manage post and taxonomy types included in the sitemaps XML, exclude posts, pages, custom post types, taxonomy terms (categories, tags, etc.), and/or user profiles, enhance the sitemaps XML with article modification times, images sitemaps, news sitemaps and more.', 'wpsso' );

			if ( $install_activate_link = $this->get_install_activate_addon_link( 'wpssowpsm' ) ) {

				$notice_msg .= SucomUtil::array_to_list_html( array( $install_activate_link ) );
			}

			$this->p->notice->inf( $notice_msg, null, $notice_key, $dismiss_time = true );

			return ++$suggested;
		}

		private function get_install_activate_addon_link( $ext ) {

			if ( empty( $this->p->cf[ 'plugin' ][ $ext ][ 'base' ] ) ) {	// Just in case.

				return false;
			}

			$ext_info        = $this->p->cf[ 'plugin' ][ $ext ];
			$ext_name_transl = _x( $ext_info[ 'name' ], 'plugin name', 'wpsso' );

			if ( SucomPlugin::is_plugin_installed( $ext_info[ 'base' ] ) ) {

				if ( empty( $ext_info[ 'slug' ] ) ) {

					return false;
				}

				$search_url = is_multisite() ? network_admin_url( 'plugins.php', null ) : get_admin_url( $blog_id = null, 'plugins.php' );
				$search_url = add_query_arg( array( 's' => $ext_info[ 'slug' ] ), $search_url );

				return '<a href="' . esc_url( $search_url ) . '">' . sprintf( __( 'Activate the %s add-on.', 'wpsso' ), esc_html( $ext_name_transl ) ) . '</a>';

			}

			$addons_url = $this->p->util->get_admin_url( 'addons#' . $ext );	// Returns a sanitized URL.

			return '<a href="' . esc_url( $addons_url ) . '">' . sprintf( __( 'Install and activate the %s add-on.', 'wpsso' ), esc_html( $ext_name_transl ) ) . '</a>';
		}
	}
}
