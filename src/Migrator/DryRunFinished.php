<?php

namespace WindingDuke77\DutcAdmin\Migrator;

use RuntimeException;

/** Thrown at the end of a test import so the transaction rolls everything back. */
final class DryRunFinished extends RuntimeException {}
