<?php
/**
 * Typed settings model stored in a single option.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Settings;

/**
 * Reads, validates and persists plugin settings against a declared schema.
 *
 * Every key has a type and a default; unknown keys are dropped and invalid
 * values fall back to the default, so stored data is always well formed.
 */
final class Options {

	public const OPTION_NAME = 'wpss_settings';

	/**
	 * Settings schema: key => [type, default, extra rules].
	 *
	 * Types: bool, int (min/max), enum (choices), string_list.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const SCHEMA = array(
		'hardening.disallow_file_edit' => array(
			'type'    => 'bool',
			'default' => false,
		),
		'hardening.disable_xmlrpc'     => array(
			'type'    => 'bool',
			'default' => false,
		),
		'hardening.block_user_enum'    => array(
			'type'    => 'bool',
			'default' => false,
		),
		'login.limit_attempts'         => array(
			'type'    => 'bool',
			'default' => true,
		),
		'login.max_attempts'           => array(
			'type'    => 'int',
			'default' => 5,
			'min'     => 1,
			'max'     => 50,
		),
		'login.lockout_minutes'        => array(
			'type'    => 'int',
			'default' => 15,
			'min'     => 1,
			'max'     => 1440,
		),
		'headers.enabled'              => array(
			'type'    => 'bool',
			'default' => false,
		),
		'headers.hsts'                 => array(
			'type'    => 'bool',
			'default' => false,
		),
		'scan.schedule'                => array(
			'type'    => 'enum',
			'default' => 'daily',
			'choices' => array( 'off', 'hourly', 'twicedaily', 'daily', 'weekly' ),
		),
		'scan.email_notice'            => array(
			'type'    => 'bool',
			'default' => false,
		),
		'scan.history_limit'           => array(
			'type'    => 'int',
			'default' => 50,
			'min'     => 5,
			'max'     => 500,
		),
		'cache.enabled'                => array(
			'type'    => 'bool',
			'default' => false,
		),
		'cache.ttl_minutes'            => array(
			'type'    => 'int',
			'default' => 60,
			'min'     => 1,
			'max'     => 10080,
		),
		'cache.exclude_paths'          => array(
			'type'    => 'string_list',
			'default' => array( '/cart', '/checkout', '/my-account' ),
		),
		'assets.disable_emojis'        => array(
			'type'    => 'bool',
			'default' => false,
		),
		'assets.disable_embeds'        => array(
			'type'    => 'bool',
			'default' => false,
		),
		'assets.remove_query_strings'  => array(
			'type'    => 'bool',
			'default' => false,
		),
		'assets.defer_js'              => array(
			'type'    => 'bool',
			'default' => false,
		),
		'assets.async_js'              => array(
			'type'    => 'bool',
			'default' => false,
		),
		'assets.js_exclude'            => array(
			'type'    => 'string_list',
			'default' => array( 'jquery-core', 'jquery-migrate' ),
		),
		'assets.lazy_load'             => array(
			'type'    => 'bool',
			'default' => true,
		),
		'heartbeat.mode'               => array(
			'type'    => 'enum',
			'default' => 'default',
			'choices' => array( 'default', 'slow', 'disable_frontend', 'disable' ),
		),
	);

	/**
	 * In-request cache of the stored values.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $cache = null;

	/**
	 * All schema keys.
	 *
	 * @return list<string>
	 */
	public static function keys(): array {
		return array_keys( self::SCHEMA );
	}

	/**
	 * Schema definition for one key.
	 *
	 * @param string $key Setting key.
	 * @return array<string, mixed>|null
	 */
	public static function definition( string $key ): ?array {
		return self::SCHEMA[ $key ] ?? null;
	}

