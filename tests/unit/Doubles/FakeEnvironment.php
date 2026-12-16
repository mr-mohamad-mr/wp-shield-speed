<?php
/**
 * Environment double with scripted constants and ini values.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Tests\Unit\Doubles;

use WPShieldSpeed\Core\Environment;

/**
 * In-memory constants; nothing is really defined.
 */
final class FakeEnvironment extends Environment {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed>        $constants Constants.
	 * @param array<string, string|false> $ini       Ini values.
	 */
	public function __construct( public array $constants = array(), public array $ini = array() ) {
	}

	public function is_defined( string $name ): bool {
		return array_key_exists( $name, $this->constants );
	}

	public function constant( string $name, $fallback = null ) {
		return array_key_exists( $name, $this->constants ) ? $this->constants[ $name ] : $fallback;
	}

	public function ini( string $directive ) {
		return $this->ini[ $directive ] ?? false;
	}

	public function define_once( string $name, $value ): bool {
		if ( $this->is_defined( $name ) ) {
			return false;
		}
		$this->constants[ $name ] = $value;
		return true;
	}
}
