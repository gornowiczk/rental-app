<?php

namespace App\Tests;

use App\Entity\Car;
use App\Entity\CarServiceLog;
use App\Entity\Reservation;
use App\Tests\Support\RentalTestCase;
use Symfony\Component\DomCrawler\Form;

class CarManagementTest extends RentalTestCase
{
    public function testUserAddsCarWithPhoto(): void
    {
        $owner = $this->createUser('owner@car.test');
        $this->client->loginUser($owner);
        $photo = tempnam(sys_get_temp_dir(), 'car') . '.png';
        imagepng(imagecreatetruecolor(20, 20), $photo);

        $form = $this->form('/cars/add', 'car[brand]');
        $form['car[brand]'] = 'Skoda';
        $form['car[model]'] = 'Fabia';
        $form['car[year]'] = '2019';
        $form['car[registrationNumber]'] = 'TEST 1';
        $form['car[pricePerDay]'] = '120';
        $form['car[mainImage]']->upload($photo);
        $this->client->submit($form);
        unlink($photo);

        self::assertResponseRedirects('/cars/my');
        $car = $this->em->getRepository(Car::class)->findOneBy(['owner' => $owner]);
        self::assertNotNull($car);
        self::assertSame('Fabia', $car->getModel());
        $stored = static::getContainer()->getParameter('kernel.project_dir') . '/public/uploads/cars/' . $car->getMainImage();
        self::assertFileExists($stored);
        unlink($stored);

        $image = sprintf('img[src="/uploads/cars/%s"]', $car->getMainImage());
        $reservation = $this->createReservation($car, $this->createUser('renter@car.test'), 5, 8, Reservation::STATUS_PENDING);
        foreach (['/cars/my', '/owner/dashboard', '/reservations/' . $reservation->getId()] as $url) {
            $this->client->request('GET', $url);
            self::assertSelectorExists($image, $url);
        }
    }

    /** @dataProvider invalidCars */
    public function testCarWithInvalidDataIsNotSaved(string $field, string $value): void
    {
        $owner = $this->createUser('owner@car.test');
        $this->client->loginUser($owner);

        $form = $this->form('/cars/add', 'car[brand]');
        $form->setValues(['car[brand]' => 'Skoda', 'car[model]' => 'Fabia', 'car[year]' => '2019',
            'car[registrationNumber]' => 'TEST 1', 'car[pricePerDay]' => '120']);
        $form["car[$field]"] = $value;
        $this->client->submit($form);

        self::assertNull($this->em->getRepository(Car::class)->findOneBy(['owner' => $owner]));
    }

    public static function invalidCars(): iterable
    {
        yield 'brak numeru rejestracyjnego' => ['registrationNumber', ''];
        yield 'rok przed 1980' => ['year', '1979'];
        yield 'cena równa zero' => ['pricePerDay', '0'];
    }

    public function testOwnerEditsPausesAndDeletesCar(): void
    {
        $owner = $this->createUser('owner@car.test');
        $id = $this->createCar($owner)->getId();
        $this->client->loginUser($owner);

        $form = $this->form("/cars/$id/edit", 'car[brand]');
        $form['car[pricePerDay]'] = '150';
        $form['car[pausedUntil]'] = $this->day(5)->format('Y-m-d\TH:i');
        $this->client->submit($form);
        $this->em->clear();
        $car = $this->em->find(Car::class, $id);
        self::assertSame('150.00', $car->getPricePerDay());
        self::assertSame($this->day(5)->format('Y-m-d'), $car->getPausedUntil()->format('Y-m-d'));

        $this->submitAction("/owner/dashboard", "/cars/$id/toggle");
        $this->em->clear();
        self::assertFalse($this->em->find(Car::class, $id)->isAvailable());

        $this->submitAction('/cars/my', "/cars/delete/$id");
        $this->em->clear();
        self::assertNull($this->em->find(Car::class, $id));
    }

    public function testInspectionEntryUpdatesCar(): void
    {
        $owner = $this->createUser('owner@car.test');
        $id = $this->createCar($owner)->getId();
        $this->client->loginUser($owner);

        $form = $this->form("/cars/$id/service-log/add", 'car_service_log[title]');
        $form->setValues([
            'car_service_log[type]' => 'inspection',
            'car_service_log[serviceDate]' => '2026-06-10',
            'car_service_log[title]' => 'Przegląd roczny',
            'car_service_log[mileage]' => '81000',
        ]);
        $this->client->submit($form);

        self::assertResponseRedirects("/cars/$id");
        $this->em->clear();
        $car = $this->em->find(Car::class, $id);
        self::assertSame(1, $this->em->getRepository(CarServiceLog::class)->count(['car' => $car]));
        self::assertSame(81000, $car->getMileage());
        self::assertSame('2027-06-10', $car->getInspectionValidUntil()->format('Y-m-d'));
    }

    public function testOtherUserCannotAddServiceEntry(): void
    {
        $car = $this->createCar($this->createUser('owner@car.test'));
        $this->client->loginUser($this->createUser('stranger@car.test'));

        $this->client->request('GET', '/cars/' . $car->getId() . '/service-log/add');

        self::assertResponseStatusCodeSame(403);
    }

    private function form(string $url, string $field): Form
    {
        return $this->client->request('GET', $url)->filter("[name=\"$field\"]")->closest('form')->form();
    }

    private function submitAction(string $url, string $action): void
    {
        $this->client->submit($this->client->request('GET', $url)->filter("form[action=\"$action\"]")->form());
        self::assertResponseRedirects();
    }
}
