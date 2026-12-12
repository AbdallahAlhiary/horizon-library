<?php

namespace App\Domain;

use DomainException;

/**
 * A library rule refused the request: a limit, a block or a state that does
 * not allow the action. The message is written for the person at the desk.
 */
class RuleViolation extends DomainException
{
    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly bool $overridable = false,
    ) {
        parent::__construct($message);
    }
}
