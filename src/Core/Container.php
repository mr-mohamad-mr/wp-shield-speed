<?php
/**
 * Minimal service container.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Core;

/**
 * Lazily builds shared services from registered factories.
 */
final class Container {

	/**
	 * Registered factories keyed by service id.
	 *
	 * @var array<string, callable(Container): mixed>
	 */
	private array $factories = array();

	/**
	 * Built (shared) instances keyed by service id.
	 *
	 * @var array<string, mixed>
	 */
	private array $instances = array();

	/**
	 * Ids currently being resolved, used to detect circular dependencies.
	 *
	 * @var array<string, true>
	 */
	private array $resolving = array();

	/**
	 * Register a shared service factory. Re-registering replaces an unbuilt service.
	 *
	 * @param string                    $id      Service id.
	 * @param callable(Container):mixed $factory Factory receiving the container.
	 */
	public function set( string $id, callable $factory ): void {
		$this->factories[ $id ] = $factory;
		unset( $this->instances[ $id ] );
	}

	/**
	 * Whether a service is registered.
	 *
	 * @param string $id Service id.
	 */
	public function has( string $id ): bool {
		return isset( $this->factories[ $id ] ) || array_key_exists( $id, $this->instances );
	}

	/**
	 * Resolve a service, building it once.
	 *
	 * @param string $id Service id.
	 * @return mixed
	 * @throws ContainerException When the id is unknown or the graph is circular.
	 */
	public function get( string $id ) {
		if ( array_key_exists( $id, $this->instances ) ) {
			return $this->instances[ $id ];
		}
		if ( ! isset( $this->factories[ $id ] ) ) {
			throw new ContainerException( sprintf( 'Service "%s" is not registered.', esc_html( $id ) ) );
		}
		if ( isset( $this->resolving[ $id ] ) ) {
			throw new ContainerException( sprintf( 'Circular dependency while resolving "%s".', esc_html( $id ) ) );
		}

		$this->resolving[ $id ] = true;
		try {
			$this->instances[ $id ] = ( $this->factories[ $id ] )( $this );
		} finally {
			unset( $this->resolving[ $id ] );
		}

		return $this->instances[ $id ];
	}
}
