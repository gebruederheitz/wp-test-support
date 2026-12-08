<?php

declare(strict_types=1);

namespace Gebruederheitz\WpTestSupport\Exception;

use RuntimeException;

/**
 * WordPress could not be set up for the tests: core not found, the SQLite
 * integration not available, the install failed, or WordPress raised errors
 * while loading.
 */
final class SetupFailed extends RuntimeException {}
