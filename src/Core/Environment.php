<?php
/**
 * Read-only view of the runtime environment.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Core;

/**
 * Wraps constants and ini settings so checks stay unit-testable.
 */
class Environment {

	/**
	 * Whether a constant is defined.
	 *
	 * @param string $name Constant name.
	 */
	public function is_defined( string $name ): bool {
		return defined( $name );
	}

	/**
	 * Constant value, or the default when undefined.
	 *
	 * @param string $name     Constant name.
	 * @param mixed  $fallback Value when undefined.
	 * @return mixed
	 */
	public function constant( string $name, $fallback = null ) {
		return defined( $name ) ? constant( $name ) : $fallback;
	}

	/**
	 * Value of an ini directive, or false when unknown.
	 *
	 * @param string $directive Directive name.
	 * @return string|false
	 */
	public function ini( string $directive ) {
		return ini_get( $directive );
	}

	/**
	 * Define a constant if it is not defined yet.
	 *
	 * @param string $name  Constant name.
	 * @param mixed  $value Value.
	 * @return bool True when this call defined it.
	 */
	public function define_once( string $name, $value ): bool {
		if ( defined( $name ) ) {
			return false;
		}
		define( $name, $value ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.VariableConstantNameFound -- defines core constants such as DISALLOW_FILE_EDIT on purpose.
		return true;
	}
}
