<?php

namespace App\Support\Exceptions;

use RuntimeException;

/**
 * The request was well-formed but breaks a tournament rule (e.g. generating
 * playoffs twice, finishing a championship with unplayed matches). Rendered as
 * a 422 with the given message, which is safe to show the user.
 */
class DomainRuleViolation extends RuntimeException {}
