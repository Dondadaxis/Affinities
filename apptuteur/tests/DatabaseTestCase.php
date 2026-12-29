<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Blocage;
use App\Entity\Coeur;
use App\Entity\Profil;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;

/**
 * Base des tests fonctionnels avec réinitialisation des tables avant chaque scénario.
 *
 * Utiliser tests/run-functional.sh pour garantir une base MySQL jetable dédiée.
 */
abstract class DatabaseTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();

        $connection = $this->entityManager()->getConnection();
        $database = (string) ($connection->getParams()['dbname'] ?? '');
        TestOwner::assertOwned($database);

        $current = $connection->fetchOne('SELECT DATABASE()');
        if ($current !== $database) {
            throw new \LogicException(sprintf('Connexion de test inattendue : %s.', (string) $current));
        }

        $connection->executeStatement('SET FOREIGN_KEY_CHECKS=0');
        try {
            $connection->executeStatement('TRUNCATE TABLE blocage');
            $connection->executeStatement('TRUNCATE TABLE coeur');
            $connection->executeStatement('TRUNCATE TABLE profil');
        } finally {
            $connection->executeStatement('SET FOREIGN_KEY_CHECKS=1');
        }
        $this->entityManager()->clear();
    }

    protected function entityManager(): EntityManagerInterface
    {
        return $this->client->getContainer()->get('doctrine')->getManager();
    }

    protected function dateNaissance(int $age): string
    {
        return (new \DateTimeImmutable('today'))->modify('-'.$age.' years')->format('Y-m-d');
    }

    protected function creerProfil(
        string $pseudo,
        int $age,
        string $ville,
        bool $actif = true
    ): Profil {
        $profil = (new Profil())
            ->setPseudo($pseudo)
            ->setDateNaissance(new \DateTimeImmutable($this->dateNaissance($age)))
            ->setVille($ville)
            ->setDescription('Présentation de '.$pseudo)
            ->setActif($actif);

        $em = $this->entityManager();
        $em->persist($profil);
        $em->flush();

        return $profil;
    }

    protected function profil(string $pseudo): Profil
    {
        $profil = $this->entityManager()->getRepository(Profil::class)->findOneBy(['pseudo' => $pseudo]);
        self::assertNotNull($profil, sprintf('Profil absent : %s.', $pseudo));

        return $profil;
    }

    protected function creerCoeur(string $emetteur, string $destinataire): Coeur
    {
        $coeur = (new Coeur())
            ->setEmetteur($this->profil($emetteur))
            ->setDestinataire($this->profil($destinataire));

        $em = $this->entityManager();
        $em->persist($coeur);
        $em->flush();

        return $coeur;
    }

    /**
     * Crée un blocage orienté : $bloqueur bloque $bloque, sans créer le trajet inverse.
     */
    protected function creerBlocage(string $bloqueur, string $bloque): Blocage
    {
        $blocage = (new Blocage())
            ->setBloqueur($this->profil($bloqueur))
            ->setBloque($this->profil($bloque));

        $em = $this->entityManager();
        $em->persist($blocage);
        $em->flush();

        return $blocage;
    }

    protected function nombreCoeurs(): int
    {
        return (int) $this->entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM coeur');
    }

    protected function nombreBlocages(): int
    {
        return (int) $this->entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM blocage');
    }

    protected function nombreProfilsAvecPseudo(string $pseudo): int
    {
        return (int) $this->entityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM profil WHERE pseudo = ?',
            [$pseudo]
        );
    }

    protected function formulaireAction(Crawler $crawler, string $action): Form
    {
        $forms = $crawler->filter(sprintf('form[action="%s"]', $action));
        self::assertCount(1, $forms, sprintf('Formulaire introuvable : %s.', $action));

        return $forms->form();
    }

    protected function choisirProfil(string $pseudo): void
    {
        $id = (int) $this->profil($pseudo)->getId();
        $crawler = $this->client->request('GET', '/demo/connexion');
        $form = $this->formulaireAction($crawler, '/demo/connexion/'.$id);

        $this->client->submit($form);
        self::assertResponseRedirects('/profils');
    }

    protected function deconnecter(): void
    {
        $crawler = $this->client->request('GET', '/');
        $form = $this->formulaireAction($crawler, '/demo/deconnexion');

        $this->client->submit($form);
        self::assertResponseRedirects('/demo/connexion');
    }
}
