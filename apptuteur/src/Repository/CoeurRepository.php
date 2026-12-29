<?php

namespace App\Repository;

use App\Entity\Coeur;
use App\Entity\Profil;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Coeur>
 */
class CoeurRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Coeur::class);
    }

    /**
     * Retourne les cœurs envoyés par $moi dont le destinataire a également envoyé un cœur en retour.
     * Le destinataire est chargé par jointure pour éviter une requête par carte.
     *
     * Seuls les tris « date » et « pseudo » sont acceptés ; toute autre valeur retombe sur la date
     * décroissante. La seconde clé de tri rend l'ordre déterministe en cas d'égalité.
     *
     * @return Coeur[]
     */
    public function findMatchs(Profil $moi, string $tri = 'date', string $direction = 'DESC'): array
    {
        $colonnes = [
            'date' => 'c.dateEnvoi',
            'pseudo' => 'd.pseudo',
        ];
        $colonne = $colonnes[strtolower($tri)] ?? $colonnes['date'];
        $direction = strtoupper($direction);
        $direction = in_array($direction, ['ASC', 'DESC'], true) ? $direction : 'DESC';

        $qb = $this->createQueryBuilder('c')
            ->addSelect('d')
            ->join('c.destinataire', 'd')
            ->innerJoin(
                Coeur::class,
                'r',
                'WITH',
                'r.emetteur = c.destinataire AND r.destinataire = c.emetteur'
            )
            ->andWhere('c.emetteur = :moi')
            ->setParameter('moi', $moi)
            ->orderBy($colonne, $direction);

        if ($colonne === 'd.pseudo') {
            $qb->addOrderBy('c.dateEnvoi', 'DESC');
        } else {
            $qb->addOrderBy('d.pseudo', 'ASC');
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Retourne uniquement les identifiants des destinataires déjà contactés par un profil.
     *
     * @return int[]
     */
    public function findIdsDestinataires(Profil $emetteur): array
    {
        $ids = $this->createQueryBuilder('c')
            ->select('IDENTITY(c.destinataire)')
            ->andWhere('c.emetteur = :emetteur')
            ->setParameter('emetteur', $emetteur)
            ->getQuery()
            ->getSingleColumnResult();

        return array_map(static fn (mixed $id): int => (int) $id, $ids);
    }

    /**
     * Retourne les cœurs envoyés par un profil en chargeant leurs destinataires par jointure.
     *
     * @return Coeur[]
     */
    public function findEnvoyesAvecDestinataire(Profil $moi): array
    {
        return $this->createQueryBuilder('c')
            ->addSelect('d')
            ->join('c.destinataire', 'd')
            ->andWhere('c.emetteur = :moi')
            ->setParameter('moi', $moi)
            ->orderBy('c.dateEnvoi', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Retourne les cœurs reçus par un profil en chargeant leurs émetteurs par jointure.
     *
     * @return Coeur[]
     */
    public function findRecusAvecEmetteur(Profil $moi): array
    {
        return $this->createQueryBuilder('c')
            ->addSelect('e')
            ->join('c.emetteur', 'e')
            ->andWhere('c.destinataire = :moi')
            ->setParameter('moi', $moi)
            ->orderBy('c.dateEnvoi', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Classe les destinataires par nombre de cœurs reçus, puis par pseudo en cas d'égalité.
     *
     * @return array<int, array{pseudo: string, nombre: int}>
     */
    public function lesPlusAimes(int $limite = 3): array
    {
        return $this->createQueryBuilder('c')
            ->select('d.pseudo AS pseudo, COUNT(c.id) AS nombre')
            ->join('c.destinataire', 'd')
            ->groupBy('d.id')
            ->addGroupBy('d.pseudo')
            ->orderBy('nombre', 'DESC')
            ->addOrderBy('d.pseudo', 'ASC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getArrayResult();
    }
}
