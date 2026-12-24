<?php

namespace App\Transfer;

use RuntimeException;

/**
 * A row of the file that cannot be read. The message tells why, in words.
 */
class BadRow extends RuntimeException {}
