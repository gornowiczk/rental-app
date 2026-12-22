<?php

namespace App\Tests;

use App\Entity\Car;
use App\Entity\Reservation;
use App\Entity\ReservationChangeRequest;
use App\Entity\User;
use App\Service\ReservationStatusChange;
use App\Service\ReservationWorkflow;
use App\Tests\Support\RentalTestCase;

class ReservationDecisionTest extends RentalTestCase
{
    private User $renter;
    private Car $car;

    protected function setUp(): void
    {
        parent::setUp();
        $this->renter = $this->createUser('renter@decision.test');
        $this->car = $this->createCar($this->createUser('owner@decision.test'));
    }

    public function testAdminCannotRestoreReservationToOccupiedTerm(): void
    {
        $this->createReservation($this->car, $this->renter, 10, 15, Reservation::STATUS_ACCEPTED);
        $cancelled = $this->createReservation($this->car, $this->renter, 12, 18, Reservation::STATUS_CANCELLED);

        $this->changeStatusAsAdmin($cancelled, 'accepted');

        self::assertSame(['Nie można zmienić statusu: termin jest zajęty przez inną rezerwację.'], $this->flashes('warning'));
        $cancelled = $this->reload($cancelled);
        self::assertSame(Reservation::STATUS_CANCELLED, $cancelled->getStatus());
        self::assertSame(0, $this->countStatusLogs($cancelled));
    }

    public function testAdminDecisionIsLoggedAndRenterIsNotified(): void
    {
        $pending = $this->createReservation($this->car, $this->renter, 10, 15, Reservation::STATUS_PENDING);

        $this->changeStatusAsAdmin($pending, 'accepted');

        $pending = $this->reload($pending);
        self::assertSame(Reservation::STATUS_ACCEPTED, $pending->getStatus());
        self::assertSame(1, $this->countStatusLogs($pending));
        self::assertSame(1, $this->countNotifications($pending));
    }

    public function testBulkAcceptSkipsReservationsWithWrongStatus(): void
    {
        $pending = $this->createReservation($this->car, $this->renter, 10, 15, Reservation::STATUS_PENDING);
        $rejected = $this->createReservation($this->car, $this->renter, 20, 25, Reservation::STATUS_REJECTED);
        $this->client->loginUser($this->createUser('admin@decision.test', 'ROLE_ADMIN'));
        $token = $this->client->request('GET', '/admin/reservations')
            ->filter('form[action="/admin/reservations/bulk"] input[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/admin/reservations/bulk', [
            '_token' => $token,
            'action' => 'accept',
            'ids' => [$pending->getId(), $rejected->getId()],
        ]);

        self::assertSame(Reservation::STATUS_ACCEPTED, $this->reload($pending)->getStatus());
        self::assertSame(Reservation::STATUS_REJECTED, $this->reload($rejected)->getStatus());
    }

    public function testClosedReservationCannotBeAcceptedAgain(): void
    {
        $rejected = $this->createReservation($this->car, $this->renter, 10, 15, Reservation::STATUS_REJECTED);

        $result = static::getContainer()->get(ReservationWorkflow::class)->changeStatus(
            $rejected,
            Reservation::STATUS_ACCEPTED,
            $this->car->getOwner(),
            'test',
            [Reservation::STATUS_PENDING]
        );

        self::assertSame(ReservationStatusChange::NotAllowed, $result);
    }

    /** @dataProvider invalidNewTerms */
    public function testChangeRequestWithInvalidTermIsRejected(int $start, int $end, bool $available, string $message): void
    {
        $reservation = $this->createReservation($this->car, $this->renter, 10, 15, Reservation::STATUS_ACCEPTED);
        $this->client->loginUser($this->renter);
        $token = $this->client->request('GET', '/reservations/' . $reservation->getId())
            ->filter('form[action$="/request-change-dates"] input[name="_token"]')->attr('value');
        $this->car->setIsAvailable($available);
        $this->em->flush();

        $this->client->request('POST', '/reservations/' . $reservation->getId() . '/request-change-dates', [
            '_token' => $token,
            'new_start' => $this->day($start)->format('Y-m-d'),
            'new_end' => $this->day($end)->format('Y-m-d'),
        ]);

        self::assertSame([$message], $this->flashes('danger'));
        self::assertSame(0, $this->em->getRepository(ReservationChangeRequest::class)->count(['reservation' => $reservation]));
    }

    public static function invalidNewTerms(): iterable
    {
        yield 'przeszłość' => [-5, -2, true, 'Nie można zarezerwować terminu w przeszłości.'];
        yield 'auto wyłączone' => [20, 22, false, 'To auto jest obecnie wyłączone z wynajmu.'];
    }

    private function changeStatusAsAdmin(Reservation $reservation, string $status): void
    {
        $this->client->loginUser($this->createUser('admin@decision.test', 'ROLE_ADMIN'));
        $url = '/admin/reservations/' . $reservation->getId();
        $token = $this->client->request('GET', $url)->filter('form[action$="/status"] input[name="_token"]')->attr('value');
        $this->client->request('POST', $url . '/status', ['_token' => $token, 'status' => $status]);

        self::assertResponseRedirects($url);
    }
}
