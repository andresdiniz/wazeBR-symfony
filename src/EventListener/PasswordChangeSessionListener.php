<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

final class PasswordChangeSessionListener implements EventSubscriberInterface
{
    private const SESSION_KEY = '_security_password_changed_at';

    public static function getSubscribedEvents(): array
    {
        return [
            LoginSuccessEvent::class => 'onLoginSuccess',
            KernelEvents::REQUEST => ['onKernelRequest', 0],
        ];
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();

        if (!$user instanceof User) {
            return;
        }

        $session = $event->getRequest()->getSession();

        if (!$session->isStarted()) {
            $session->start();
        }

        $session->set(self::SESSION_KEY, $user->getPasswordChangedAt()?->getTimestamp());
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $session = $request->getSession();

        if (!$session->isStarted()) {
            return;
        }

        $token = $this->getToken($request);

        if ($token === null || !$token->isAuthenticated()) {
            return;
        }

        $user = $token->getUser();

        if (!$user instanceof User) {
            return;
        }

        $sessionPasswordChangedAt = $session->get(self::SESSION_KEY);
        $currentPasswordChangedAt = $user->getPasswordChangedAt()?->getTimestamp();

        if ($sessionPasswordChangedAt === null) {
            $session->set(self::SESSION_KEY, $currentPasswordChangedAt);

            return;
        }

        if ($currentPasswordChangedAt !== null
            && $currentPasswordChangedAt > (int) $sessionPasswordChangedAt) {
            $session->invalidate();
        }
    }

    private function getToken(Request $request): ?TokenInterface
    {
        $token = $request->attributes->get('_security_main');

        return $token instanceof TokenInterface ? $token : null;
    }
}
