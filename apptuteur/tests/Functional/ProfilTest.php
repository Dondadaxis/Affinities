<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Profil;
use App\Tests\DatabaseTestCase;
use App\Tests\Fixtures\InsertConcurrent;
use App\Tests\Fixtures\ThrowUniqueConstraint;
use Doctrine\ORM\Events;

final class ProfilTest extends DatabaseTestCase
{
    private int $pixelId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerProfil('Lune29', 28, 'Brest');
        $this->pixelId = (int) $this->creerProfil('Pixel35', 31, 'Rennes')->getId();
    }

    public function testFormulaireInvalideEstRenduDirectementSansEcriture(): void
    {
        $crawler = $this->client->request('GET', '/profils/nouveau');
        $form = $this->formulaireAction($crawler, '/profils/nouveau');

        $crawler = $this->client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $crawler->filter('.erreur')->count());
        self::assertSame(2, (int) $this->entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM profil'));
    }

    public function testCollisionConcurrentePseudoALaCreationEstGeree(): void
    {
        // Conserver le même kernel pour observer le listener et le gestionnaire réinitialisé.
        $this->client->disableReboot();
        $em = $this->entityManager();
        $listener = new InsertConcurrent('profil');
        $em->getEventManager()->addEventListener([Events::prePersist, Events::preUpdate], $listener);

        try {
            $crawler = $this->client->request('GET', '/profils/nouveau');
            $form = $this->formulaireAction($crawler, '/profils/nouveau');
            $form['pseudo'] = 'RaceCreation';
            $form['dateNaissance'] = $this->dateNaissance(30);
            $form['ville'] = 'Brest';
            $form['description'] = 'Profil de test';
            $form['accroche'] = '';

            $this->client->submit($form);

            self::assertTrue($listener->aEteDeclenche());
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('.erreur', 'Ce pseudo est déjà utilisé');
            self::assertSame(1, $this->nombreProfilsAvecPseudo('RaceCreation'));
            $newEm = $this->entityManager();
            self::assertTrue($newEm->isOpen());
            self::assertSame(1, (int) $newEm->getConnection()->fetchOne('SELECT 1'));
            self::assertNotNull($newEm->getRepository(Profil::class)->findOneBy(['pseudo' => 'RaceCreation']));
        } finally {
            $listener->close();
        }
    }

    public function testCollisionConcurrentePseudoALaModificationEstGeree(): void
    {
        // Conserver le même kernel pour observer le listener et le gestionnaire réinitialisé.
        $this->client->disableReboot();
        $em = $this->entityManager();
        $listener = new InsertConcurrent('profil');
        $em->getEventManager()->addEventListener([Events::prePersist, Events::preUpdate], $listener);

        try {
            $crawler = $this->client->request('GET', '/profils/'.$this->pixelId.'/modifier');
            $form = $this->formulaireAction($crawler, '/profils/'.$this->pixelId.'/modifier');
            $form['pseudo'] = 'RaceModification';

            $this->client->submit($form);

            self::assertTrue($listener->aEteDeclenche());
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('.erreur', 'Ce pseudo est déjà utilisé');
            self::assertSame(1, $this->nombreProfilsAvecPseudo('RaceModification'));
            self::assertSame('Pixel35', $this->profil('Pixel35')->getPseudo());
            $newEm = $this->entityManager();
            self::assertTrue($newEm->isOpen());
            self::assertSame(1, (int) $newEm->getConnection()->fetchOne('SELECT 1'));
            self::assertNotNull($newEm->getRepository(Profil::class)->findOneBy(['pseudo' => 'RaceModification']));
        } finally {
            $listener->close();
        }
    }

    public function testCollisionPseudoNonConfirmeeEstRelancee(): void
    {
        $this->client->disableReboot();
        $em = $this->entityManager();
        $em->getEventManager()->addEventListener([Events::prePersist, Events::preUpdate], new ThrowUniqueConstraint());

        $crawler = $this->client->request('GET', '/profils/nouveau');
        $form = $this->formulaireAction($crawler, '/profils/nouveau');
        $form['pseudo'] = 'SansCollision';
        $form['dateNaissance'] = $this->dateNaissance(30);
        $form['ville'] = 'Brest';
        $form['description'] = 'Profil de test';
        $form['accroche'] = '';

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(500);
        self::assertStringNotContainsString('Ce pseudo est déjà utilisé', (string) $this->client->getResponse()->getContent());
        self::assertSame(0, $this->nombreProfilsAvecPseudo('SansCollision'));
        self::assertTrue($this->entityManager()->isOpen());
    }
}
