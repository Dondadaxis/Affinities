<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Coeur;
use App\Entity\Profil;
use App\Tests\DatabaseTestCase;
use App\Tests\Fixtures\InsertConcurrent;
use App\Tests\Fixtures\ThrowUniqueConstraint;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Events;
use Symfony\Component\DomCrawler\Form;

final class CoeurTest extends DatabaseTestCase
{
    private int $luneId;
    private int $pixelId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->luneId = (int) $this->creerProfil('Lune29', 28, 'Brest')->getId();
        $this->pixelId = (int) $this->creerProfil('Pixel35', 31, 'Rennes')->getId();
    }

    public function testEnvoiSansProfilAvecJetonValideNeEcritPas(): void
    {
        $this->choisirProfil('Lune29');
        $form = $this->formulaireCoeur('Pixel35');
        $this->deconnecter();

        $this->client->submit($form);

        self::assertResponseRedirects('/demo/connexion');
        self::assertSame(0, $this->nombreCoeurs());
    }

    public function testAutoEnvoiEstRefuseSansEcriture(): void
    {
        $this->choisirProfil('Pixel35');
        $form = $this->formulaireCoeur('Lune29');
        $this->choisirProfil('Lune29');

        $this->client->submit($form);

        self::assertResponseRedirects('/profils/'.$this->luneId);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-erreur', 'vous envoyer un cœur');
        self::assertSame(0, $this->nombreCoeurs());
    }

    public function testDoublonEstRefuseEtUneSeuleLigneReste(): void
    {
        $this->choisirProfil('Lune29');
        $form = $this->formulaireCoeur('Pixel35');

        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-succes', 'Cœur envoyé');

        // Rejouer le même formulaire simule un double-clic alors que la fiche ne le réaffiche plus.
        $this->client->submit($form);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash-erreur', 'déjà envoyé');
        self::assertSame(1, $this->nombreCoeurs());
    }

    public function testMatchApparaitChezLesDeuxPuisDisparaitApresRetrait(): void
    {
        $this->choisirProfil('Lune29');
        $this->client->submit($this->formulaireCoeur('Pixel35'));
        $this->client->followRedirect();

        $this->choisirProfil('Pixel35');
        $this->client->submit($this->formulaireCoeur('Lune29'));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-succes', "C'est un match avec Lune29");

        $crawler = $this->client->request('GET', '/mes-coeurs');
        self::assertStringContainsString('Lune29', $crawler->filter('.section-coeurs')->eq(0)->text());

        $this->choisirProfil('Lune29');
        $crawler = $this->client->request('GET', '/mes-coeurs');
        self::assertStringContainsString('Pixel35', $crawler->filter('.section-coeurs')->eq(0)->text());

        $coeurId = (int) $this->entityManager()->getConnection()->fetchOne(
            'SELECT id FROM coeur WHERE emetteur_id = ? AND destinataire_id = ?',
            [$this->luneId, $this->pixelId]
        );
        $form = $this->formulaireAction($crawler, '/coeurs/'.$coeurId.'/retirer');
        $this->client->submit($form);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash-succes', 'Le cœur a été retiré');
        self::assertSame(1, $this->nombreCoeurs());

        $repository = $this->entityManager()->getRepository(Coeur::class);
        self::assertCount(0, $repository->findMatchs($this->profil('Lune29')));
        self::assertCount(0, $repository->findMatchs($this->profil('Pixel35')));
    }

    public function testRetraitDuCoeurDUnAutreProfilEstInterdit(): void
    {
        $this->choisirProfil('Lune29');
        $this->client->submit($this->formulaireCoeur('Pixel35'));
        $this->client->followRedirect();

        $coeurId = (int) $this->entityManager()->getConnection()->fetchOne('SELECT id FROM coeur LIMIT 1');
        $crawler = $this->client->request('GET', '/mes-coeurs');
        $form = $this->formulaireAction($crawler, '/coeurs/'.$coeurId.'/retirer');

        $this->choisirProfil('Pixel35');
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, $this->nombreCoeurs());
    }

    public function testJetonCsrfInvalideEmpecheEcriture(): void
    {
        $this->choisirProfil('Lune29');
        $form = $this->formulaireCoeur('Pixel35');
        $form['_token'] = 'invalide';

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->nombreCoeurs());
    }

    public function testContrainteUniciteCoeurDansBase(): void
    {
        $this->creerCoeur('Lune29', 'Pixel35');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->entityManager()->getConnection()->executeStatement(
            'INSERT INTO coeur (date_envoi, emetteur_id, destinataire_id) VALUES (?, ?, ?)',
            [(new \DateTimeImmutable())->format('Y-m-d H:i:s'), $this->luneId, $this->pixelId]
        );
    }

    public function testCollisionConcurrenteCoeurEstGereeAvecEntityManagerUtilisable(): void
    {
        // Conserver le même kernel pour observer le listener et le gestionnaire réinitialisé.
        $this->client->disableReboot();
        $em = $this->entityManager();
        $listener = new InsertConcurrent('coeur');
        $em->getEventManager()->addEventListener([Events::prePersist], $listener);

        try {
            $this->choisirProfil('Lune29');
            $this->client->submit($this->formulaireCoeur('Pixel35'));

            self::assertTrue($listener->aEteDeclenche());
            self::assertResponseRedirects('/profils/'.$this->pixelId);
            $newEm = $this->entityManager();
            self::assertTrue($newEm->isOpen());
            self::assertSame(1, (int) $newEm->getConnection()->fetchOne('SELECT 1'));
            self::assertNotNull($newEm->getRepository(Coeur::class)->findOneBy([
                'emetteur' => $newEm->getReference(Profil::class, $this->luneId),
                'destinataire' => $newEm->getReference(Profil::class, $this->pixelId),
            ]));

            $this->client->followRedirect();
            self::assertSelectorTextContains('.flash-erreur', 'Cœur déjà envoyé');
            self::assertSame(1, $this->nombreCoeurs());
        } finally {
            $listener->close();
        }
    }

    public function testCollisionNonConfirmeeEstRelancee(): void
    {
        $this->client->disableReboot();
        $em = $this->entityManager();
        $em->getEventManager()->addEventListener([Events::prePersist], new ThrowUniqueConstraint());

        $this->choisirProfil('Lune29');
        $this->client->submit($this->formulaireCoeur('Pixel35'));

        self::assertResponseStatusCodeSame(500);
        self::assertStringNotContainsString('Cœur déjà envoyé', (string) $this->client->getResponse()->getContent());
        self::assertSame(0, $this->nombreCoeurs());
        self::assertTrue($this->entityManager()->isOpen());
    }

    private function formulaireCoeur(string $cible): Form
    {
        $id = (int) $this->profil($cible)->getId();
        $crawler = $this->client->request('GET', '/profils/'.$id);

        return $this->formulaireAction($crawler, '/profils/'.$id.'/coeur');
    }
}
