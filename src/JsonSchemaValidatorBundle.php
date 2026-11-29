<?php

declare(strict_types=1);

namespace Nayzo\JsonSchemaValidatorBundle;

use Nayzo\JsonSchemaValidatorBundle\Configurator\ValidationSubscriberSupportInterface;
use Nayzo\JsonSchemaValidatorBundle\Contract\JsonSchemaValidatorContract;
use Nayzo\JsonSchemaValidatorBundle\Contract\JsonSchemaValidatorContractInterface;
use Nayzo\JsonSchemaValidatorBundle\DependencyInjection\ValidationSupportPass;
use Nayzo\JsonSchemaValidatorBundle\EventSubscriber\JsonSchemaExceptionEventSubscriber;
use Nayzo\JsonSchemaValidatorBundle\EventSubscriber\JsonSchemaRequestValidationEventSubscriber;
use Nayzo\JsonSchemaValidatorBundle\EventSubscriber\JsonSchemaResponseValidationEventSubscriber;
use Nayzo\JsonSchemaValidatorBundle\Validator\ValidatorFactory;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\String\u;

class JsonSchemaValidatorBundle extends AbstractBundle
{
    protected string $extensionAlias = 'nayzo_json_schema_validator';

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new ValidationSupportPass());
        $container->registerForAutoconfiguration(ValidationSubscriberSupportInterface::class)
            ->addTag(ValidationSupportPass::SUPPORT_TAG);
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('resources')
                    ->info('OpenAPI contract resources')
                    ->useAttributeAsKey('contract_name')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('contract_file_path')
                                ->isRequired()
                                ->cannotBeEmpty()
                                ->validate()
                                    ->ifTrue(static fn (mixed $path): bool => !\is_string($path) || '' === trim($path))
                                    ->thenInvalid('The contract file path must be a non-empty string.')
                                ->end()
                            ->end()
                            ->booleanNode('enable_default_request_validation_subscriber')->defaultFalse()->end()
                            ->booleanNode('enable_default_response_validation_subscriber')->defaultFalse()->end()
                        ->end()
                    ->end()
                ->end()
                ->booleanNode('enable_default_validation_exception_subscriber')->defaultFalse()->end()
                ->integerNode('validation_exception_status_code')
                    ->info('Status code for request validation failures')
                    ->defaultValue(Response::HTTP_UNPROCESSABLE_ENTITY)
                    ->min(400)
                    ->max(499)
                ->end()
            ->end();
    }

    /**
     * @param array{
     *     resources: array<string, array{
     *         contract_file_path: string,
     *         enable_default_request_validation_subscriber: bool,
     *         enable_default_response_validation_subscriber: bool
     *     }>,
     *     enable_default_validation_exception_subscriber: bool,
     *     validation_exception_status_code: int
     * } $config
     */
    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $container->register(ValidatorFactory::class);

        foreach ($config['resources'] as $name => $resource) {
            $contractId = 'nayzo.json_schema_validator_contract.' . mb_strtolower((string) $name);
            $argument = u((string) $name)->camel()->toString() . 'Contract';
            $alias = JsonSchemaValidatorContractInterface::class . ' $' . $argument;

            if ($container->hasDefinition($contractId) || $container->hasAlias($alias)) {
                throw new \InvalidArgumentException(\sprintf('OpenAPI resource "%s" has a conflicting service name or autowiring alias.', $name));
            }

            $container->register($contractId, JsonSchemaValidatorContract::class)
                ->setArgument('$contractFile', $resource['contract_file_path']);
            $container->setAlias($alias, $contractId);

            foreach (['request' => JsonSchemaRequestValidationEventSubscriber::class, 'response' => JsonSchemaResponseValidationEventSubscriber::class] as $type => $class) {
                if ($resource['enable_default_' . $type . '_validation_subscriber']) {
                    $container->register(ValidationSupportPass::subscriberId($type, (string) $name), $class)
                        ->setArguments([new Reference(ValidatorFactory::class), new Reference($contractId)])
                        ->setAutoconfigured(true);
                }
            }
        }

        if ($config['enable_default_validation_exception_subscriber']) {
            $container->register(JsonSchemaExceptionEventSubscriber::class)
                ->setArgument('$validationExceptionStatusCode', $config['validation_exception_status_code'])
                ->setAutoconfigured(true);
        }
    }
}
