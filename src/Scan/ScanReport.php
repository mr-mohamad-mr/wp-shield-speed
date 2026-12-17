<?php
/**
 * Result of a completed scan.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Scan;

use WPShieldSpeed\Checks\Status;

/**
 * Everything a finished scan produced.
 */
final class ScanReport {

	/**
	 * Constructor.
	 *
	 * @param int                $id              Scan id.
	 * @param string             $type            full, security or performance.
	 * @param string             $trigger         manual, cron, fallback, cli, rest.
	 * @param int|null           $score           Overall score.
	 * @param string|null        $grade           Letter grade.
	 * @param array<string, int> $category_scores Score per category.
	 * @param Finding[]          $findings        Findings.
	 * @param Diff               $diff            Change since the previous scan.
	 * @param string             $started_at      UTC MySQL datetime.
	 * @param string             $finished_at     UTC MySQL datetime.
	 * @param string|null        $previous_grade  Previous scan's grade.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $type,
		public readonly string $trigger,
		public readonly ?int $score,
		public readonly ?string $grade,
		public readonly array $category_scores,
		public readonly array $findings,
		public readonly Diff $diff,
		public readonly string $started_at,
		public readonly string $finished_at,
		public readonly ?string $previous_grade = null
	) {
	}

	/**
	 * Findings that need attention.
	 *
	 * @return list<Finding>
	 */
	public function problems(): array {
		return array_values( array_filter( $this->findings, static fn( Finding $f ) => $f->status->is_problem() ) );
	}

	/**
	 * Count of findings per status.
	 *
	 * @return array<string, int>
	 */
	public function status_counts(): array {
		$counts = array_fill_keys( array_map( static fn( Status $s ) => $s->value, Status::cases() ), 0 );
		foreach ( $this->findings as $finding ) {
			++$counts[ $finding->status->value ];
		}
		return $counts;
	}

	/**
	 * Summary stored with the scan row.
	 *
	 * @return array<string, mixed>
	 */
	public function summary(): array {
		return array(
			'category_scores' => $this->category_scores,
			'counts'          => $this->status_counts(),
			'diff'            => $this->diff->to_array(),
		);
	}

	/**
	 * Array form for APIs.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'              => $this->id,
			'type'            => $this->type,
			'trigger'         => $this->trigger,
			'status'          => 'done',
			'score'           => $this->score,
			'grade'           => $this->grade,
			'category_scores' => $this->category_scores,
			'counts'          => $this->status_counts(),
			'diff'            => $this->diff->to_array(),
			'started_at'      => $this->started_at,
			'finished_at'     => $this->finished_at,
			'findings'        => array_map( static fn( Finding $f ) => $f->to_array(), $this->findings ),
		);
	}
}
