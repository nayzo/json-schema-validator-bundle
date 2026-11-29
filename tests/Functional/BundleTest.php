<?php

declare(strict_types=1);

namespace Nayzo\JsonSchemaValidatorBundle\Tests\Functional;

use Nayzo\JsonSchemaValidatorBundle\Exception\ValidationException;
use Nayzo\JsonSchemaValidatorBundle\Tests\Functional\Fixtures\CountingValidatorFactory;
use Nayzo\JsonSchemaValidatorBundle\Tests\Functional\Fixtures\TestKernel;
use Nayzo\JsonSchemaValidatorBundle\Validator\ValidatorFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

final class BundleTest extends TestCase
{
    private string $tempDir;
    private ?TestKernel $kernel = null;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/nayzo_validator_' . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        (new Filesystem())->remove($this->tempDir);
    }

    public function testValidRequestAndResponseWithNamedSupportService(): void
    {
        $kernel = $this->boot();
        $factory = $this->observeValidation($kernel);
        $response = $kernel->handle($this->orderRequest('{"quantity":2}'));

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('{"id":42}', $response->getContent());
        self::assertSame(2, $factory->builds);
    }

    public function testInvalidRequestIsRejectedBeforeControllerAndItsErrorIsNotValidated(): void
    {
        $kernel = $this->boot();
        $factory = $this->observeValidation($kernel);
        // The controller would return 404 if it ran. The contract only describes a 201 response.
        $response = $kernel->handle($this->orderRequest('{"quantity":"invalid value"}', '?result=missing'));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertSame('{"error":{"message":"Request does not match the OpenAPI contract."}}', $response->getContent());
        self::assertSame(1, $factory->builds);
    }

    public function testEarlyUnauthorizedResponseKeepsItsChallenge(): void
    {
        $kernel = $this->boot();
        $factory = $this->observeValidation($kernel);
        $kernel->getContainer()->get('event_dispatcher')->addListener(KernelEvents::REQUEST, static function (RequestEvent $event): void {
            if ('order_create' === $event->getRequest()->attributes->get('_route')) {
                $event->setResponse(new Response('Authentication required', 401, ['WWW-Authenticate' => 'Basic realm="Orders"']));
            }
        }, 16);

        $response = $kernel->handle($this->orderRequest('{"quantity":2}'));

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('Basic realm="Orders"', $response->headers->get('WWW-Authenticate'));
        self::assertSame(0, $factory->builds);
    }

    public function testUndocumentedClientErrorReturnedByControllerIsValidated(): void
    {
        $kernel = $this->boot();
        $factory = $this->observeValidation($kernel);
        $response = $kernel->handle($this->orderRequest('{"quantity":2}', '?result=client_error'));

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('{"error":{"message":"Response does not match the OpenAPI contract."}}', $response->getContent());
        self::assertSame(2, $factory->builds);
    }

    public function testInvalidResponseIsAServerErrorEvenWithACustomRequestStatus(): void
    {
        $kernel = $this->boot(['validation_exception_status_code' => 400]);
        $response = $kernel->handle($this->orderRequest('{"quantity":2}', '?result=invalid'));

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('{"error":{"message":"Response does not match the OpenAPI contract."}}', $response->getContent());
        self::assertSame(400, $kernel->handle($this->orderRequest('{}'))->getStatusCode());
    }

    public function testControllerExceptionAndStreamedResponseAreNotValidated(): void
    {
        $kernel = $this->boot();

        self::assertSame(404, $kernel->handle($this->orderRequest('{"quantity":2}', '?result=missing'))->getStatusCode());

        $stream = $kernel->handle($this->orderRequest('{"quantity":2}', '?result=stream'));
        self::assertInstanceOf(StreamedResponse::class, $stream);
        $this->expectOutputString('streamed order');
        $stream->sendContent();
    }

    public function testValidationDoesNotChangeSubrequestsOrUnselectedRoutes(): void
    {
        $kernel = $this->boot();

        self::assertSame(201, $kernel->handle($this->orderRequest('{}'), HttpKernelInterface::SUB_REQUEST)->getStatusCode());
        self::assertSame('not validated', $kernel->handle(Request::create('/plain'))->getContent());
    }

    public function testContractAndValidatorFactoryAreAutowirable(): void
    {
        $response = $this->boot()->handle(Request::create('/contract'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"contract":"orders.yaml","valid":true}', $response->getContent());
    }

    public function testEnabledSubscribersSkipValidationWithoutASupportService(): void
    {
        $response = $this->boot(supportIds: [])->handle($this->orderRequest('{}', '?result=invalid'));

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('{"id":"internal value"}', $response->getContent());
    }

    public function testTaggedSupportServiceCanInheritItsClass(): void
    {
        $kernel = $this->boot(supportIds: [], useInheritedSupport: true);

        self::assertSame(422, $kernel->handle($this->orderRequest('{}'))->getStatusCode());
        self::assertSame(201, $kernel->handle($this->orderRequest('{"quantity":2}'))->getStatusCode());
    }

    public function testDefaultSubscribersAreOptIn(): void
    {
        $kernel = $this->boot(['resources' => ['orders' => ['contract_file_path' => '%kernel.project_dir%/Fixtures/orders.yaml']]]);

        self::assertSame(201, $kernel->handle($this->orderRequest('{}', '?result=invalid'))->getStatusCode());
    }

    public function testAnApplicationCanBootWithoutAnyContracts(): void
    {
        $this->kernel = new TestKernel($this->tempDir, [], []);

        self::assertSame(200, $this->kernel->handle(Request::create('/plain'))->getStatusCode());
    }

    public function testDisablingDefaultExceptionSubscriberLeavesTheExceptionToTheApplication(): void
    {
        $kernel = $this->boot(['enable_default_validation_exception_subscriber' => false]);
        $factory = $this->observeValidation($kernel);
        $kernel->getContainer()->get('event_dispatcher')->addListener(KernelEvents::EXCEPTION, static function (ExceptionEvent $event): void {
            if ($event->getThrowable() instanceof ValidationException) {
                $event->setResponse(new JsonResponse(['message' => 'Handled by the application'], 400));
            }
        }, -64);

        $response = $kernel->handle($this->orderRequest('{}'));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('{"message":"Handled by the application"}', $response->getContent());
        self::assertSame(1, $factory->builds);
    }

    public function testDuplicateSupportsAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('More than one validation support service is configured for resource "orders".');

        $this->boot(supportIds: ['app.order_validation', 'app.other_order_validation']);
    }

    public function testInvalidStatusCodeIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('validation_exception_status_code');

        $this->boot(['validation_exception_status_code' => 200]);
    }

    public function testMissingContractPathIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('contract_file_path');

        $this->boot(['resources' => ['orders' => []]]);
    }

    public function testMissingContractFileIsReportedWhenTheContractIsUsed(): void
    {
        $kernel = $this->boot(['resources' => ['orders' => [
            'contract_file_path' => '%kernel.project_dir%/Fixtures/missing.yaml',
            'enable_default_request_validation_subscriber' => true,
        ]]]);

        self::assertSame(200, $kernel->handle(Request::create('/plain'))->getStatusCode());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('missing.yaml" must be a readable file');
        $kernel->handle($this->orderRequest('{"quantity":2}'), HttpKernelInterface::MAIN_REQUEST, false);
    }

    private function boot(array $config = [], array $supportIds = ['app.order_validation'], bool $useInheritedSupport = false): TestKernel
    {
        $this->kernel = new TestKernel($this->tempDir, $config + [
            'resources' => [
                'orders' => [
                    'contract_file_path' => '%kernel.project_dir%/Fixtures/orders.yaml',
                    'enable_default_request_validation_subscriber' => true,
                    'enable_default_response_validation_subscriber' => true,
                ],
            ],
            'enable_default_validation_exception_subscriber' => true,
        ], $supportIds, $useInheritedSupport);
        $this->kernel->boot();

        return $this->kernel;
    }

    private function orderRequest(string $body, string $query = ''): Request
    {
        return Request::create('/orders' . $query, 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
    }

    private function observeValidation(TestKernel $kernel): CountingValidatorFactory
    {
        $factory = new CountingValidatorFactory();
        $kernel->getContainer()->get('test.service_container')->set(ValidatorFactory::class, $factory);

        return $factory;
    }
}
