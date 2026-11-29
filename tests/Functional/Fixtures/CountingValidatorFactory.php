<?php

declare(strict_types=1);

namespace Nayzo\JsonSchemaValidatorBundle\Tests\Functional\Fixtures;

use Nayzo\JsonSchemaValidatorBundle\Validator\Validator;
use Nayzo\JsonSchemaValidatorBundle\Validator\ValidatorFactory;

final class CountingValidatorFactory extends ValidatorFactory
{
    public int $builds = 0;

    public function build(string $path): Validator
    {
        ++$this->builds;

        return parent::build($path);
    }
}
