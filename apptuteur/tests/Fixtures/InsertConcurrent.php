<?php

declare(strict_types=1);

namespace App\Tests\Fixtures;

use App\Entity\Blocage;
use App\Entity\Coeur;
use App\Entity\Profil;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\Persistence\Event\LifecycleEventArgs;

/**
 * Simule une insertion concurrente sur une seconde connexion pendant un événement Doctrine.
 *
 * Cette fixture vérifie la gestion des collisions d'unicité sans modifier le code applicatif.
 */
final class InsertConcurrent
{
    private ?Connection $connection = null;
    private bool $done = false;

    public function __construct(private readonly string $type)
    {
        if (!in_array($type, ['coeur', 'profil', 'blocage'], true)) {
            throw new \InvalidArgumentException('Type d’insertion concurrente inconnu.');
        }
    }

    public function prePersist(PrePersistEventArgs $args): void
    {
        $this->inserer($args);
    }

    public function preUpdate(PreUpdateEventArgs $args): void
    {
        $this->inserer($args);
    }

    public function aEteDeclenche(): bool
    {
        return $this->done;
    }

    public function close(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    private function inserer(LifecycleEventArgs $args): void
    {
        $entity = $args->getObject();
        if ($this->done || !$this->concerne($entity)) {
            return;
        }
        $this->done = true;

        $em = $args->getObjectManager();
        if (!$em instanceof EntityManagerInterface) {
            throw new \LogicException('EntityManager Doctrine attendu.');
        }

        $params = $em->getConnection()->getParams();
        unset($params['url']);
        $this->connection = DriverManager::getConnection($params);

        if ($entity instanceof Coeur) {
            $date = $entity->getDateEnvoi();
            if ($date === null) {
                throw new \LogicException('Date d’envoi absente.');
            }
            $this->connection->executeStatement(
                'INSERT INTO coeur (date_envoi, emetteur_id, destinataire_id) VALUES (?, ?, ?)',
                [
                    $date->format('Y-m-d H:i:s'),
                    $entity->getEmetteur()?->getId(),
                    $entity->getDestinataire()?->getId(),
                ]
            );

            return;
        }

        if ($entity instanceof Blocage) {
            $this->connection->executeStatement(
                'INSERT INTO blocage (bloqueur_id, bloque_id) VALUES (?, ?)',
                [
                    $entity->getBloqueur()?->getId(),
                    $entity->getBloque()?->getId(),
                ]
            );

            return;
        }

        if (!$entity instanceof Profil) {
            return;
        }
        $naissance = $entity->getDateNaissance();
        $inscription = $entity->getDateInscription();
        if ($naissance === null || $inscription === null) {
            throw new \LogicException('Dates du profil absentes.');
        }

        $this->connection->executeStatement(
            'INSERT INTO profil (pseudo, date_naissance, ville, description, accroche, date_inscription, actif) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $entity->getPseudo(),
                $naissance->format('Y-m-d'),
                $entity->getVille(),
                $entity->getDescription(),
                $entity->getAccroche(),
                $inscription->format('Y-m-d H:i:s'),
                $entity->isActif() ? 1 : 0,
            ]
        );
    }

    private function concerne(object $entity): bool
    {
        return match ($this->type) {
            'coeur' => $entity instanceof Coeur,
            'blocage' => $entity instanceof Blocage,
            default => $entity instanceof Profil,
        };
    }
}
