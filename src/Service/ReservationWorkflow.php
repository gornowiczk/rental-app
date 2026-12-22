<?php

namespace App\Service;

use App\Entity\Car;
use App\Entity\Reservation;
use App\Entity\User;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Wspólne reguły zmiany rezerwacji dla właściciela, najemcy i administratora.
 */
final class ReservationWorkflow
{
    private const BLOCKING_STATUSES = [
        Reservation::STATUS_PENDING,
        Reservation::STATUS_ACCEPTED,
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ReservationRepository $reservations,
        private readonly ReservationStatusLogService $statusLog,
        private readonly NotificationService $notifier,
        private readonly RequestStack $requestStack,
    ) {
    }

    /**
     * Wykonuje operację w transakcji z blokadą wiersza pojazdu. Równoległe próby
     * zajęcia terminu tego samego auta czekają na siebie, więc kontrola kolizji
     * i zapis są niepodzielne.
     *
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public function withCarLock(Car $car, callable $operation): mixed
    {
        return $this->em->wrapInTransaction(function () use ($car, $operation) {
            $this->em->lock($car, LockMode::PESSIMISTIC_WRITE);

            return $operation();
        });
    }

    /**
     * @param list<string>|null $allowedFrom statusy, z których wolno wykonać zmianę; null = dowolny
     */
    public function changeStatus(
        Reservation $reservation,
        string $newStatus,
        ?User $actor,
        string $note,
        ?array $allowedFrom = null,
    ): ReservationStatusChange {
        $result = $this->withCarLock($reservation->getCar(), function () use ($reservation, $newStatus, $actor, $note, $allowedFrom) {
            // Status mógł się zmienić, zanim uzyskaliśmy blokadę.
            $this->em->refresh($reservation);
            $oldStatus = $reservation->getStatus();

            if ($oldStatus === $newStatus || ($allowedFrom !== null && !in_array($oldStatus, $allowedFrom, true))) {
                return ReservationStatusChange::NotAllowed;
            }

            if (in_array($newStatus, self::BLOCKING_STATUSES, true) && $this->reservations->hasOverlapForCar(
                $reservation->getCar()->getId(),
                $reservation->getStartDate(),
                $reservation->getEndDate(),
                $reservation->getId()
            )) {
                return ReservationStatusChange::Collision;
            }

            $reservation->setStatus($newStatus);
            $this->updateCancellationData($reservation, $actor);

            $request = $this->requestStack->getCurrentRequest();
            $this->statusLog->log(
                $reservation,
                $actor,
                $oldStatus,
                $newStatus,
                $request?->getClientIp(),
                $request?->headers->get('User-Agent'),
                $note
            );

            return ReservationStatusChange::Changed;
        });

        if ($result === ReservationStatusChange::Changed) {
            $this->notify($reservation, $actor);
        }

        return $result;
    }

    private function updateCancellationData(Reservation $reservation, ?User $actor): void
    {
        if ($reservation->getStatus() !== Reservation::STATUS_CANCELLED) {
            $reservation->setCancelledAt(null);
            $reservation->setCancelledBy(null);
            $reservation->setCancelReason(null);

            return;
        }

        $byRenter = $actor === $reservation->getUser();
        $reservation->setCancelledAt(new \DateTimeImmutable());
        $reservation->setCancelledBy($byRenter ? 'tenant' : 'admin');
        $reservation->setCancelReason($byRenter ? 'Anulowano przez najemcę.' : 'Anulowano przez administratora.');
    }

    private function notify(Reservation $reservation, ?User $actor): void
    {
        match ($reservation->getStatus()) {
            Reservation::STATUS_ACCEPTED => $this->notifier->reservationAccepted($reservation),
            Reservation::STATUS_REJECTED => $this->notifier->reservationRejected($reservation),
            Reservation::STATUS_COMPLETED => $this->notifier->reservationCompleted($reservation),
            Reservation::STATUS_CANCELLED => $this->notifier->reservationCancelled($reservation, $actor !== $reservation->getUser()),
            default => null,
        };
    }
}
