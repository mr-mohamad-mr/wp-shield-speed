<?php
/**
 * Registry of available checks.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks;

/**
 * Holds checks by id and runs them safely.
 */
final class CheckRegistry {

	/**
	 * Checks keyed by id, in registration order.
	 *
	 * @var array<string, CheckInterface>
	 */
	private array $checks = array();

	/**
	 * Add a check.
	 *
	 * @param CheckInterface $check Check.
	 * @throws \InvalidArgumentException On duplicate or malformed id.
	 */
	public function add( CheckInterface $check ): void {
		$id = $check->id();
		if ( 1 !== preg_match( '/^[a-z][a-z0-9_]{1,63}$/', $id ) ) {
			throw new \InvalidArgumentException( sprintf( 'Invalid check id "%s".', esc_html( $id ) ) );
		}
		if ( isset( $this->checks[ $id ] ) ) {
			throw new \InvalidArgumentException( sprintf( 'Check "%s" is already registered.', esc_html( $id ) ) );
		}
		$this->checks[ $id ] = $check;
	}

	/**
	 * Whether a check id exists.
	 *
	 * @param string $id Check id.
	 */
	public function has( string $id ): bool {
		return isset( $this->checks[ $id ] );
	}

	/**
	 * Get a check by id.
	 *
	 * @param string $id Check id.
	 */
	public function get( string $id ): ?CheckInterface {
		return $this->checks[ $id ] ?? null;
	}

	/**
	 * All checks, optionally filtered by category.
	 *
	 * @param string|null $category Category filter.
	 * @return array<string, CheckInterface>
	 */
	public function all( ?string $category = null ): array {
		if ( null === $category ) {
			return $this->checks;
		}
		return array_filter(
			$this->checks,
			static fn( CheckInterface $check ) => $check->category() === $category
		);
	}

	/**
	 * Checks that offer a fix.
	 *
	 * @return array<string, FixableInterface>
	 */
	public function fixable(): array {
		return array_filter(
			$this->checks,
			static fn( CheckInterface $check ) => $check instanceof FixableInterface
		);
	}

	/**
	 * Run one check, converting exceptions into an error result.
	 *
	 * @param CheckInterface $check Check.
	 */
	public function run_one( CheckInterface $check ): CheckResult {
		try {
			return $check->run();
		} catch ( \Throwable $e ) {
			return CheckResult::error( $e->getMessage() );
		}
	}

	/**
	 * Run every check (optionally one category).
	 *
	 * @param string|null $category Category filter.
	 * @return array<string, CheckResult>
	 */
	public function run_all( ?string $category = null ): array {
		$results = array();
		foreach ( $this->all( $category ) as $id => $check ) {
			$results[ $id ] = $this->run_one( $check );
		}
		return $results;
	}
}
