<?php

declare(strict_types=1);

namespace Nayzo\JsonSchemaValidatorBundle\Validator;

use League\OpenAPIValidation\PSR7\ValidatorBuilder;

class ValidatorFactory
{
    public function build(string $path): Validator
    {
        $file = realpath($path);
        if (false === $file || !is_file($file) || !is_readable($file)) {
            throw new \InvalidArgumentException(\sprintf('OpenAPI contract "%s" must be a readable file.', $path));
        }

        $builder = new ValidatorBuilder();
        $requestValidator = (str_ends_with(strtolower($file), '.json') ? $builder->fromJsonFile($file) : $builder->fromYamlFile($file))
            ->getRoutedRequestValidator();

        return new Validator($requestValidator, $builder->fromSchema($requestValidator->getSchema())->getResponseValidator());
    }
}
