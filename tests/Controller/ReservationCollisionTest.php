<?php

namespace App\Tests;

use App\Entity\Reservation;
use App\Tests\Support\RentalTestCase;

class ReservationCollisionTest extends RentalTestCase
{
    /**
     * Istniejąca rezerwacja zajmuje dni 10-15.
     *
     * @dataProvider terms
     */
    public function testTermAgainstExistingReservation(int $start, int $end, bool $free): void
    {
        $car = $this->createCar($this->createUser('owner@collision.test'));
        $this->createReservation($car, $this->createUser('first@collision.test'), 10, 15, Reservation::STATUS_ACCEPTED);
        $this->client->loginUser($this->createUser('second@collision.test'));

        $this->openConfirmation($car->getId(), $start, $end);

        if ($free) {
            self::assertResponseIsSuccessful();

            return;
        }

        self::assertResponseRedirects('/cars/' . $car->getId());
        self::assertSame(['Termin jest zajęty.'], $this->flashes('danger'));
    }

    public static function terms(): iterable
    {
        yield 'przed rezerwacją' => [5, 9, true];
        yield 'zwrot w dniu rozpoczęcia' => [5, 10, true];
        yield 'nachodzi na początek' => [8, 12, false];
        yield 'wewnątrz' => [11, 14, false];
        yield 'ten sam termin' => [10, 15, false];
        yield 'obejmuje całość' => [8, 20, false];
        yield 'odbiór w dniu zwrotu' => [15, 18, true];
    }

    /**
     * Terminy graniczne bez udziału innych rezerwacji.
     *
     * @dataProvider boundaryTerms
     */
    public function testBoundaryTerm(int $start, int $end, ?string $error): void
    {
        $car = $this->createCar($this->createUser('owner@collision.test'));
        $this->client->loginUser($this->createUser('renter@collision.test'));

        $this->openConfirmation($car->getId(), $start, $end);

        if ($error === null) {
            self::assertResponseIsSuccessful();

            return;
        }

        self::assertResponseRedirects('/cars/' . $car->getId());
        self::assertSame([$error], $this->flashes('danger'));
    }

    public static function boundaryTerms(): iterable
    {
        yield 'jedna doba' => [3, 4, null];
        yield 'odbiór dzisiaj' => [0, 1, null];
        yield 'odbiór i zwrot tego samego dnia' => [3, 3, 'Data zakończenia musi być późniejsza niż data rozpoczęcia.'];
        yield 'zwrot przed odbiorem' => [5, 3, 'Data zakończenia musi być późniejsza niż data rozpoczęcia.'];
        yield 'odbiór wczoraj' => [-1, 2, 'Nie można zarezerwować terminu w przeszłości.'];
    }

    public function testRejectedAndCancelledReservationsDoNotBlockTerm(): void
    {
        $car = $this->createCar($this->createUser('owner@collision.test'));
        $renter = $this->createUser('first@collision.test');
        $this->createReservation($car, $renter, 10, 15, Reservation::STATUS_REJECTED);
        $this->createReservation($car, $renter, 10, 15, Reservation::STATUS_CANCELLED);
        $this->client->loginUser($renter);

        $this->openConfirmation($car->getId(), 10, 15);

        self::assertResponseIsSuccessful();
    }

    public function testReservationIsCreatedWithPriceHistoryAndNotification(): void
    {
        $car = $this->createCar($this->createUser('owner@collision.test'));
        $this->client->loginUser($this->createUser('renter@collision.test'));
        $crawler = $this->openConfirmation($car->getId(), 3, 6);

        $form = $crawler->filter('form')->reduce(
            static fn ($node) => $node->filter('[name="reservation_confirm[phoneNumber]"]')->count() > 0
        )->form();
        self::assertSame('600700800', $form['reservation_confirm[phoneNumber]']->getValue());
        $form['reservation_confirm[rentalLocation]'] = 'Gdynia';
        $form['reservation_confirm[acceptTerms]']->tick();
        $this->client->submit($form);

        self::assertResponseRedirects('/reservations');
        $reservation = $this->em->getRepository(Reservation::class)->findOneBy(['car' => $car]);
        self::assertNotNull($reservation);
        self::assertSame(Reservation::STATUS_PENDING, $reservation->getStatus());
        self::assertSame('300.00', $reservation->getTotalPrice());
        self::assertSame(1, $this->countStatusLogs($reservation));
        self::assertSame(1, $this->countNotifications($reservation));
    }

    public function testReservationRequiresAcceptedTerms(): void
    {
        $car = $this->createCar($this->createUser('owner@collision.test'));
        $this->client->loginUser($this->createUser('renter@collision.test'));
        $form = $this->openConfirmation($car->getId(), 3, 6)->filter('form[name="reservation_confirm"]')->form();
        $form['reservation_confirm[rentalLocation]'] = 'Gdynia';
        $this->client->submit($form);

        self::assertNull($this->em->getRepository(Reservation::class)->findOneBy(['car' => $car]));
        self::assertStringContainsString('Zaakceptuj regulamin, aby złożyć rezerwację.', $this->client->getResponse()->getContent());
    }

    public function testCalendarLeavesReturnDayFree(): void
    {
        $car = $this->createCar($this->createUser('owner@collision.test'));
        $this->createReservation($car, $this->createUser('first@collision.test'), 10, 15, Reservation::STATUS_PENDING);

        $this->client->request('GET', '/cars/' . $car->getId() . '/availability');

        $events = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame($this->day(10)->format('Y-m-d'), $events[0]['start']);
        self::assertSame($this->day(15)->format('Y-m-d'), $events[0]['end']);
    }

    private function openConfirmation(int $carId, int $start, int $end): \Symfony\Component\DomCrawler\Crawler
    {
        return $this->client->request('GET', '/reservations/cars/' . $carId . '/confirm', [
            'start' => $this->day($start)->format('Y-m-d'),
            'end' => $this->day($end)->format('Y-m-d'),
        ]);
    }
}
