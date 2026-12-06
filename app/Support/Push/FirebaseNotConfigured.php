<?php

namespace App\Support\Push;

use RuntimeException;

/**
 * Raised when the service account file is missing or unusable. The message
 * carries only the path and the reason, never the file contents.
 */
class FirebaseNotConfigured extends RuntimeException {}
