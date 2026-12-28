<?php

namespace App\Tests\Entity;

use App\Entity\Reservation;
use PHPUnit\Framework\TestCase;

class ReservationPriceTest extends TestCase
{
    /** @dataProvider rentals */
    public function testTotalPriceIsDaysTimesDailyRate(string $start, string $end, string $rate, int $days, string $total): void
    {
        $reservation = $this->reservation($start, $end, $rate);

        self::assertSame($days, $reservation->getDurationInDays());
        self::assertSame($total, $reservation->getTotalPrice());
    }

    public static function rentals(): iterable
    {
        yield 'jedna doba' => ['2027-05-10', '2027-05-11', '120.00', 1, '120.00'];
        yield 'trzy doby' => ['2027-05-10', '2027-05-13', '120.00', 3, '360.00'];
        yield 'cena z groszami' => ['2027-05-10', '2027-05-13', '99.99', 3, '299.97'];
        yield 'przełom roku' => ['2027-12-30', '2028-01-02', '100.00', 3, '300.00'];
        yield 'luty w roku przestępnym' => ['2028-02-28', '2028-03-01', '100.00', 2, '200.00'];
    }

    public function testPriceIsRecalculatedAfterTermChange(): void
    {
        $reservation = $this->reservation('2027-05-10', '2027-05-13', '100.00');

        $reservation->setEndDate(new \DateTime('2027-05-15'));

        self::assertSame('500.00', $reservation->getTotalPrice());
    }

    private function reservation(string $start, string $end, string $rate): Reservation
    {
        return (new Reservation())
            ->setPricePerDay($rate)
            ->setStartDate(new \DateTime($start))
            ->setEndDate(new \DateTime($end));
    }
}
