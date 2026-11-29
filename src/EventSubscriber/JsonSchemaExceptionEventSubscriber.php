<?php

declare(strict_types=1);

namespace Nayzo\JsonSchemaValidatorBundle\EventSubscriber;

use Nayzo\JsonSchemaValidatorBundle\Exception\ResponseValidationException;
use Nayzo\JsonSchemaValidatorBundle\Exception\ValidationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class JsonSchemaExceptionEventSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly int $validationExceptionStatusCode)
    {
    }

    /**
     * @return array<string, string>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::EXCEPTION => 'onValidationException',
        ];
    }

    public function onValidationException(ExceptionEvent $event): void
    {
        $failure = $event->getThrowable();
        if (!$failure instanceof ValidationException) {
            return;
        }

        $isResponseFailure = $failure instanceof ResponseValidationException;

        $event->setResponse(new JsonResponse(
            ['error' => ['message' => $isResponseFailure ? ResponseValidationException::MESSAGE : ValidationException::MESSAGE]],
            $isResponseFailure ? Response::HTTP_INTERNAL_SERVER_ERROR : $this->validationExceptionStatusCode,
        ));
    }
}
