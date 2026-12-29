<?php

namespace App\Tests;

use App\Entity\User;
use App\Security\LoginIpBlocker;
use App\Tests\Support\RentalTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AccountSecurityTest extends RentalTestCase
{
    private const PASSWORD = 'poprawne-haslo-1';

    private string $ip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ip = sprintf('10.%d.%d.%d', random_int(0, 255), random_int(0, 255), random_int(1, 254));
        $user = $this->createUser('login@security.test');
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        static::getContainer()->get(LoginIpBlocker::class)->unblock($this->ip);
        parent::tearDown();
    }

    public function testCorrectCredentialsLogUserIn(): void
    {
        $this->login(self::PASSWORD);

        self::assertStringEndsNotWith('/login', $this->client->getResponse()->headers->get('Location'));
    }

    public function testLoginWithoutCsrfTokenIsRejected(): void
    {
        $this->client->request('POST', '/login', ['_username' => 'login@security.test', '_password' => self::PASSWORD], [], ['REMOTE_ADDR' => $this->ip]);

        self::assertStringEndsWith('/login', $this->client->getResponse()->headers->get('Location'));
    }

    public function testIpIsBlockedAfterTooManyFailedLogins(): void
    {
        for ($i = 0; $i < LoginIpBlocker::MAX_FAILURES; ++$i) {
            $this->login('zle-haslo');
        }

        $this->login(self::PASSWORD);

        self::assertStringEndsWith('/login', $this->client->getResponse()->headers->get('Location'));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Zbyt wiele prób logowania');
    }

    public function testShortPasswordIsRejectedDuringRegistration(): void
    {
        $this->register('nowy@security.test', 'krotkie');

        self::assertNull($this->em->getRepository(User::class)->findOneBy(['email' => 'nowy@security.test']));
    }

    public function testInvalidEmailIsRejectedDuringRegistration(): void
    {
        $this->register('to-nie-jest-adres', self::PASSWORD);

        self::assertNull($this->em->getRepository(User::class)->findOneBy(['email' => 'to-nie-jest-adres']));
        self::assertStringContainsString('Podaj poprawny adres e-mail.', $this->client->getResponse()->getContent());
    }

    public function testDuplicateEmailIsRejectedDuringRegistration(): void
    {
        $this->register('login@security.test', self::PASSWORD);

        self::assertStringContainsString('Konto z tym adresem e-mail już istnieje.', $this->client->getResponse()->getContent());
    }

    public function testValidRegistrationCreatesAccount(): void
    {
        $this->register('nowy@security.test', self::PASSWORD);

        self::assertResponseRedirects('/login');
        self::assertNotNull($this->em->getRepository(User::class)->findOneBy(['email' => 'nowy@security.test']));
    }

    public function testRegistrationRequiresAcceptedTerms(): void
    {
        $this->register('nowy@security.test', self::PASSWORD, false);

        self::assertNull($this->em->getRepository(User::class)->findOneBy(['email' => 'nowy@security.test']));
        self::assertStringContainsString('Zaakceptuj regulamin, aby utworzyć konto.', $this->client->getResponse()->getContent());
    }

    public function testTermsArePublic(): void
    {
        $this->client->request('GET', '/regulamin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Regulamin serwisu CarRental');
    }

    public function testUserCanLogOut(): void
    {
        $this->client->loginUser($this->em->getRepository(User::class)->findOneBy(['email' => 'login@security.test']));
        $this->client->request('GET', '/logout');
        $this->client->request('GET', '/reservations');

        self::assertResponseRedirects('/login');
    }

    private function login(string $password): void
    {
        $server = ['REMOTE_ADDR' => $this->ip];
        $token = $this->client->request('GET', '/login', [], [], $server)->filter('input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/login', [
            '_username' => 'login@security.test',
            '_password' => $password,
            '_csrf_token' => $token,
        ], [], $server);
    }

    private function register(string $email, string $password, bool $acceptTerms = true): void
    {
        $form = $this->client->request('GET', '/register')->filter('form[name="registration_form"]')->form([
            'registration_form[firstName]' => 'Jan',
            'registration_form[lastName]' => 'Testowy',
            'registration_form[email]' => $email,
            'registration_form[plainPassword][first]' => $password,
            'registration_form[plainPassword][second]' => $password,
            'registration_form[acceptTerms]' => $acceptTerms,
        ]);
        $this->client->submit($form);
    }
}
