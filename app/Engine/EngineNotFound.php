<?php

namespace App\Engine;

use RuntimeException;

/**
 * The engine answered 404: it does not know the thing asked for (for example an instance id).
 */
class EngineNotFound extends RuntimeException {}
