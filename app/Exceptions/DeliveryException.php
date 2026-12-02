<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A delivery could not move to the requested status, usually because the
 * transition is not part of the delivery state machine.
 */
class DeliveryException extends RuntimeException {}
