<?php

namespace App\Tests;

use App\Entity\Reservation;
use App\Entity\ReservationChangeRequest;
use App\Tests\Support\RentalTestCase;

class ReservationLifecycleTest extends RentalTestCase
{
    public function testRenterCancelsPendingReservation(): void
    {
        $reservation = $this->reservation(5, 8, Reservation::STATUS_PENDING);
        $this->client->loginUser($reservation->getUser());

        $this->submitAction($reservation, '/reservations/' . $reservation->getId() . '/cancel');

        $reservation = $this->reload($reservation);
        self::assertSame(Reservation::STATUS_CANCELLED, $reservation->getStatus());
        self::assertSame(1, $this->countStatusLogs($reservation));
    }

    public function testRenterCannotCancelLessThanDayBeforeStart(): void
    {
        $reservation = $this->reservation(5, 8, Reservation::STATUS_PENDING);
        $this->client->loginUser($reservation->getUser());
        $form = $this->client->request('GET', '/reservations/' . $reservation->getId())
            ->filter('form[action$="/cancel"]')->form();

        // Strona była otwarta wcześniej, a w chwili wysłania formularza najem rozpoczyna się już dzisiaj.
        $reservation->setStartDate($this->day(0));
        $this->em->flush();
        $this->client->submit($form);

        self::assertSame(Reservation::STATUS_PENDING, $this->reload($reservation)->getStatus());
    }

    public function testOwnerCompletesAcceptedReservation(): void
    {
        $reservation = $this->reservation(-3, 0, Reservation::STATUS_ACCEPTED);
        $this->client->loginUser($reservation->getCar()->getOwner());

        $this->submitAction($reservation, '/reservations/' . $reservation->getId() . '/complete');

        self::assertSame(Reservation::STATUS_COMPLETED, $this->reload($reservation)->getStatus());

        $this->client->followRedirect();
        $this->client->request('GET', '/reservations/' . $reservation->getId());
        self::assertSelectorTextContains('body', 'Właściciel: ' . $reservation->getCar()->getOwner()->getFullName());
        self::assertSelectorTextContains('body', 'Zakończono ręcznie przez właściciela');
        self::assertSelectorTextContains('body', '3 doby');
    }

    /** @dataProvider decisions */
    public function testOwnerDecidesAboutDateChange(string $decision, int $start, int $end, string $price): void
    {
        $reservation = $this->reservation(5, 8, Reservation::STATUS_ACCEPTED);
        $id = $reservation->getId();
        $owner = $reservation->getCar()->getOwner();
        $this->client->loginUser($reservation->getUser());

        $form = $this->client->request('GET', '/reservations/' . $id)
            ->filter('form[action="/reservations/' . $id . '/request-change-dates"]')->form();
        $form['new_start'] = $this->day(10)->format('Y-m-d');
        $form['new_end'] = $this->day(15)->format('Y-m-d');
        $this->client->submit($form);

        $request = $this->em->getRepository(ReservationChangeRequest::class)->findOneBy(['reservation' => $id]);
        self::assertNotNull($request);
        self::assertTrue($request->isPending());

        $this->client->loginUser($owner);
        $this->submitAction($reservation, '/reservations/change-request/' . $request->getId() . '/' . $decision);

        $reservation = $this->reload($reservation);
        self::assertSame($this->day($start)->format('Y-m-d'), $reservation->getStartDate()->format('Y-m-d'));
        self::assertSame($this->day($end)->format('Y-m-d'), $reservation->getEndDate()->format('Y-m-d'));
        self::assertSame($price, $reservation->getTotalPrice());
    }

    public static function decisions(): iterable
    {
        yield 'zgoda' => ['accept', 10, 15, '500.00'];
        yield 'odmowa' => ['reject', 5, 8, '300.00'];
    }

    private function reservation(int $start, int $end, string $status): Reservation
    {
        return $this->createReservation(
            $this->createCar($this->createUser('owner@lifecycle.test')),
            $this->createUser('renter@lifecycle.test'),
            $start,
            $end,
            $status
        );
    }

    private function submitAction(Reservation $reservation, string $action): void
    {
        $crawler = $this->client->request('GET', '/reservations/' . $reservation->getId());
        $this->client->submit($crawler->filter("form[action=\"$action\"]")->form());
        self::assertResponseRedirects();
    }
}
