<?php
/**
 * Options Class
 *
 * Manages plugin options with ArrayAccess interface.
 *
 * @package opti-behavior
 * @copyright 2025 Opti-User
 * @version 1.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Options Class
 *
 * Provides array-like access to plugin options with validation support.
 *
 * @since 1.0.0
 */
class Opti_Behavior_Heatmap_Options implements ArrayAccess {

	/**
	 * Options array.
	 *
	 * @since 1.0.0
	 * @var array
	 */
	private $options = array();

	/**
	 * Validation callback.
	 *
	 * @since 1.0.0
	 * @var callable|null
	 */
	private $checker = null;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param callable|null $checker Optional validation callback.
	 */
	public function __construct( $checker = null ) {
		$this->checker = $checker;
		$this->load();
	}

	/**
	 * Load options from database.
	 *
	 * @since 1.0.0
	 */
	public function load() {
		$options = maybe_unserialize( get_option( 'opti_behavior_heatmap_option' ) );
		if ( ! $options ) {
			$options = array();
		}
		$this->options = $this->check( $options, null );
	}

	/**
	 * Save options to database.
	 *
	 * @since 1.0.0
	 * @param array $options Options to save.
	 */
	public function save( $options = array() ) {
		foreach ( $options as $key => $value ) {
			if ( null === $value && isset( $this->options[ $key ] ) ) {
				$options[ $key ] = $this->options[ $key ];
			}
		}
		$options = array_merge( $this->options, $options );

		$this->update( $options, true );
	}

	/**
	 * Validate options using callback.
	 *
	 * @since 1.0.0
	 * @param array      $new_options New options.
	 * @param array|null $old         Old options, null to skip change trigger.
	 * @return array Validated options.
	 */
	private function check( $new_options, $old = null ) {
		if ( is_callable( $this->checker ) ) {
			$checker = $this->checker;
			return $checker( $new_options, $old );
		} else {
			return $new_options;
		}
	}

	/**
	 * Update options in memory and database.
	 *
	 * @since 1.0.0
	 * @param array $options Options to update.
	 * @param bool  $trigger Whether to trigger validation callback.
	 */
	private function update( $options, $trigger = true ) {
		$this->options = $this->check( $options, $trigger ? $this->options : null );
		update_option( 'opti_behavior_heatmap_option', maybe_serialize( $this->options ), 'yes' );
	}

	/**
	 * Check if option exists.
	 *
	 * @since 1.0.0
	 * @param string $offset Option key.
	 * @return bool True if option exists.
	 */
	#[\ReturnTypeWillChange]
	public function offsetExists( $offset ) {
		return array_key_exists( $offset, $this->options ) && isset( $this->options[ $offset ] );
	}

	/**
	 * Get option value.
	 *
	 * @since 1.0.0
	 * @param string $offset Option key.
	 * @return mixed Option value or null.
	 */
	#[\ReturnTypeWillChange]
	public function offsetGet( $offset ) {
		return array_key_exists( $offset, $this->options ) ? $this->options[ $offset ] : null;
	}

	/**
	 * Set option value.
	 *
	 * @since 1.0.0
	 * @param string $offset Option key.
	 * @param mixed  $value  Option value.
	 */
	#[\ReturnTypeWillChange]
	public function offsetSet( $offset, $value ) {
		$options            = $this->options;
		$options[ $offset ] = $value;
		$this->update( $options, false );
	}

	/**
	 * Unset option.
	 *
	 * @since 1.0.0
	 * @param string $offset Option key.
	 */
	#[\ReturnTypeWillChange]
	public function offsetUnset( $offset ) {
		$options = $this->options;
		unset( $options[ $offset ] );
		$this->update( $options, false );
	}
}
