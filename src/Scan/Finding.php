<?php
/**
 * One check outcome as stored in a scan.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Scan;

use WPShieldSpeed\Checks\CheckInterface;
use WPShieldSpeed\Checks\CheckResult;
use WPShieldSpeed\Checks\FixableInterface;
use WPShieldSpeed\Checks\Severity;
use WPShieldSpeed\Checks\Status;

/**
 * A check result flattened with the check's metadata.
 */
final class Finding {

	/**
	 * Constructor.
	 *
	 * @param string               $check_id Check id.
	 * @param string               $category security or performance.
	 * @param Severity             $severity Effective severity.
	 * @param Status               $status   Outcome.
	 * @param string               $title    Check title.
	 * @param string               $message  Explanation.
	 * @param bool                 $fixable  Whether a one-click fix exists.
	 * @param array<string, mixed> $data     Extra detail.
	 */
	public function __construct(
		public readonly string $check_id,
		public readonly string $category,
		public readonly Severity $severity,
		public readonly Status $status,
		public readonly string $title,
		public readonly string $message,
		public readonly bool $fixable = false,
		public readonly array $data = array()
	) {
	}

	/**
	 * Build from a check and its result.
	 *
	 * @param CheckInterface $check  Check.
	 * @param CheckResult    $result Result.
	 */
	public static function from_result( CheckInterface $check, CheckResult $result ): self {
		return new self(
			$check->id(),
			$check->category(),
			$result->severity ?? $check->severity(),
			$result->status,
			$check->title(),
			$result->message,
			$check instanceof FixableInterface,
			$result->data
		);
	}

	/**
	 * Build from a stored database row.
	 *
	 * @param array<string, mixed> $row Row from the findings table.
	 */
	public static function from_row( array $row ): self {
		$data = isset( $row['data'] ) && is_string( $row['data'] ) ? json_decode( $row['data'], true ) : ( $row['data'] ?? array() );
		return new self(
			(string) $row['check_id'],
			(string) $row['category'],
			Severity::tryFrom( (string) $row['severity'] ) ?? Severity::INFO,
			Status::tryFrom( (string) $row['status'] ) ?? Status::ERROR,
			(string) $row['title'],
			(string) $row['message'],
			(bool) (int) ( $row['fixable'] ?? 0 ),
			is_array( $data ) ? $data : array()
		);
	}

	/**
	 * Score penalty: full weight for a failure, half (rounded up) for a warning.
	 */
	public function penalty(): int {
		return match ( $this->status ) {
			Status::FAIL => $this->severity->weight(),
			Status::WARN => (int) ceil( $this->severity->weight() / 2 ),
			default      => 0,
		};
	}

	/**
	 * Array form for storage and APIs.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'check_id' => $this->check_id,
			'category' => $this->category,
			'severity' => $this->severity->value,
			'status'   => $this->status->value,
			'title'    => $this->title,
			'message'  => $this->message,
			'fixable'  => $this->fixable,
			'data'     => $this->data,
		);
	}
}
