<?php

declare(strict_types=1);

namespace Nayzo\JsonSchemaValidatorBundle\Tests\Functional\Fixtures;

use Nayzo\JsonSchemaValidatorBundle\Contract\JsonSchemaValidatorContractInterface;
use Nayzo\JsonSchemaValidatorBundle\DependencyInjection\ValidationSupportPass;
use Nayzo\JsonSchemaValidatorBundle\JsonSchemaValidatorBundle;
use Nayzo\JsonSchemaValidatorBundle\Validator\ValidatorFactory;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $validatorConfig
     * @param list<string>         $supportIds
     */
    public function __construct(
        private readonly string $tempDir,
        private readonly array $validatorConfig,
        private readonly array $supportIds,
        private readonly bool $useInheritedSupport = false,
    ) {
        parent::__construct('test', false);
    }

    public function registerBundles(): iterable
    {
        return [new FrameworkBundle(), new JsonSchemaValidatorBundle()];
    }

    public function getProjectDir(): string
    {
        return \dirname(__DIR__, 2);
    }

    public function getCacheDir(): string
    {
        return $this->tempDir . '/cache';
    }

    public function getLogDir(): string
    {
        return $this->tempDir . '/log';
    }

    public function createOrder(Request $request): Response
    {
        return match ($request->query->get('result')) {
            'client_error' => new JsonResponse(['error' => 'Order already exists'], Response::HTTP_CONFLICT),
            'invalid' => new JsonResponse(['id' => 'internal value'], Response::HTTP_CREATED),
            'missing' => throw new NotFoundHttpException(),
            'stream' => new StreamedResponse(static function (): void {
                echo 'streamed order';
            }),
            default => new JsonResponse(['id' => 42], Response::HTTP_CREATED),
        };
    }

    public function contractInfo(
        #[Target('ordersContract')]
        JsonSchemaValidatorContractInterface $contract,
        ValidatorFactory $factory,
    ): JsonResponse {
        $valid = $factory->build($contract->getContractFile())->validate(Request::create('/orders/42'), '/orders/42', 'GET');

        return new JsonResponse(['contract' => basename($contract->getContractFile()), 'valid' => $valid]);
    }

    public function plain(): Response
    {
        return new Response('not validated');
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['secret' => 'test', 'test' => true, 'http_method_override' => false, 'handle_all_throwables' => true]);
        $container->extension('nayzo_json_schema_validator', $this->validatorConfig);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        foreach ($this->supportIds as $id) {
            $services->set($id, OrderValidationSupport::class)->autowire()->autoconfigure();
        }

        if ($this->useInheritedSupport) {
            $services->set('app.order_support_base', OrderValidationSupport::class)->autowire()->abstract();
            $services->set('app.order_support_template')->parent('app.order_support_base')->abstract();
            $services->set('app.inherited_order_support')->parent('app.order_support_template')->tag(ValidationSupportPass::SUPPORT_TAG);
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('order_create', '/orders')->methods(['POST'])->controller([$this, 'createOrder']);
        $routes->add('contract_info', '/contract')->controller([$this, 'contractInfo']);
        $routes->add('plain', '/plain')->controller([$this, 'plain']);
    }
}
