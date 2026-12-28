<?php

namespace App\Tests;

use App\Entity\User;
use App\Tests\Support\RentalTestCase;
use Symfony\Component\DomCrawler\Crawler;

class ProfileNipTest extends RentalTestCase
{
    /** @dataProvider values */
    public function testProfileAcceptsOnlyNip(string $value, bool $valid): void
    {
        $user = $this->createUser('profile@nip.test');
        $user->setFirstName('Jan');
        $user->setLastName('Testowy');
        $user->setAddress('Testowa 1');
        $this->em->flush();
        $this->client->loginUser($user);

        $form = $this->profileForm();
        $form['user_edit[nip]'] = $value;
        $this->client->submit($form);

        $this->em->clear();
        $saved = $this->em->getRepository(User::class)->findOneBy(['email' => 'profile@nip.test']);
        if ($valid) {
            self::assertResponseRedirects();
            self::assertSame($value === '' ? null : $value, $saved->getNip());

            return;
        }

        self::assertNull($saved->getNip());
        self::assertStringContainsString('NIP składa się z 10 cyfr.', $this->client->getResponse()->getContent());
    }

    public static function values(): iterable
    {
        yield 'NIP' => ['1234567890', true];
        yield 'NIP z myślnikami' => ['123-456-78-90', true];
        yield 'puste pole' => ['', true];
        yield 'jedenaście cyfr jak w PESEL' => ['12345678901', false];
        yield 'litery' => ['ABC4567890', false];
    }

    public function testOldPeselIsNotCopiedToReservation(): void
    {
        $car = $this->createCar($this->createUser('owner@nip.test'));
        $renter = $this->createUser('renter@nip.test');
        $renter->setNip('12345678901');
        $this->em->flush();
        $this->client->loginUser($renter);

        $crawler = $this->client->request('GET', '/reservations/cars/' . $car->getId() . '/confirm', [
            'start' => $this->day(3)->format('Y-m-d'),
            'end' => $this->day(6)->format('Y-m-d'),
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame('', (string) $crawler->filter('[name="reservation_confirm[invoiceNip]"]')->attr('value'));
    }

    private function profileForm(): \Symfony\Component\DomCrawler\Form
    {
        return $this->client->request('GET', static::getContainer()->get('router')->generate('app_user_edit'))
            ->filter('form')->reduce(static fn (Crawler $node) => $node->filter('[name="user_edit[nip]"]')->count() > 0)
            ->form();
    }
}