	/**
	 * Default values for every key.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array_map(
			static fn( array $def ) => $def['default'],
			self::SCHEMA
		);
	}

	/**
	 * The settings as JSON Schema properties, for REST argument validation and
	 * OPTIONS discovery. Built from the same rules the sanitiser applies.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function json_schema(): array {
		$properties = array();
		foreach ( self::SCHEMA as $key => $def ) {
			$property = match ( $def['type'] ) {
				'bool'        => array( 'type' => 'boolean' ),
				'int'         => array(
					'type'    => 'integer',
					'minimum' => $def['min'],
					'maximum' => $def['max'],
				),
				'enum'        => array(
					'type' => 'string',
					'enum' => $def['choices'],
				),
				// string_list: one value per line, or a JSON array of strings.
				default       => array(
					'type'  => array( 'array', 'string' ),
					'items' => array( 'type' => 'string' ),
				),
			};
			$property['default'] = $def['default'];
			$properties[ $key ]  = $property;
		}
		return $properties;
	}

	/**
	 * Get a setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 * @throws \InvalidArgumentException For unknown keys.
	 */
	public function get( string $key ) {
		if ( ! isset( self::SCHEMA[ $key ] ) ) {
			throw new \InvalidArgumentException( sprintf( 'Unknown setting "%s".', esc_html( $key ) ) );
		}
		$all = $this->all();
		return $all[ $key ];
	}

	/**
	 * Every setting merged over defaults and sanitised.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION_NAME, array() );
			$this->cache = $this->sanitize( is_array( $stored ) ? $stored : array() );
		}
		return $this->cache;
	}

	/**
	 * Update one or more settings. Unknown keys are ignored.
	 *
	 * @param array<string, mixed> $values Partial settings.
	 * @return array<string, mixed> The saved settings.
	 */
	public function update( array $values ): array {
		$merged = array_merge( $this->all(), array_intersect_key( $values, self::SCHEMA ) );
		$clean  = $this->sanitize( $merged );
		update_option( self::OPTION_NAME, $clean, true );
		$this->cache = $clean;
		return $clean;
	}

	/**
	 * Set a single setting.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Value.
	 * @throws \InvalidArgumentException For unknown keys.
	 */
	public function set( string $key, $value ): void {
		if ( ! isset( self::SCHEMA[ $key ] ) ) {
			throw new \InvalidArgumentException( sprintf( 'Unknown setting "%s".', esc_html( $key ) ) );
		}
		$this->update( array( $key => $value ) );
	}

	/**
	 * Store defaults on first activation without overwriting existing values.
	 */
	public function ensure_defaults(): void {
		if ( false === get_option( self::OPTION_NAME, false ) ) {
			add_option( self::OPTION_NAME, self::defaults(), '', true );
			$this->cache = self::defaults();
		}
	}

	/**
	 * Forget the in-request cache (after external option writes).
	 */
	public function flush(): void {
		$this->cache = null;
	}

	/**
	 * Normalise raw input against the schema.
	 *
	 * @param array<string, mixed> $input Raw values.
	 * @return array<string, mixed>
	 */
	public function sanitize( array $input ): array {
		$out = array();
		foreach ( self::SCHEMA as $key => $def ) {
			$out[ $key ] = array_key_exists( $key, $input )
				? self::coerce( $input[ $key ], $def )
				: $def['default'];
		}
		return $out;
	}

	/**
	 * Coerce one value to its declared type, falling back to the default.
	 *
	 * @param mixed                $value Raw value.
	 * @param array<string, mixed> $def   Key definition.
	 * @return mixed
	 */
	private static function coerce( $value, array $def ) {
		switch ( $def['type'] ) {
			case 'bool':
				if ( is_bool( $value ) ) {
					return $value;
				}
				$bool = filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
				return null === $bool ? $def['default'] : $bool;

			case 'int':
				if ( is_bool( $value ) || ! is_numeric( $value ) || (int) $value != $value ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- intentional numeric-string check.
					return $def['default'];
				}
				return max( (int) $def['min'], min( (int) $def['max'], (int) $value ) );

			case 'enum':
				return in_array( $value, $def['choices'], true ) ? $value : $def['default'];

			case 'string_list':
				if ( is_string( $value ) ) {
					$value = preg_split( '/[\r\n,]+/', $value );
				}
				if ( ! is_array( $value ) ) {
					return $def['default'];
				}
				$items = array();
				foreach ( $value as $item ) {
					if ( ! is_scalar( $item ) ) {
						continue;
					}
					$item = trim( (string) preg_replace( '/[^\w\-\/\.\*]/u', '', (string) $item ) );
					if ( '' !== $item ) {
						$items[] = $item;
					}
				}
				return array_values( array_unique( $items ) );
		}
		return $def['default'];
	}
}
