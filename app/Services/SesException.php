<?php

namespace App\Services;

use RuntimeException;

/** Raised for configuration problems or rejected AWS SES requests. */
class SesException extends RuntimeException {}
