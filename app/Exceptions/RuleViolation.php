<?php

namespace App\Exceptions;

use DomainException;

/**
 * A rule of the program would be broken. The message is meant for the user.
 */
class RuleViolation extends DomainException {}
