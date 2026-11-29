<?php

declare(strict_types=1);

namespace Nayzo\JsonSchemaValidatorBundle\Exception;

use League\OpenAPIValidation\PSR7\Exception\ValidationFailed;

final class ResponseValidationException extends ValidationException
{
    public const MESSAGE = 'Response does not match the OpenAPI contract.';

    public static function buildException(ValidationFailed $exception): self
    {
        return new self(self::MESSAGE, 0, $exception);
    }
}
