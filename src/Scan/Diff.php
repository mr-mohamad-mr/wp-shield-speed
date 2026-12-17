<?php
/**
 * Difference between two scans.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Scan;

/**
 * Which problems appeared, disappeared or stayed since the previous scan.
 */
final class Diff {

	/**
	 * Constructor.
	 *
	 * @param string[] $added       Problems that were not problems before.
	 * @param string[] $resolved    Problems that are gone.
	 * @param string[] $persisting  Problems in both scans.
	 * @param int|null $previous_id Scan compared against, or null for a first scan.
	 * @param int|null $score_delta Score change, or null.
	 */
	public function __construct(
		public readonly array $added = array(),
		public readonly array $resolved = array(),
		public readonly array $persisting = array(),
		public readonly ?int $previous_id = null,
		public readonly ?int $score_delta = null
	) {
	}

	/**
	 * Compare current findings with the previous scan's findings.
	 *
	 * @param Finding[] $current     Current findings.
	 * @param Finding[] $previous    Previous findings (empty for a first scan).
	 * @param int|null  $previous_id Previous scan id.
	 * @param int|null  $score_delta Score change.
	 */
	public static function between( array $current, array $previous, ?int $previous_id = null, ?int $score_delta = null ): self {
		$categories = array();
		$now        = array();
		foreach ( $current as $finding ) {
			$categories[ $finding->category ] = true;
			if ( $finding->status->is_problem() ) {
				$now[ $finding->check_id ] = true;
			}
		}

		$before = array();
		foreach ( $previous as $finding ) {
			// Only compare categories this scan covered.
			if ( isset( $categories[ $finding->category ] ) && $finding->status->is_problem() ) {
				$before[ $finding->check_id ] = true;
			}
		}

		return new self(
			array_keys( array_diff_key( $now, $before ) ),
			array_keys( array_diff_key( $before, $now ) ),
			array_keys( array_intersect_key( $now, $before ) ),
			$previous_id,
			$score_delta
		);
	}

	/**
	 * Whether nothing changed.
	 */
	public function is_empty(): bool {
		return array() === $this->added && array() === $this->resolved;
	}

	/**
	 * Array form.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'new'         => $this->added,
			'resolved'    => $this->resolved,
			'persisting'  => $this->persisting,
			'previous_id' => $this->previous_id,
			'score_delta' => $this->score_delta,
		);
	}
}
