<?php

declare(strict_types=1);

namespace Nayzo\JsonSchemaValidatorBundle\DependencyInjection;

use Nayzo\JsonSchemaValidatorBundle\Configurator\ValidationSubscriberSupportInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * @internal
 */
final class ValidationSupportPass implements CompilerPassInterface
{
    public const SUPPORT_TAG = 'nayzo.json_schema_validator.support';

    public static function subscriberId(string $type, string $resource): string
    {
        return \sprintf('nayzo.json_schema_%s_validator_subscriber.%s', $type, mb_strtolower($resource));
    }

    public function process(ContainerBuilder $container): void
    {
        $supports = [];

        foreach ($container->findTaggedServiceIds(self::SUPPORT_TAG, true) as $id => $tags) {
            $definition = $container->getDefinition($id);
            $class = $container->getReflectionClass($definition->getClass(), false)?->getName();

            if (null === $class || !is_a($class, ValidationSubscriberSupportInterface::class, true)) {
                throw new \InvalidArgumentException(\sprintf('Validation support service "%s" must implement %s.', $id, ValidationSubscriberSupportInterface::class));
            }

            $resource = $class::getResourceName();

            foreach (['request', 'response'] as $type) {
                $subscriber = self::subscriberId($type, $resource);
                if (!$container->hasDefinition($subscriber)) {
                    continue;
                }

                if (isset($supports[$subscriber])) {
                    throw new \InvalidArgumentException(\sprintf('More than one validation support service is configured for resource "%s".', $resource));
                }

                $supports[$subscriber] = true;
                $container->getDefinition($subscriber)
                    ->addMethodCall('setValidationSubscriberSupport', [new Reference($id)]);
            }
        }
    }
}
