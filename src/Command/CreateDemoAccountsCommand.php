<?php

namespace App\Command;

use App\Entity\Car;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:create-demo-accounts',
    description: 'Tworzy konta demonstracyjne: użytkownik, właściciel z autem i administrator'
)]
final class CreateDemoAccountsCommand extends Command
{
    private const ACCOUNTS = [
        'uzytkownik@demo.example' => ['Jan', 'Demo', ['ROLE_USER']],
        'wlasciciel@demo.example' => ['Anna', 'Demo', ['ROLE_USER']],
        'administrator@demo.example' => ['Adam', 'Demo', ['ROLE_ADMIN']],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $users = $this->em->getRepository(User::class);

        foreach (self::ACCOUNTS as $email => [$firstName, $lastName, $roles]) {
            $password = (string) $io->askHidden(sprintf('Hasło dla %s (min. 12 znaków)', $email));

            if (mb_strlen($password) < 12) {
                $io->error('Hasło musi mieć co najmniej 12 znaków. Nic nie zapisano.');

                return Command::FAILURE;
            }

            $user = $users->findOneBy(['email' => $email]) ?? (new User())->setEmail($email);
            $user->setFirstName($firstName);
            $user->setLastName($lastName);
            $user->setPhone('600 000 000');
            $user->setAddress('ul. Przykładowa 1, 76-200 Słupsk');
            $user->setRoles($roles);
            $user->setPassword($this->passwordHasher->hashPassword($user, $password));
            $this->em->persist($user);

            if ($email === 'wlasciciel@demo.example' && ($user->getId() === null || $user->getCars()->isEmpty())) {
                $this->em->persist($this->createCar($user));
            }
        }

        $this->em->flush();
        $io->success('Konta demonstracyjne są gotowe: ' . implode(', ', array_keys(self::ACCOUNTS)));

        return Command::SUCCESS;
    }

    private function createCar(User $owner): Car
    {
        $car = new Car();
        $car->setOwner($owner);
        $car->setBrand('Toyota');
        $car->setModel('Corolla');
        $car->setYear(2021);
        $car->setRegistrationNumber('GS DEMO1');
        $car->setPricePerDay('180.00');
        $car->setLocation('Słupsk');
        $car->setIsAvailable(true);

        return $car;
    }
}
