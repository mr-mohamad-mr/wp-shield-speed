<?php
/**
 * Score and grade calculation.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Scan;

use WPShieldSpeed\Checks\CheckInterface;

/**
 * Each category starts at 100 and loses each problem's penalty (Severity::weight,
 * halved for warnings). The overall score weights security 60 / performance 40.
 */
final class Scorer {

	public const CATEGORY_WEIGHTS = array(
		CheckInterface::CATEGORY_SECURITY    => 0.6,
		CheckInterface::CATEGORY_PERFORMANCE => 0.4,
	);

	/**
	 * Score per category present in the findings.
	 *
	 * @param Finding[] $findings Findings.
	 * @return array<string, int>
	 */
	public function category_scores( array $findings ): array {
		$penalties = array();
		foreach ( $findings as $finding ) {
			$penalties[ $finding->category ] = ( $penalties[ $finding->category ] ?? 0 ) + $finding->penalty();
		}
		return array_map( static fn( int $p ) => max( 0, 100 - $p ), $penalties );
	}

	/**
	 * Overall 0-100 score, or null when there is nothing to score.
	 *
	 * @param array<string, int> $category_scores Scores from category_scores().
	 */
	public function overall( array $category_scores ): ?int {
		if ( array() === $category_scores ) {
			return null;
		}
		$total  = 0.0;
		$weight = 0.0;
		foreach ( $category_scores as $category => $score ) {
			$w       = self::CATEGORY_WEIGHTS[ $category ] ?? 0.2;
			$total  += $score * $w;
			$weight += $w;
		}
		return (int) round( $total / $weight );
	}

	/**
	 * Letter grade for a score.
	 *
	 * @param int $score 0-100.
	 */
	public static function grade( int $score ): string {
		return match ( true ) {
			$score >= 90 => 'A',
			$score >= 80 => 'B',
			$score >= 70 => 'C',
			$score >= 60 => 'D',
			default      => 'F',
		};
	}
}
