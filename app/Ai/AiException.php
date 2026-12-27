<?php

namespace App\Ai;

use RuntimeException;

/**
 * The assistant could not answer. The message is written for the person
 * at the screen, not for a log.
 */
class AiException extends RuntimeException {}
