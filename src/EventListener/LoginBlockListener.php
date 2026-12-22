<?php

namespace App\EventListener;

use App\Entity\AdminLog;
use App\Security\LoginIpBlocker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

class LoginBlockListener
{
    public function __construct(
        private LoginIpBlocker $blocker,
        private EntityManagerInterface $em,
        private RequestStack $requestStack,
    ) {}

    /** Przerywa logowanie przed weryfikacją hasła. */
    public function onCheckPassport(CheckPassportEvent $event): void
    {
        $request = $this->requestStack->getCurrentRequest();

        if ($request?->attributes->get('_route') !== 'app_login') {
            return;
        }

        if ($this->blocker->isBlocked($request->getClientIp())) {
            throw new CustomUserMessageAuthenticationException('Zbyt wiele prób logowania. Spróbuj ponownie za 15 minut.');
        }
    }

    /** Zlicza nieudane próby i po przekroczeniu limitu blokuje adres IP. */
    public function onLoginFailure(LoginFailureEvent $event): void
    {
        $ip = $event->getRequest()->getClientIp();

        // Próby w trakcie blokady nie mogą jej przedłużać.
        if (!$ip || $this->blocker->isBlocked($ip)) {
            return;
        }

        $count = $this->blocker->registerFailure($ip);

        if ($count < LoginIpBlocker::MAX_FAILURES) {
            return;
        }

        $this->blocker->unblock($ip); // zeruje licznik na czas po blokadzie
        $this->blocker->block($ip);

        $log = new AdminLog();
        $log->setAdmin(null);
        $log->setAction('security.ip_blocked');
        $log->setEntity('User');
        $log->setEntityId(null);
        $log->setIp($ip);
        $log->setDetails([
            'reason' => 'too_many_failed_logins',
            'window_seconds' => LoginIpBlocker::FAILURE_WINDOW_SECONDS,
            'fails' => $count,
            'blocked_seconds' => LoginIpBlocker::BLOCK_SECONDS,
        ]);

        $this->em->persist($log);
        $this->em->flush();
    }
}
