<?php
/**
 * Applies and reverts fixes by check id.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks;

/**
 * Shared entry point for the REST API, WP-CLI and the admin screens.
 */
class FixService {

	/**
	 * Constructor.
	 *
	 * @param CheckRegistry $registry Checks.
	 */
	public function __construct( private CheckRegistry $registry ) {
	}

	/**
	 * Apply one fix.
	 *
	 * @param string $id Check id.
	 */
	public function apply( string $id ): FixResult {
		return $this->act( $id, 'fix' );
	}

	/**
	 * Revert one fix.
	 *
	 * @param string $id Check id.
	 */
	public function revert( string $id ): FixResult {
		return $this->act( $id, 'revert' );
	}

	/**
	 * Apply every fix whose check currently reports a problem.
	 *
	 * @return array<string, FixResult> Results keyed by check id (passing checks are skipped).
	 */
	public function apply_all(): array {
		$results = array();
		foreach ( $this->registry->fixable() as $id => $check ) {
			if ( $this->registry->run_one( $check )->status->is_problem() ) {
				$results[ $id ] = $this->apply( $id );
			}
		}
		return $results;
	}

	/**
	 * Run fix() or revert() with error isolation.
	 *
	 * @param string $id     Check id.
	 * @param string $action fix or revert.
	 */
	private function act( string $id, string $action ): FixResult {
		$check = $this->registry->get( $id );
		if ( null === $check ) {
			return FixResult::failed(
				/* translators: %s: check id. */
				sprintf( __( 'Unknown check "%s".', 'wp-shield-speed' ), $id )
			);
		}
		if ( ! $check instanceof FixableInterface ) {
			return FixResult::failed(
				/* translators: %s: check title. */
				sprintf( __( '"%s" has no automatic fix.', 'wp-shield-speed' ), $check->title() )
			);
		}

		try {
			$result = 'fix' === $action ? $check->fix() : $check->revert();
		} catch ( \Throwable $e ) {
			$result = FixResult::failed( $e->getMessage() );
		}

		if ( 'fix' === $action ) {
			/**
			 * Fires after a fix is applied (successfully or not).
			 *
			 * @param string    $id     Check id.
			 * @param FixResult $result Outcome.
			 */
			do_action( 'wpss_fix_applied', $id, $result );
		} else {
			/**
			 * Fires after a fix is reverted (successfully or not).
			 *
			 * @param string    $id     Check id.
			 * @param FixResult $result Outcome.
			 */
			do_action( 'wpss_fix_reverted', $id, $result );
		}

		return $result;
	}
}
