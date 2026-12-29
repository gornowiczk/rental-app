<?php

namespace App\Tests;

use App\Entity\Invoice;
use App\Entity\Reservation;
use App\Service\InvoiceService;
use App\Tests\Support\RentalTestCase;

class DocumentGenerationTest extends RentalTestCase
{
    public function testSettlementIsIssuedByCarOwnerWithoutVat(): void
    {
        $reservation = $this->reservation(Reservation::STATUS_COMPLETED);

        $settlement = $this->issue($reservation);

        self::assertNotNull($settlement);
        self::assertSame('Anna Właścicielska', $settlement->getSellerName());
        self::assertSame('Jan Najemca', $settlement->getBuyerName());
        self::assertSame('500.00', $settlement->getGrossTotal());
        self::assertSame('0.00', $settlement->getVatAmount());
        self::assertMatchesRegularExpression('~^RN/' . date('m/Y') . '/\d{4}$~', $settlement->getInvoiceNumber());
        self::assertSame($settlement, $this->issue($reservation), 'Druga próba zwraca ten sam dokument.');
    }

    public function testSettlementNumbersAreConsecutive(): void
    {
        $first = $this->issue($this->reservation(Reservation::STATUS_COMPLETED));
        $second = $this->issue($this->reservation(Reservation::STATUS_COMPLETED, 'b'));

        self::assertSame((int) substr($first->getInvoiceNumber(), -4) + 1, (int) substr($second->getInvoiceNumber(), -4));
    }

    public function testSettlementCountsDaysAcrossClockChange(): void
    {
        $timezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Warsaw');

        try {
            $reservation = $this->reservation(Reservation::STATUS_COMPLETED);
            // W nocy z 27 na 28 marca 2027 r. zegary przesuwa się o godzinę do przodu.
            $reservation->setStartDate(new \DateTime('2027-03-26'));
            $reservation->setEndDate(new \DateTime('2027-03-29'));

            $settlement = $this->issue($reservation);

            self::assertSame(3, $settlement->getDays());
            self::assertSame('300.00', $settlement->getGrossTotal());
        } finally {
            date_default_timezone_set($timezone);
        }
    }

    public function testSettlementIsNotIssuedBeforeCompletion(): void
    {
        self::assertNull($this->issue($this->reservation(Reservation::STATUS_ACCEPTED)));
    }

    public function testParticipantDownloadsPdfDocuments(): void
    {
        $reservation = $this->reservation(Reservation::STATUS_COMPLETED);
        $this->issueAsRenter($reservation);

        foreach (['app_invoice_generate', 'app_contract_generate', 'app_protocol_generate'] as $route) {
            $this->client->request('GET', static::getContainer()->get('router')->generate($route, ['id' => $reservation->getId()]));

            self::assertResponseIsSuccessful();
            self::assertStringStartsWith('%PDF-', $this->client->getResponse()->getContent());
        }

        $protocol = static::getContainer()->get('twig')->render('contract/protocol.html.twig', ['reservation' => $reservation]);
        self::assertStringContainsString('Telefon: 600 100 200', $protocol, 'Protokół zawiera telefon właściciela.');
    }

    public function testContractAndProtocolRequireAcceptedReservation(): void
    {
        $reservation = $this->reservation(Reservation::STATUS_PENDING);
        $this->client->loginUser($reservation->getUser());

        foreach (['contract', 'protocol'] as $document) {
            $this->client->request('GET', '/' . $document . '/' . $reservation->getId());

            self::assertResponseRedirects();
        }
    }

    public function testStrangerCannotDownloadSettlement(): void
    {
        $reservation = $this->reservation(Reservation::STATUS_COMPLETED);
        $this->issueAsRenter($reservation);
        $this->client->loginUser($this->createUser('stranger@document.test'));

        $this->client->request('GET', '/reservations/' . $reservation->getId() . '/invoice');

        self::assertResponseStatusCodeSame(403);
    }

    private function issue(Reservation $reservation): ?Invoice
    {
        return static::getContainer()->get(InvoiceService::class)->ensureInvoiceForReservation($reservation);
    }

    private function issueAsRenter(Reservation $reservation): void
    {
        $this->client->loginUser($reservation->getUser());
        $crawler = $this->client->request('GET', '/reservations/' . $reservation->getId());
        $this->client->submit($crawler->filter('form[action$="/invoice/create"]')->form());

        self::assertResponseRedirects('/reservations/' . $reservation->getId() . '/invoice');
    }

    private function reservation(string $status, string $suffix = 'a'): Reservation
    {
        $owner = $this->createUser("owner-$suffix@document.test");
        $owner->setFirstName('Anna');
        $owner->setLastName('Właścicielska');
        $owner->setPhone('600 100 200');
        $reservation = $this->createReservation(
            $this->createCar($owner),
            $this->createUser("renter-$suffix@document.test"),
            -10,
            -5,
            $status
        );
        $reservation->setWantsInvoice(true);
        $reservation->setInvoiceName('Jan Najemca');
        $reservation->setInvoiceAddress('ul. Testowa 1, 76-200 Słupsk');
        $this->em->flush();

        return $reservation;
    }
}
