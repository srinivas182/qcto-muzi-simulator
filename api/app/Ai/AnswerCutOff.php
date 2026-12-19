<?php

declare(strict_types=1);

namespace App\Ai;

use RuntimeException;

/** The AI's answer reached the length cap and was cut off (Claude::json retries once with more room). */
final class AnswerCutOff extends RuntimeException {}
