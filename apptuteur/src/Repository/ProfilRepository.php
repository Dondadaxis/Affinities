<?php

namespace App\Repository;

use App\Entity\Profil;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Profil>
 */
class ProfilRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Profil::class);
    }

    /**
     * Recherche les profils actifs avec des paramètres liés et un tri en liste blanche.
     *
     * @return Profil[]
     */
    public function rechercher(
        string $ville,
        string $pseudo,
        string $tri = 'pseudo',
        string $direction = 'ASC'
    ): array {
        $colonnes = [
            'pseudo' => 'p.pseudo',
            'dateInscription' => 'p.dateInscription',
        ];
        $colonne = $colonnes[$tri] ?? $colonnes['pseudo'];
        $direction = in_array($direction, ['ASC', 'DESC'], true) ? $direction : 'ASC';

        $qb = $this->createQueryBuilder('p')
            ->andWhere('p.actif = :actif')
            ->setParameter('actif', true)
            ->orderBy($colonne, $direction);

        if ($colonne !== 'p.pseudo') {
            $qb->addOrderBy('p.pseudo', 'ASC');
        }

        if ($ville !== '') {
            $qb->andWhere('p.ville = :ville')
                ->setParameter('ville', $ville);
        }

        if ($pseudo !== '') {
            $qb->andWhere('p.pseudo LIKE :pseudo')
                ->setParameter('pseudo', '%'.$pseudo.'%');
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return Profil[]
     */
    public function decouvrir(array $exclus, string $ville, ?int $ageMin, ?int $ageMax): array
    {
        $aujourdhui = new \DateTimeImmutable('today');

        $qb = $this->createQueryBuilder('p')
            ->andWhere('p.actif = :actif')
            ->setParameter('actif', true)
            ->andWhere('p.id NOT IN (:exclus)')
            ->setParameter('exclus', $exclus)
            ->orderBy('p.dateInscription', 'DESC')
            ->addOrderBy('p.pseudo', 'ASC');

        if ($ville !== '') {
            $qb->andWhere('p.ville = :ville')
                ->setParameter('ville', $ville);
        }

        if ($ageMin !== null) {
            // Âge minimal atteint si la naissance a eu lieu au plus tard à cette date.
            $qb->andWhere('p.dateNaissance <= :neAvant')
                ->setParameter('neAvant', $aujourdhui->modify("-{$ageMin} years"), Types::DATE_IMMUTABLE);
        }

        if ($ageMax !== null) {
            // Une personne ayant l'âge maximum + 1 ans aujourd'hui est déjà trop âgée.
            $qb->andWhere('p.dateNaissance > :neApres')
                ->setParameter('neApres', $aujourdhui->modify('-'.($ageMax + 1).' years'), Types::DATE_IMMUTABLE);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return array<int, array{ville: string, nombre: int}>
     */
    public function compterParVille(): array
    {
        return $this->createQueryBuilder('p')
            ->select('p.ville AS ville, COUNT(p.id) AS nombre')
            ->andWhere('p.actif = :actif')
            ->setParameter('actif', true)
            ->groupBy('p.ville')
            ->orderBy('nombre', 'DESC')
            ->addOrderBy('p.ville', 'ASC')
            ->getQuery()
            ->getArrayResult();
    }
}
