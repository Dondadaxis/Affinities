<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\DatabaseTestCase;
use App\Tests\Fixtures\InsertConcurrent;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Events;

final class BlocageTest extends DatabaseTestCase
{
    private int $luneId;
    private int $pixelId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->luneId = (int) $this->creerProfil('Lune29', 28, 'Brest')->getId();
        $this->pixelId = (int) $this->creerProfil('Pixel35', 31, 'Rennes')->getId();
        $this->creerProfil('Maree29', 26, 'Brest');
    }

    public function testBlocageRetireLeProfilDeDecouvrir(): void
    {
        $this->choisirProfil('Lune29');
        $crawler = $this->client->request('GET', '/profils/'.$this->pixelId);
        $form = $this->formulaireAction($crawler, '/profils/'.$this->pixelId.'/bloquer');

        $this->client->submit($form);

        self::assertResponseRedirects('/profils/'.$this->pixelId);
        self::assertSame(1, $this->nombreBlocages());
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('est maintenant bloqué', $crawler->filter('.flash-succes')->text());
        self::assertStringContainsString('Vous avez bloqué ce profil', $crawler->filter('.fiche-badges')->text());

        $crawler = $this->client->request('GET', '/decouvrir');
        self::assertCount(1, $crawler->filter('.grille .carte'));
        self::assertStringNotContainsString('Pixel35', $crawler->filter('.grille')->text());
        self::assertStringContainsString('Maree29', $crawler->filter('.grille')->text());
    }

    public function testProfilBloqueNePeutPlusEnvoyerCoeurAuBloqueur(): void
    {
        // Lune29 bloque Pixel35 : seul le trajet Pixel35 vers Lune29 doit être refusé.
        $this->creerBlocage('Lune29', 'Pixel35');
        $this->choisirProfil('Pixel35');
        $crawler = $this->client->request('GET', '/profils/'.$this->luneId);
        $form = $this->formulaireAction($crawler, '/profils/'.$this->luneId.'/coeur');

        $this->client->submit($form);

        self::assertResponseRedirects('/profils/'.$this->luneId);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('vous a bloqué', $crawler->filter('.flash-erreur')->text());
        self::assertSame(0, $this->nombreCoeurs());
    }

    public function testDoubleBlocageEstRefuseSansEcriture(): void
    {
        $this->choisirProfil('Lune29');
        $crawler = $this->client->request('GET', '/profils/'.$this->pixelId);
        $form = $this->formulaireAction($crawler, '/profils/'.$this->pixelId.'/bloquer');
        $this->creerBlocage('Lune29', 'Pixel35');

        $this->client->submit($form);

        self::assertResponseRedirects('/profils/'.$this->pixelId);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('déjà bloqué', $crawler->filter('.flash-erreur')->text());
        self::assertSame(1, $this->nombreBlocages());
    }

    public function testJetonCsrfInvalideEmpecheBlocage(): void
    {
        $this->choisirProfil('Lune29');
        $crawler = $this->client->request('GET', '/profils/'.$this->pixelId);
        $form = $this->formulaireAction($crawler, '/profils/'.$this->pixelId.'/bloquer');
        $form['_token'] = 'invalide';

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->nombreBlocages());
    }

    public function testContrainteUniciteBlocageDansBase(): void
    {
        $this->creerBlocage('Lune29', 'Pixel35');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->entityManager()->getConnection()->executeStatement(
            'INSERT INTO blocage (bloqueur_id, bloque_id) VALUES (?, ?)',
            [$this->luneId, $this->pixelId]
        );
    }

    public function testCollisionConcurrenteBlocageEstGereeAvecEntityManagerUtilisable(): void
    {
        // Conserver le même kernel pour observer le listener et le gestionnaire réinitialisé.
        $this->client->disableReboot();
        $em = $this->entityManager();
        $listener = new InsertConcurrent('blocage');
        $em->getEventManager()->addEventListener([Events::prePersist], $listener);

        try {
            $this->choisirProfil('Lune29');
            $crawler = $this->client->request('GET', '/profils/'.$this->pixelId);
            $this->client->submit($this->formulaireAction($crawler, '/profils/'.$this->pixelId.'/bloquer'));

            self::assertTrue($listener->aEteDeclenche());
            self::assertResponseRedirects('/profils/'.$this->pixelId);
            $newEm = $this->entityManager();
            self::assertTrue($newEm->isOpen());
            self::assertSame(1, (int) $newEm->getConnection()->fetchOne('SELECT 1'));

            $this->client->followRedirect();
            self::assertSelectorTextContains('.flash-erreur', 'déjà bloqué');
            self::assertSame(1, $this->nombreBlocages());
        } finally {
            $listener->close();
        }
    }
}
