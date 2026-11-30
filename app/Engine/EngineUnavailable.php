<?php

namespace App\Engine;

use RuntimeException;

/**
 * The engine did not answer, or answered with an error.
 */
class EngineUnavailable extends RuntimeException {}
