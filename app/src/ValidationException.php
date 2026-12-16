<?php
declare(strict_types=1);

/** A user-facing error (bad input, quota exceeded...). Message is safe to show. */
final class ValidationException extends RuntimeException
{
}
