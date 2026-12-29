<?php

namespace App\Tests;

use App\Entity\AdminLog;
use App\Entity\User;
use App\Tests\Support\RentalTestCase;

class AdminOperationsTest extends RentalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->client->loginUser($this->createUser('admin@operations.test', 'ROLE_ADMIN'));
    }

    public function testBlockingUserIsRecordedInAdminLog(): void
    {
        $user = $this->createUser('blokowany@operations.test');
        $id = $user->getId();

        $form = $this->client->request('GET', '/admin/users/' . $id)->filter("form[action=\"/admin/user/block/$id\"]")->form();
        $this->client->submit($form);

        self::assertResponseRedirects();
        $this->em->clear();
        self::assertTrue($this->em->find(User::class, $id)->isBlocked());
        self::assertSame(1, $this->em->getRepository(AdminLog::class)->count(['entityId' => $id, 'entity' => 'User']));
    }

    /** @dataProvider exports */
    public function testAdminExportsCsv(string $url, string $expected): void
    {
        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/csv; charset=UTF-8');
        self::assertStringContainsString($expected, $this->client->getResponse()->getContent());
    }

    public static function exports(): iterable
    {
        yield 'raport' => ['/admin/reports/export.csv', 'Liczba rezerwacji'];
        yield 'rezerwacje' => ['/admin/reservations/export.csv', 'start_date;end_date'];
    }
}
