<?php
/**
 * Container error.
 *
 * @package WPShieldSpeed
 */

declare(strict_types=1);

namespace WPShieldSpeed\Core;

/**
 * Thrown for unknown services and circular dependencies.
 */
final class ContainerException extends \RuntimeException {
}
