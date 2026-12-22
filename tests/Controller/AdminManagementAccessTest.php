<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\Support\RentalTestCase;

/** Kontami administratorów zarządza wyłącznie superadministrator. */
class AdminManagementAccessTest extends RentalTestCase
{
    /** @dataProvider managementRequests */
    public function testRegularAdminCannotManageAdmins(string $method, string $path): void
    {
        $target = $this->createUser('cel@admins.test');
        $this->client->loginUser($this->createUser('admin@admins.test', 'ROLE_ADMIN'));

        $this->client->request($method, sprintf($path, $target->getId()));

        self::assertResponseStatusCodeSame(403);
    }

    public static function managementRequests(): iterable
    {
        yield 'lista administratorów' => ['GET', '/admin/admins'];
        yield 'utworzenie administratora' => ['POST', '/admin/admins'];
        yield 'zmiana ról' => ['POST', '/admin/admins/%d/update-roles'];
        yield 'usunięcie konta' => ['POST', '/admin/admins/%d/delete'];
    }

    public function testSuperAdminCanCreateAdmin(): void
    {
        $superAdmin = $this->createUser('super@admins.test');
        $superAdmin->setRoles(['ROLE_ADMIN', 'ROLE_SUPER_ADMIN']);
        $this->em->flush();
        $this->client->loginUser($superAdmin);
        $form = $this->client->request('GET', '/admin/admins')->filter('input[name="_action"][value="create"]')->closest('form')->form([
            'email' => 'nowy@admins.test',
            'password' => 'Bezpieczne-haslo-123',
        ]);
        $this->client->submit($form);

        self::assertResponseRedirects('/admin/admins');
        $created = $this->em->getRepository(User::class)->findOneBy(['email' => 'nowy@admins.test']);
        self::assertNotNull($created);
        self::assertContains('ROLE_ADMIN', $created->getRoles());
    }
}
