<?php

namespace Vendidero\TrustedShopsEasyIntegration;

class Ajax {

	/**
	 * Hook in ajax handlers.
	 */
	public static function init() {
		self::add_ajax_events();
	}

	/**
	 * Hook in methods - uses WordPress ajax handlers (admin-ajax).
	 */
	public static function add_ajax_events() {
		$ajax_events = array(
			'update_settings',
			'get_settings',
			'disconnect',
			'export_orders',
		);

		foreach ( $ajax_events as $ajax_event ) {
			add_action( 'wp_ajax_ts_easy_integration_' . $ajax_event, array( __CLASS__, 'suppress_errors' ), 5 );
			add_action( 'wp_ajax_ts_easy_integration_' . $ajax_event, array( __CLASS__, $ajax_event ) );
		}
	}

	/**
	 * Suppress warnings during AJAX requests.
	 *
	 * @return void
	 */
	public static function suppress_errors() {
		if ( ! WP_DEBUG || ( WP_DEBUG && ! WP_DEBUG_DISPLAY ) ) {
			@ini_set( 'display_errors', 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.IniSet.display_errors_Blacklisted, WordPress.PHP.IniSet.display_errors_Disallowed
		}

		$GLOBALS['wpdb']->hide_errors();
	}

	/**
	 * Returns unsanitized JSON request data.
	 *
	 * @return mixed
	 */
	private static function get_request_data() {
		$data = json_decode( file_get_contents( 'php://input' ) );

		return $data;
	}

	/**
	 * @param $attribute
	 * @param string[] $additional_allowed_names Additional attribute names allowed besides the default script attributes.
	 *
	 * @return array
	 * @throws \Exception
	 */
	protected static function parse_attribute( $attribute, $additional_allowed_names = array() ) {
		$attribute = wp_parse_args(
			$attribute,
			array(
				'attributeName' => '',
			)
		);

		$valid_attributes           = array( 'attributeName' );
		$attribute['attributeName'] = self::wc_clean( $attribute['attributeName'] );

		if ( ! Package::is_allowed_script_attribute( $attribute['attributeName'] ) && ! in_array( $attribute['attributeName'], $additional_allowed_names, true ) ) {
			throw new \Exception( 'Invalid attribute name: ' . esc_html( $attribute['attributeName'] ), 500 );
		}

		if ( isset( $attribute['value'] ) ) {
			$valid_attributes[] = 'value';

			$attribute['value'] = self::wc_clean( $attribute['value'] );

			if ( ! empty( $attribute['value'] ) ) {
				if ( 'src' === $attribute['attributeName'] ) {
					if ( ! Package::is_allowed_trusted_shops_url( $attribute['value'] ) ) {
						throw new \Exception( 'Invalid attribute host detected.', 500 );
					}
				} elseif ( filter_var( $attribute['value'], FILTER_VALIDATE_URL ) && ! Package::is_allowed_trusted_shops_url( $attribute['value'] ) ) {
					throw new \Exception( 'Invalid attribute host detected.', 500 );
				}
			}
		}

		$attribute = array_intersect_key( $attribute, array_flip( $valid_attributes ) );

		return $attribute;
	}

	/**
	 * Additional script attributes allowed for the #trstd login integration script, e.g. type="module".
	 *
	 * @return string[]
	 */
	protected static function get_trstd_login_additional_script_attributes() {
		return array( 'type', 'crossorigin', 'integrity', 'referrerpolicy', 'nomodule' );
	}

	/**
	 * Sanitize a #trstd login configuration as received from the connector.
	 *
	 * @param mixed $trstd_login
	 *
	 * @return array
	 * @throws \Exception
	 */
	public static function sanitize_trstd_login( $trstd_login ) {
		$trstd_login = self::parse_defaults(
			self::wc_clean( json_decode( wp_json_encode( $trstd_login ), true ) ),
			array(
				'id'                 => '',
				'salesChannelRef'    => '',
				'eTrustedChannelRef' => '',
				'configuration'      => array(),
			)
		);

		if ( empty( $trstd_login['salesChannelRef'] ) || empty( $trstd_login['eTrustedChannelRef'] ) ) {
			throw new \Exception( 'Invalid #trstd login configuration detected.', 500 );
		}

		$configuration = self::parse_defaults(
			$trstd_login['configuration'],
			array(
				'script'      => array(),
				'integration' => array(),
			)
		);

		$script = self::parse_defaults(
			$configuration['script'],
			array(
				'tag'        => 'script',
				'attributes' => array(),
			)
		);

		$attributes = array();

		foreach ( (array) $script['attributes'] as $attribute_key => $attribute ) {
			// Tolerate plain string entries, e.g. "type": "module".
			if ( ! is_array( $attribute ) ) {
				$attribute = array( 'value' => $attribute );
			}

			if ( empty( $attribute['attributeName'] ) ) {
				$attribute['attributeName'] = $attribute_key;
			}

			$attribute_name = strtolower( self::wc_clean( $attribute['attributeName'] ) );

			// Drop attributes which may not be embedded instead of rejecting the whole configuration.
			if ( ! Package::is_allowed_script_attribute( $attribute_name ) && ! in_array( $attribute_name, self::get_trstd_login_additional_script_attributes(), true ) ) {
				continue;
			}

			$attribute['attributeName']    = $attribute_name;
			$attributes[ $attribute_name ] = self::parse_attribute( $attribute, self::get_trstd_login_additional_script_attributes() );
		}

		$integration = self::parse_defaults(
			$configuration['integration'],
			array(
				'applicationType'   => '',
				'tag'               => 'trstd-login',
				'location'          => array(),
				'trstdLoginEnabled' => false,
			)
		);

		$integration['tag']               = Package::is_valid_custom_element_name( $integration['tag'] ) ? strtolower( $integration['tag'] ) : 'trstd-login';
		$integration['trstdLoginEnabled'] = wc_string_to_bool( $integration['trstdLoginEnabled'] );
		$integration['location']          = self::parse_defaults(
			$integration['location'],
			array(
				'id'   => '',
				'name' => '',
			)
		);

		$trstd_login['configuration'] = array(
			'script'      => array(
				// The integration script is always embedded as script tag.
				'tag'        => 'script',
				'attributes' => $attributes,
			),
			'integration' => $integration,
		);

		return $trstd_login;
	}

	protected static function parse_defaults( $value, $defaults = array() ) {
		$value = wp_parse_args( $value, $defaults );
		$value = array_intersect_key( $value, $defaults );

		return $value;
	}

	public static function wc_clean( $value, $with_key = false ) {
		if ( is_array( $value ) ) {
			if ( $with_key ) {
				$helper = array();

				foreach ( $value as $key => $v ) {
					$helper[ self::wc_clean( $key, true ) ] = self::wc_clean( $v, true );
				}

				return $helper;
			} else {
				return array_map( array( __CLASS__, 'wc_clean' ), $value );
			}
		} elseif ( is_bool( $value ) ) {
			return (bool) $value;
		} else {
			return wc_clean( $value );
		}
	}

	/**
	 * Update TS settings.
	 *
	 * @return void
	 */
	public static function update_settings() {
		check_ajax_referer( 'ts-update-settings', 'security' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( -1 );
		}

		/*
		 * The JSON-LD cache is managed by the plugin and must never be overridden by the app,
		 * which posts back the full settings object (including a stale json_ld value) on every save.
		 */
		$settings             = self::get_request_data();
		$original_settings    = Package::get_settings();
		$result               = true;
		$settings_allowed     = array_diff( array_merge( array( 'client_id', 'client_secret' ), array_keys( $original_settings ) ), array( 'json_ld' ) );
		$needs_json_ld_update = array();

		try {
			foreach ( $settings as $setting_name => $value ) {
				if ( ! in_array( $setting_name, $settings_allowed, true ) ) {
					continue;
				}

				$value = json_decode( wp_json_encode( $value ), true );
				$value = self::wc_clean( $value );

				if ( 'trustbadges' === $setting_name ) {
					$value = (array) $value;

					foreach ( $value as $trustbadge_key => $trustbadge ) {
						$trustbadge = self::parse_defaults(
							$trustbadge,
							array(
								'id'                 => '',
								'eTrustedChannelRef' => '',
								'children'           => array(),
								'salesChannelRef'    => '',
							)
						);

						if ( empty( $trustbadge['id'] ) || empty( $trustbadge['children'] ) || ! isset( $trustbadge['children'][0]['attributes'] ) ) {
							throw new \Exception( 'Invalid trustbadge detected.', 500 );
						}

						$trustbadge = self::wc_clean( $trustbadge );

						foreach ( (array) $trustbadge['children'] as $child_key => $child ) {
							$child = self::parse_defaults(
								$child,
								array(
									'tag'        => '',
									'attributes' => array(),
								)
							);

							$child = self::wc_clean( $child );

							foreach ( (array) $child['attributes'] as $attribute_key => $attribute ) {
								$child['attributes'][ $attribute_key ] = self::parse_attribute( $attribute );
							}

							$trustbadge['children'][ $child_key ] = $child;
						}

						$value[ $trustbadge_key ] = $trustbadge;
					}
				} elseif ( 'channels' === $setting_name ) {
					$value = (array) $value;

					foreach ( $value as $channel_key => $channel ) {
						$value[ $channel_key ] = self::wc_clean( $channel );
					}
				} elseif ( 'used_order_statuses' === $setting_name ) {
					$value = (array) $value;

					foreach ( $value as $channel_key => $used_order_status ) {
						foreach ( $used_order_status as $status_type => $status ) {
							$status                                = self::parse_defaults(
								$status,
								array(
									'name'       => '',
									'ID'         => '',
									'event_type' => '',
								)
							);
							$value[ $channel_key ][ $status_type ] = self::wc_clean( $status );
						}
					}
				} elseif ( 'widgets' === $setting_name ) {
					$value = (array) $value;

					foreach ( $value as $channel_key => $widget ) {
						$widget = self::parse_defaults(
							$widget,
							array(
								'id'                 => '',
								'eTrustedChannelRef' => '',
								'children'           => array(),
								'salesChannelRef'    => '',
							)
						);

						if ( empty( $widget['id'] ) || empty( $widget['children'] ) || ! isset( $widget['children'][0]['attributes'] ) ) {
							throw new \Exception( 'Invalid widget detected.', 500 );
						}

						$widget = self::wc_clean( $widget );

						foreach ( (array) $widget['children'] as $child_key => $child ) {
							$child = self::parse_defaults(
								$child,
								array(
									'tag'        => '',
									'attributes' => array(),
									'children'   => array(),
								)
							);

							$child = self::wc_clean( $child );

							foreach ( (array) $child['attributes'] as $attribute_key => $attribute ) {
								$child['attributes'][ $attribute_key ] = self::parse_attribute( $attribute );
							}

							foreach ( (array) $child['children'] as $widget_child_key => $widget_child ) {
								$widget_child = self::parse_defaults(
									$widget_child,
									array(
										'applicationType' => '',
										'attributes'      => array(),
										'extensions'      => array(),
										'tag'             => '',
										'widgetId'        => '',
										'widgetLocation'  => array(),
									)
								);

								$widget_child = self::wc_clean( $widget_child );

								foreach ( (array) $widget_child['attributes'] as $attribute_key => $attribute ) {
									$widget_child['attributes'][ $attribute_key ] = self::parse_attribute( $attribute );
								}

								foreach ( (array) $widget_child['extensions'] as $extension_key => $extension ) {
									$widget_child['extensions'][ $extension_key ] = self::parse_defaults(
										$extension,
										array(
											'tag' => '',
										)
									);
								}

								$widget_child['widgetLocation'] = self::parse_defaults(
									$widget_child['widgetLocation'],
									array(
										'id' => '',
									)
								);

								$child['children'][ $widget_child_key ] = $widget_child;
							}

							$widget['children'][ $child_key ] = $child;
						}

						$value[ $channel_key ] = $widget;
					}
				} elseif ( 'structured_markup' === $setting_name ) {
					$value = (array) $value;

					foreach ( $value as $channel_key => $structured_markup ) {
						$structured_markup = self::parse_defaults(
							$structured_markup,
							array(
								'eTrustedChannelRef' => '',
								'salesChannelRef'    => '',
								'tsId'               => '',
								'enabled'            => false,
							)
						);

						$value[ $channel_key ] = self::wc_clean( $structured_markup );

						if ( ! Package::get_structured_markup( $structured_markup['salesChannelRef'] ) && true === $value[ $channel_key ]['enabled'] ) {
							$needs_json_ld_update[] = $structured_markup['salesChannelRef'];
						}
					}
				} elseif ( 'trstd_login' === $setting_name ) {
					$value = (array) $value;

					foreach ( $value as $channel_key => $trstd_login ) {
						$value[ $channel_key ] = wp_json_encode( self::sanitize_trstd_login( $trstd_login ) );
					}
				} elseif ( 'client_id' === $setting_name ) {
					if ( ! preg_match( '/[a-zA-Z0-9]{12}__[a-zA-Z0-9]+$/', $value ) ) {
						throw new \Exception( 'Invalid client id.', 500 );
					}
				} elseif ( 'client_secret' === $setting_name ) {
					if ( ! preg_match( '/[a-zA-Z0-9]{32}$/', $value ) ) {
						throw new \Exception( 'Invalid client secret.', 500 );
					}
				}

				// Convert to std class.
				$value  = json_decode( wp_json_encode( $value ) );
				$result = Package::update_setting( $setting_name, $value );

				if ( is_wp_error( $result ) ) {
					throw new \Exception( $result->get_error_message(), 500 );
				}
			}
		} catch ( \Exception $e ) {
			$result = new \WP_Error( $e->getCode(), $e->getMessage() );
		}

		if ( is_wp_error( $result ) ) {
			$response = array(
				'success'  => false,
				'message'  => $result->get_error_messages(),
				'settings' => Package::get_settings(),
			);
		} else {
			if ( ! empty( $needs_json_ld_update ) ) {
				if ( count( $needs_json_ld_update ) > 1 ) {
					if ( $queue = WC()->queue() ) {
						$queue->schedule_single( time() + 10, 'ts_easy_integration_fetch_json_ld', array(), 'ts_easy_integration' );
					}
				} else {
					Package::get_json_ld_api()->update_schema( array_values( $needs_json_ld_update )[0] );
				}
			}

			$response = array(
				'success'  => true,
				'message'  => '',
				'settings' => Package::get_settings(),
			);
		}

		wp_send_json( $response );
	}

	protected static function generate_file_suffix( $sales_channel ) {
		$suffix = wp_generate_password( 6, false );

		if ( ! empty( $sales_channel ) ) {
			$suffix .= '-' . $sales_channel;
		}

		$suffix = wc_clean( $suffix );

		return $suffix;
	}

	/**
	 * Export orders.
	 *
	 * @return void
	 */
	public static function export_orders() {
		check_ajax_referer( 'ts-export-orders', 'security' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( - 1 );
		}

		$request_data = self::get_request_data();

		if ( ! isset( $request_data->step, $request_data->number_of_days, $request_data->include_product_data ) ) {
			wp_die( -1 );
		}

		$step                 = absint( wp_unslash( $request_data->step ) );
		$number_of_days       = absint( wp_unslash( $request_data->number_of_days ) );
		$include_product_data = wc_string_to_bool( wp_unslash( $request_data->include_product_data ) );

		$sales_channel   = ! empty( $request_data->sales_channel ) ? wc_clean( wp_unslash( $request_data->sales_channel ) ) : Package::get_current_sales_channel();
		$filename_suffix = ! empty( $request_data->filename_suffix ) ? wc_clean( wp_unslash( $request_data->filename_suffix ) ) : self::generate_file_suffix( $sales_channel );

		$exporter = new OrderExporter(
			array(
				'days_to_export'       => $number_of_days,
				'sales_channel'        => $sales_channel,
				'filename_suffix'      => $filename_suffix,
				'page'                 => $step,
				'include_product_data' => $include_product_data,
			)
		);

		$exporter->generate_file();

		if ( $exporter->get_percent_complete() >= 100 ) {
			$query_args = array(
				'nonce'  => wp_create_nonce( 'ts-download-order-export' ),
				'action' => 'ts-download-order-export',
				'suffix' => $filename_suffix,
			);

			$step_args = array(
				'step'                 => 'done',
				'percentage'           => 100,
				'url'                  => add_query_arg( $query_args, admin_url( 'admin-post.php' ) ),
				'sales_channel'        => $sales_channel,
				'number_of_days'       => $number_of_days,
				'include_product_data' => $include_product_data,
				'filename_suffix'      => $filename_suffix,
			);

			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action( ( time() + MINUTE_IN_SECONDS * 2 ), 'ts_easy_integration_delete_export', array( 'file' => $exporter->get_filename() ), 'ts_easy_integration' );
			}
		} else {
			$step_args = array(
				'step'                 => ++$step,
				'percentage'           => $exporter->get_percent_complete(),
				'sales_channel'        => $sales_channel,
				'number_of_days'       => $number_of_days,
				'include_product_data' => $include_product_data,
				'filename_suffix'      => $filename_suffix,
			);
		}

		wp_send_json( $step_args );
	}

	/**
	 * Get TS settings.
	 *
	 * @return void
	 */
	public static function get_settings() {
		check_ajax_referer( 'ts-get-settings', 'security' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( -1 );
		}

		header( 'Access-Control-Allow-Headers: [Client-ID, Client-Secret]' );
		header( 'Client-Id:' . base64_encode( Package::get_setting( 'client_id', '' ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		header( 'Client-Secret:' . base64_encode( Package::get_setting( 'client_secret', '' ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

		$response = array(
			'success'  => true,
			'message'  => '',
			'settings' => Package::get_settings(),
		);

		wp_send_json( $response );
	}

	/**
	 * Disconnect TS. REMOVES ALL SETTINGS.
	 *
	 * @return void
	 */
	public static function disconnect() {
		check_ajax_referer( 'ts-disconnect', 'security' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( -1 );
		}

		Package::delete_settings();

		$response = array(
			'success'  => true,
			'message'  => '',
			'settings' => array(),
		);

		wp_send_json( $response );
	}
}
