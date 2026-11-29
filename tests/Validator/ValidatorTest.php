<?php

declare(strict_types=1);

namespace Nayzo\JsonSchemaValidatorBundle\Tests\Validator;

use League\OpenAPIValidation\PSR7\Exception\ValidationFailed;
use Nayzo\JsonSchemaValidatorBundle\Exception\ResponseValidationException;
use Nayzo\JsonSchemaValidatorBundle\Exception\ValidationException;
use Nayzo\JsonSchemaValidatorBundle\Validator\Validator;
use Nayzo\JsonSchemaValidatorBundle\Validator\ValidatorFactory;
use Nyholm\Psr7\Response as PsrResponse;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ValidatorTest extends TestCase
{
    public function testValidSymfonyMessages(): void
    {
        $validator = $this->ordersValidator();
        $request = Request::create('/orders', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"quantity":2}');

        self::assertTrue($validator->validate($request, '/orders', 'POST'));
        self::assertTrue($validator->validate(new JsonResponse(['id' => 42], 201), 'orders', 'post'));
    }

    public function testValidPsrMessages(): void
    {
        $validator = $this->ordersValidator();
        $request = new ServerRequest('POST', '/orders', ['Content-Type' => 'application/json'], '{"quantity":2}');
        $response = new PsrResponse(201, ['Content-Type' => 'application/json'], '{"id":42}');

        self::assertSame($request, $validator->resolvePayload($request));
        self::assertSame($response, $validator->resolvePayload($response));
        self::assertTrue($validator->validate($request, '/orders', 'POST'));
        self::assertTrue($validator->validate($response, '/orders', 'POST'));
    }

    /**
     * @dataProvider invalidRequests
     */
    public function testInvalidRequests(string $path, string $method, string $body): void
    {
        $request = new ServerRequest($method, $path, ['Content-Type' => 'application/json'], $body);

        try {
            $this->ordersValidator()->validate($request, $path, $method);
            self::fail('Invalid request was accepted.');
        } catch (ValidationException $failure) {
            self::assertSame(ValidationException::class, $failure::class);
            self::assertSame(ValidationException::MESSAGE, $failure->getMessage());
            self::assertInstanceOf(ValidationFailed::class, $failure->getPrevious());
        }
    }

    public static function invalidRequests(): iterable
    {
        yield 'malformed JSON' => ['/orders', 'POST', '{'];
        yield 'missing required field' => ['/orders', 'POST', '{}'];
        yield 'invalid field type' => ['/orders', 'POST', '{"quantity":"two"}'];
        yield 'unknown path' => ['/other', 'POST', '{"quantity":2}'];
        yield 'invalid path parameter' => ['/orders/0', 'GET', ''];
        yield 'double encoded path parameter' => ['/orders/%2534%2532', 'GET', ''];
    }

    public function testValidPathParameter(): void
    {
        self::assertTrue($this->ordersValidator()->validate(Request::create('/orders/42'), '/orders/42', 'GET'));
    }

    public function testPercentEncodedPathParameter(): void
    {
        $request = Request::create('/orders/%34%32');

        self::assertTrue($this->ordersValidator()->validate($request, $request->getPathInfo(), $request->getMethod()));
    }

    public function testSymfonyApplicationBaseUrlIsNotPartOfTheContractPath(): void
    {
        $request = Request::create('/shop/index.php/orders/42', server: [
            'SCRIPT_NAME' => '/shop/index.php',
            'SCRIPT_FILENAME' => '/var/www/shop/index.php',
        ]);

        self::assertSame('/shop/index.php', $request->getBaseUrl());
        self::assertTrue($this->ordersValidator()->validate($request, $request->getPathInfo(), $request->getMethod()));
    }

    public function testPathParameterAfterServerPrefix(): void
    {
        $validator = (new ValidatorFactory())->build(__DIR__ . '/../Fixtures/prefixed-orders.yaml');
        $path = '/orders/0/orders/42';

        self::assertTrue($validator->validate(new ServerRequest('GET', $path), $path, 'GET'));
    }

    public function testServerPrefixDoesNotSupplyThePathParameter(): void
    {
        $validator = (new ValidatorFactory())->build(__DIR__ . '/../Fixtures/prefixed-orders.yaml');
        $path = '/orders/42/orders/0';

        $this->expectException(ValidationException::class);

        $validator->validate(new ServerRequest('GET', $path), $path, 'GET');
    }

    public function testInvalidResponseHasItsOwnException(): void
    {
        $this->expectException(ResponseValidationException::class);

        $this->ordersValidator()->validate(new JsonResponse(['id' => 'not an integer'], 201), '/orders', 'POST');
    }

    public function testJsonContractSupportsOptionsAndTrace(): void
    {
        $validator = (new ValidatorFactory())->build(__DIR__ . '/../Fixtures/options.json');

        self::assertTrue($validator->validate(new ServerRequest('OPTIONS', '/orders'), '/orders', 'OPTIONS'));
        self::assertTrue($validator->validate(new PsrResponse(204), '/orders', 'TRACE'));
    }

    public function testUnsupportedHttpMethodIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported method: CONNECT');

        $this->ordersValidator()->validate(new PsrResponse(200), '/orders', 'CONNECT');
    }

    public function testUnsupportedPayloadIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported stdClass object received');

        $this->ordersValidator()->resolvePayload(new \stdClass());
    }

    public function testStreamedResponseIsRejectedWithoutRunningItsCallback(): void
    {
        $response = new StreamedResponse(static function (): void {
            self::fail('Validation must not run the response callback.');
        });

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Streamed and binary Symfony responses cannot be validated.');

        $this->ordersValidator()->validate($response, '/orders', 'POST');
    }

    public function testDirectoryIsNotAContractFile(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must be a readable file');

        (new ValidatorFactory())->build(__DIR__);
    }

    private function ordersValidator(): Validator
    {
        return (new ValidatorFactory())->build(__DIR__ . '/../Fixtures/orders.yaml');
    }
}
