<?php
/**
 * Base class for checks fixed by flipping plugin settings.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Checks;

use WPShieldSpeed\Settings\Options;

/**
 * Fix writes the target values and remembers the previous ones; revert
 * restores exactly what was there before, so every fix is reversible.
 */
abstract class AbstractToggleCheck extends AbstractCheck implements FixableInterface {

	public const BACKUP_OPTION = 'wpss_fix_backups';

	/**
	 * Constructor.
	 *
	 * @param Options $options Settings.
	 */
	public function __construct( protected Options $options ) {
	}

	/**
	 * Setting key => value the fix applies.
	 *
	 * @return array<string, mixed>
	 */
	abstract protected function target(): array;

	/**
	 * Message after a successful fix.
	 */
	abstract protected function fixed_message(): string;

	/**
	 * Message after a successful revert.
	 */
	abstract protected function reverted_message(): string;

	/**
	 * Whether every target value is currently applied.
	 */
	protected function is_applied(): bool {
		foreach ( $this->target() as $key => $value ) {
			if ( $this->options->get( $key ) !== $value ) {
				return false;
			}
		}
		return true;
	}

	/** {@inheritDoc} */
	public function fix(): FixResult {
		$target = $this->target();
		if ( ! $this->is_applied() ) {
			$previous = array();
			foreach ( array_keys( $target ) as $key ) {
				$previous[ $key ] = $this->options->get( $key );
			}
			$backups                = self::backups();
			$backups[ $this->id() ] = $previous;
			update_option( self::BACKUP_OPTION, $backups, false );
		}
		$this->options->update( $target );
		return FixResult::ok( $this->fixed_message() );
	}

	/** {@inheritDoc} */
	public function revert(): FixResult {
		$backups = self::backups();
		if ( isset( $backups[ $this->id() ] ) && is_array( $backups[ $this->id() ] ) ) {
			$restore = $backups[ $this->id() ];
			unset( $backups[ $this->id() ] );
			update_option( self::BACKUP_OPTION, $backups, false );
		} else {
			// No backup (fixed before backups existed or edited by hand): fall back to defaults.
			$restore = array_intersect_key( Options::defaults(), $this->target() );
			if ( $restore === $this->target() ) {
				$restore = array_map( static fn( $v ) => is_bool( $v ) ? ! $v : $v, $restore );
			}
		}
		$this->options->update( $restore );
		return FixResult::ok( $this->reverted_message() );
	}

	/**
	 * Stored backups keyed by check id.
	 *
	 * @return array<string, mixed>
	 */
	private static function backups(): array {
		$backups = get_option( self::BACKUP_OPTION, array() );
		return is_array( $backups ) ? $backups : array();
	}
}
