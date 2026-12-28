<?php

namespace App\Tests;

use App\Tests\Support\RentalTestCase;

class CarFilterTest extends RentalTestCase
{
    /**
     * @dataProvider filters
     *
     * @param list<string> $expected
     */
    public function testListShowsOnlyMatchingCars(array $query, array $expected): void
    {
        $owner = $this->createUser('owner@filter.test');
        foreach ([
            ['Testmarka', 'Mały', 2015, '80.00', 'Testowo', true],
            ['Testmarka', 'Średni', 2019, '150.00', 'Innowo', true],
            ['Testmarka', 'Duży', 2023, '300.00', 'Testowo', false],
        ] as [$brand, $model, $year, $price, $location, $available]) {
            $car = $this->createCar($owner);
            $car->setBrand($brand)->setModel($model)->setYear($year)->setPricePerDay($price);
            $car->setLocation($location)->setIsAvailable($available);
        }
        $this->em->flush();

        $crawler = $this->client->request('GET', '/cars/all', ['brand' => 'Testmarka'] + $query);

        self::assertResponseIsSuccessful();
        self::assertSame($expected, $crawler->filter('.cars-item-card strong')->each(
            static fn ($node) => str_replace('Testmarka ', '', trim($node->text()))
        ));
    }

    public static function filters(): iterable
    {
        yield 'marka' => [[], ['Duży', 'Średni', 'Mały']];
        yield 'model' => [['model' => 'Średni'], ['Średni']];
        yield 'rocznik od' => [['yearFrom' => 2019], ['Duży', 'Średni']];
        yield 'rocznik do' => [['yearTo' => 2019], ['Średni', 'Mały']];
        yield 'zakres cen' => [['priceMin' => 100, 'priceMax' => 200], ['Średni']];
        yield 'lokalizacja' => [['location' => 'Testowo'], ['Duży', 'Mały']];
        yield 'tylko dostępne' => [['isAvailable' => 1], ['Średni', 'Mały']];
        yield 'kilka filtrów' => [['location' => 'Testowo', 'priceMax' => 100], ['Mały']];
        yield 'brak wyników' => [['priceMin' => 1000], []];
        yield 'sortowanie po cenie' => [['sortBy' => 'pricePerDay', 'order' => 'ASC'], ['Mały', 'Średni', 'Duży']];
        yield 'niedozwolone sortowanie' => [['sortBy' => 'id; DROP TABLE car', 'order' => 'x'], ['Duży', 'Średni', 'Mały']];
    }
}
