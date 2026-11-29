<?php

declare(strict_types=1);

namespace Nayzo\JsonSchemaValidatorBundle\Exception;

use League\OpenAPIValidation\PSR7\Exception\ValidationFailed;

class ValidationException extends \Exception
{
    public const MESSAGE = 'Request does not match the OpenAPI contract.';

    public static function buildException(ValidationFailed $exception): ValidationException
    {
        return new self(self::MESSAGE, 0, $exception);
    }
}
