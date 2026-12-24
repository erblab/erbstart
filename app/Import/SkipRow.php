<?php

namespace App\Import;

use RuntimeException;

/**
 * The row cannot be taken over. The message is the code of the reason (LegacyReport::explain).
 */
class SkipRow extends RuntimeException {}
