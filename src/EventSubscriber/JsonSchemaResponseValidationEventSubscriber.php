<?php

declare(strict_types=1);

namespace Nayzo\JsonSchemaValidatorBundle\EventSubscriber;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\FinishRequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class JsonSchemaResponseValidationEventSubscriber extends AbstractJsonSchemaValidationEventSubscriber
{
    private const CONTROLLER_REACHED = '_nayzo_json_schema_validator_controller_reached';

    /**
     * @return array<string, string|array{string, int}>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER => 'onKernelController',
            KernelEvents::RESPONSE => 'onKernelResponse',
            KernelEvents::EXCEPTION => ['onKernelException', 256],
            KernelEvents::FINISH_REQUEST => 'onKernelFinishRequest',
        ];
    }

    public function onKernelController(ControllerEvent $event): void
    {
        if ($event->isMainRequest()) {
            $event->getRequest()->attributes->set(self::CONTROLLER_REACHED, true);
        }
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();

        if (!$request->attributes->has(self::CONTROLLER_REACHED)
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
        if ($event->isMainRequest()) {
            $event->getRequest()->attributes->remove(self::CONTROLLER_REACHED);
        }
    }

    public function onKernelFinishRequest(FinishRequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $event->getRequest()->attributes->remove(self::CONTROLLER_REACHED);
        }
    }
}
