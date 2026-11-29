<?php

declare(strict_types=1);

namespace Nayzo\JsonSchemaValidatorBundle\Tests\Functional\Fixtures;

use Nayzo\JsonSchemaValidatorBundle\Configurator\ValidationSubscriberSupportInterface;
use Symfony\Component\HttpFoundation\RequestStack;

final class OrderValidationSupport implements ValidationSubscriberSupportInterface
{
    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    public static function getResourceName(): string
    {
        return 'orders';
    }

    public function support(): bool
    {
        return 'order_create' === $this->requestStack->getCurrentRequest()?->attributes->get('_route');
    }
}
