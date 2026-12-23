<?php

namespace App\Services;

use RuntimeException;

/** A failure whose message can be shown to the user (unsupported file, too large, damaged…). */
class ImageProcessingException extends RuntimeException {}
