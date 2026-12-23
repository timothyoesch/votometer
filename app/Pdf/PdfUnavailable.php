<?php

namespace App\Pdf;

use RuntimeException;

/**
 * No PDF right now: the page says so and points to browser printing (D-099).
 */
class PdfUnavailable extends RuntimeException {}
