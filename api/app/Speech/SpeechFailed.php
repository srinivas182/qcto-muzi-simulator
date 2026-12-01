<?php

declare(strict_types=1);

namespace App\Speech;

use RuntimeException;

/** The voice service refused or failed. The message is safe to show HQ: it never contains the key. */
final class SpeechFailed extends RuntimeException {}
