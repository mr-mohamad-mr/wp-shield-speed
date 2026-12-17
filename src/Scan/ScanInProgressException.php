<?php
/**
 * Raised when a scan is already running.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Scan;

/**
 * Another scan holds the lock.
 */
final class ScanInProgressException extends \RuntimeException {
}
