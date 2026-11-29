<?php

declare(strict_types=1);

namespace Nayzo\JsonSchemaValidatorBundle\Validator;

use cebe\openapi\spec\Server;
use League\OpenAPIValidation\PSR7\Exception\ValidationFailed;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\PathFinder;
use League\OpenAPIValidation\PSR7\ResponseValidator;
use League\OpenAPIValidation\PSR7\RoutedServerRequestValidator;
use Nayzo\JsonSchemaValidatorBundle\Exception\ResponseValidationException;
use Nayzo\JsonSchemaValidatorBundle\Exception\ValidationException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class Validator
{
    public function __construct(
        private readonly RoutedServerRequestValidator $requestValidator,
        private readonly ResponseValidator $responseValidator,
    ) {
    }

    public function validate(object $payload, string $path, string $method): bool
    {
        $operationMethod = strtolower($method);
        if (!\in_array($operationMethod, ['get', 'post', 'put', 'delete', 'patch', 'head', 'options', 'trace'], true)) {
            throw new \InvalidArgumentException('Unsupported method: ' . $method);
        }

        $pathInfo = $payload instanceof Request ? $payload->getPathInfo() : null;
        $payload = $this->resolvePayload($payload);
        $path = '/' . ltrim($path, '/');
        $schema = $payload instanceof ResponseInterface ? $this->responseValidator->getSchema() : $this->requestValidator->getSchema();
        $operation = new OperationAddress($path, $operationMethod);

        $exactPath = null !== $schema->paths->getPath($path);
        if (!$exactPath) {
            // The routed validator needs the OpenAPI template to extract and validate path parameters.
            $operation = (new PathFinder($schema, $path, $operationMethod))->search()[0] ?? $operation;
        }

        try {
            if ($payload instanceof ResponseInterface) {
                $this->responseValidator->validate($operation, $payload);
            } else {
                $pathItem = $schema->paths->getPath($operation->path());
                $operationSpec = $pathItem?->getOperations()[$operationMethod] ?? null;
                if (null !== $pathItem && null !== $operationSpec) {
                    $servers = $operationSpec->servers ?: $pathItem->servers ?: $schema->servers;
                    $serverPaths = array_map(static fn (Server $server): string => rtrim((string) parse_url($server->url, \PHP_URL_PATH), '/'), $servers);
                    if ($exactPath) {
                        $serverPaths[] = '';
                    }

                    $operation = new RequestOperationAddress($operation->path(), $operationMethod, array_values($serverPaths), $pathInfo);
                }

                $this->requestValidator->validate($operation, $payload);
            }
        } catch (ValidationFailed $exception) {
            throw $payload instanceof ResponseInterface ? ResponseValidationException::buildException($exception) : ValidationException::buildException($exception);
        }

        return true;
    }

    public function resolvePayload(object $message): ResponseInterface|ServerRequestInterface
    {
        if ($message instanceof ResponseInterface || $message instanceof ServerRequestInterface) {
            return $message;
        }

        if ($message instanceof StreamedResponse || $message instanceof BinaryFileResponse) {
            throw new \InvalidArgumentException('Streamed and binary Symfony responses cannot be validated.');
        }

        $psr17Factory = new Psr17Factory();
        $psrHttpFactory = new PsrHttpFactory($psr17Factory, $psr17Factory, $psr17Factory, $psr17Factory);

        return match (true) {
            $message instanceof Request => $psrHttpFactory->createRequest($message),
            $message instanceof Response => $psrHttpFactory->createResponse($message),
            default => throw new \InvalidArgumentException(\sprintf('Unsupported %s object received', $message::class)),
        };
    }
}
