<?php

namespace App\Tests;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ResetPasswordControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private UserRepository $userRepository;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $container = static::getContainer();

        /** @var EntityManagerInterface $em */
        $em = $container->get('doctrine')->getManager();
        $this->em = $em;

        $this->userRepository = $container->get(UserRepository::class);

        $existingUser = $this->userRepository->findOneBy([
            'email' => 'me@example.com',
        ]);

        if ($existingUser) {
            $connection = $this->em->getConnection();

            $connection->executeStatement(
                'DELETE FROM reset_password_request WHERE user_id = ?',
                [$existingUser->getId()]
            );

            $this->em->remove($existingUser);
            $this->em->flush();
        }
    }

    public function testResetPasswordPageLoads(): void
    {
        $this->client->request('GET', '/reset-password');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form');
    }

    public function testResetPasswordRequestForExistingUser(): void
    {
        $user = (new User())
            ->setEmail('me@example.com')
            ->setPassword('test-password');

        $this->em->persist($user);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/reset-password');

        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form')->form([
            'reset_password_request_form[email]' => 'me@example.com',
        ]);

        $this->client->submit($form);

        self::assertResponseRedirects('/reset-password/check-email');
    }

    public function testLinkFromEmailChangesPassword(): void
    {
        $user = (new User())->setEmail('me@example.com')->setPassword('test-password');
        $this->em->persist($user);
        $this->em->flush();
        $this->client->disableReboot();

        $crawler = $this->client->request('GET', '/reset-password');
        $this->client->submit($crawler->filter('form')->form(['reset_password_request_form[email]' => 'me@example.com']));

        self::assertEmailCount(1);
        preg_match('~/reset-password/reset/[A-Za-z0-9]+~', self::getMailerMessage()->getHtmlBody(), $link);
        $this->client->request('GET', $link[0]);
        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->filter('form')->form([
            'change_password_form[plainPassword][first]' => 'Nowe-Haslo-2026!',
            'change_password_form[plainPassword][second]' => 'Nowe-Haslo-2026!',
        ]));

        self::assertResponseRedirects('/');
        $this->em->clear();
        $user = $this->userRepository->findOneBy(['email' => 'me@example.com']);
        self::assertTrue(static::getContainer()->get('security.user_password_hasher')->isPasswordValid($user, 'Nowe-Haslo-2026!'));

        $this->client->request('GET', $link[0]);
        $this->client->followRedirect();
        self::assertResponseRedirects('/reset-password', null, 'Link działa tylko raz.');
    }
}
