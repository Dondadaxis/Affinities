<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Entity\Profil;
use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ChargerProfilsCommandTest extends DatabaseTestCase
{
    public function testCommandeChargeDixProfilsMajeursEtEstIdempotente(): void
    {
        $tester = $this->commandTester();

        $tester->execute([]);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame('10 profil(s) ajouté(s).', trim($tester->getDisplay()));

        $tester->execute([]);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame('0 profil(s) ajouté(s).', trim($tester->getDisplay()));

        $profils = $this->entityManager()->getRepository(Profil::class)->findAll();
        self::assertCount(10, $profils);

        $pseudos = array_map(static fn (Profil $profil): ?string => $profil->getPseudo(), $profils);
        self::assertCount(10, array_unique($pseudos));

        $villes = array_map(static fn (Profil $profil): ?string => $profil->getVille(), $profils);
        $villes = array_values(array_unique($villes));
        sort($villes);
        self::assertSame(['Brest', 'Quimper', 'Rennes'], $villes);

        foreach ($profils as $profil) {
            self::assertGreaterThanOrEqual(18, $profil->getAge());
        }
    }

    public function testContrainteUnicitePseudoDansBase(): void
    {
        $this->commandTester()->execute([]);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->entityManager()->getConnection()->executeStatement(
            'INSERT INTO profil (pseudo, date_naissance, ville, description, date_inscription, actif) VALUES (?, ?, ?, ?, ?, ?)',
            [
                'Lune29',
                '1990-01-01',
                'Brest',
                'Doublon volontaire',
                (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
                1,
            ]
        );
    }

    private function commandTester(): CommandTester
    {
        $application = new Application($this->client->getKernel());

        return new CommandTester($application->find('app:charger-profils'));
    }
}
