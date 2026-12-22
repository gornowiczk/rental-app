<?php

namespace App\Tests\Support;

use App\Entity\Car;
use App\Entity\Reservation;
use App\Entity\ReservationStatusLog;
use App\Entity\User;
use App\Entity\Notification;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Wspólne dane testowe; każdy test działa we własnej, wycofywanej transakcji. */
abstract class RentalTestCase extends WebTestCase
{
    protected KernelBrowser $client;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get('doctrine')->getManager();
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        while ($this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }

        $this->em->clear();
        parent::tearDown();
    }

    protected function createUser(string $email, string $role = 'ROLE_USER'): User
    {
        $user = new User();
        $user->setEmail($email);
        $user->setPassword('test-password');
        $user->setRoles([$role]);
        $user->setPhone('600700800');
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    protected function createCar(User $owner): Car
    {
        $car = new Car();
        $car->setOwner($owner);
        $car->setBrand('Audi');
        $car->setModel('A6');
        $car->setYear(2020);
        $car->setRegistrationNumber('TEST-' . random_int(1000, 9999));
        $car->setPricePerDay('100.00');
        $car->setLocation('Gdynia');
        $car->setIsAvailable(true);
        $this->em->persist($car);
        $this->em->flush();

        return $car;
    }

    protected function createReservation(Car $car, User $renter, int $startDay, int $endDay, string $status): Reservation
    {
        $reservation = new Reservation();
        $reservation->setCar($car);
        $reservation->setUser($renter);
        $reservation->setStartDate($this->day($startDay));
        $reservation->setEndDate($this->day($endDay));
        $reservation->setPricePerDay($car->getPricePerDay());
        $reservation->setStatus($status);
        $this->em->persist($reservation);
        $this->em->flush();

        return $reservation;
    }

    protected function day(int $offset): \DateTime
    {
        return new \DateTime(sprintf('today %+d days', $offset));
    }

    protected function reload(Reservation $reservation): Reservation
    {
        $id = $reservation->getId();
        $this->em->clear();

        return $this->em->find(Reservation::class, $id);
    }

    protected function countStatusLogs(Reservation $reservation): int
    {
        return $this->em->getRepository(ReservationStatusLog::class)->count(['reservation' => $reservation]);
    }

    protected function countNotifications(Reservation $reservation): int
    {
        return $this->em->getRepository(Notification::class)->count(['reservation' => $reservation]);
    }

    protected function flashes(string $type): array
    {
        return $this->client->getRequest()->getSession()->getFlashBag()->get($type);
    }
}
