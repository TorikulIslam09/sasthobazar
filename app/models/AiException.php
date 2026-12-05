<?php
declare(strict_types=1);

/** AI chat errors with a short message that is safe to show staff (never the API key or the request). */
final class AiException extends RuntimeException
{
}
