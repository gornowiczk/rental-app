<?php

namespace App\Tests;

use App\Entity\Reservation;
use App\Tests\Support\RentalTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

class ReservationCommandTest extends RentalTestCase
{
    public function testOnlyFinishedReservationsAreCompleted(): void
    {
        $car = $this->createCar($this->createUser('owner@command.test'));
        $renter = $this->createUser('renter@command.test');
        $finished = $this->createReservation($car, $renter, -5, -1, Reservation::STATUS_ACCEPTED);
        $current = $this->createReservation($car, $renter, -1, 0, Reservation::STATUS_ACCEPTED);
        $command = new CommandTester((new Application(static::$kernel))->find('app:reservations:complete'));

        $command->execute(['--dry-run' => true]);
        self::assertSame(Reservation::STATUS_ACCEPTED, $this->reload($finished)->getStatus());

        $command->execute([]);
        self::assertSame(Reservation::STATUS_COMPLETED, $this->reload($finished)->getStatus());
        self::assertSame(Reservation::STATUS_ACCEPTED, $this->reload($current)->getStatus());
    }
}
