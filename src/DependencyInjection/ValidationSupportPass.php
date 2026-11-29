<?php

declare(strict_types=1);

namespace Nayzo\JsonSchemaValidatorBundle\DependencyInjection;

use Nayzo\JsonSchemaValidatorBundle\Configurator\ValidationSubscriberSupportInterface;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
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
            $class = $this->resolveSupportClass($container, $id);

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

    private function resolveSupportClass(ContainerBuilder $container, string $id): ?string
    {
        $definition = $container->getDefinition($id);
        $visited = [$id => true];

        // This pass runs before Symfony merges child service definitions.
        while (null === $definition->getClass() && $definition instanceof ChildDefinition) {
            $parent = $definition->getParent();
            if (isset($visited[$parent])) {
                throw new ServiceCircularReferenceException($parent, [...array_keys($visited), $parent]);
            }

            $visited[$parent] = true;
            $definition = $container->findDefinition($parent);
        }

        return $container->getReflectionClass($definition->getClass(), false)?->getName();
    }
}
