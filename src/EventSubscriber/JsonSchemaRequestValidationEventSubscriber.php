<?php

declare(strict_types=1);

namespace Nayzo\JsonSchemaValidatorBundle\EventSubscriber;

use Symfony\Component\HttpKernel\Controller\ErrorController;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class JsonSchemaRequestValidationEventSubscriber extends AbstractJsonSchemaValidationEventSubscriber
{
    /**
     * @return array<string, string>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER => 'onKernelController',
        ];
    }

    public function onKernelController(ControllerEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $controller = $event->getController();
        if ($controller instanceof ErrorController || (\is_array($controller) && $controller[0] instanceof ErrorController) || !$this->isValidationSupported()) {
            return;
        }

        $request = $event->getRequest();

        $validator = $this->validatorFactory->build($this->validatorContract->getContractFile());

        $validator->validate($request, $request->getPathInfo(), $request->getMethod());
    }
}
