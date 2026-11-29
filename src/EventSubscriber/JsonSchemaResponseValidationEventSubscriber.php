<?php

declare(strict_types=1);

namespace Nayzo\JsonSchemaValidatorBundle\EventSubscriber;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\FinishRequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class JsonSchemaResponseValidationEventSubscriber extends AbstractJsonSchemaValidationEventSubscriber
{
    private const EXCEPTION_RESPONSE = '_nayzo_json_schema_validator_exception_response';

    /**
     * @return array<string, string|array{string, int}>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::RESPONSE => 'onKernelResponse',
            KernelEvents::EXCEPTION => ['onKernelException', 256],
            KernelEvents::FINISH_REQUEST => 'onKernelFinishRequest',
        ];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();

        if ($request->attributes->has(self::EXCEPTION_RESPONSE)
            || $response instanceof StreamedResponse
            || $response instanceof BinaryFileResponse
            || !$this->isValidationSupported()) {
            return;
        }

        $validator = $this->validatorFactory->build($this->validatorContract->getContractFile());

        $validator->validate($response, $request->getPathInfo(), $request->getMethod());
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        // Symfony dispatches kernel.response again for responses created by exception handlers.
        $event->getRequest()->attributes->set(self::EXCEPTION_RESPONSE, true);
    }

    public function onKernelFinishRequest(FinishRequestEvent $event): void
    {
        $event->getRequest()->attributes->remove(self::EXCEPTION_RESPONSE);
    }
}
