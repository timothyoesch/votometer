<?php

namespace App\Parliament\Import;

use RuntimeException;

/**
 * A result that can't be imported as it is. The message is German and shown
 * to the user: nothing is ever skipped silently.
 */
class OfficialVoteImportException extends RuntimeException {}
