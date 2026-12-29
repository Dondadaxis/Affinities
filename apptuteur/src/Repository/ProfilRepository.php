<?php

namespace App\Repository;

use App\Entity\Profil;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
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
     * Une colonne ou une direction inconnue retombe sur le tri par pseudo croissant.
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
     * Recherche une page de profils actifs hors identifiants exclus, avec filtres de ville et d'âge.
     *
     * Les âges sont convertis en bornes sur dateNaissance, car l'âge n'est pas stocké.
     * Les valeurs de pagination sont bornées ici pour garder le repository sûr hors contrôleur.
     *
     * @param int[] $exclus Identifiants à exclure ; le contrôleur fournit au minimum le profil courant.
     *
     * @return Profil[]
     */
    public function decouvrir(
        array $exclus,
        string $ville,
        ?int $ageMin,
        ?int $ageMax,
        int $page = 1,
        int $parPage = 6
    ): array {
        $page = max(1, $page);
        $parPage = max(1, $parPage);

        $qb = $this->creerRequeteDecouvrir($exclus, $ville, $ageMin, $ageMax)
            ->orderBy('p.dateInscription', 'DESC')
            ->addOrderBy('p.pseudo', 'ASC')
            ->setFirstResult(($page - 1) * $parPage)
            ->setMaxResults($parPage);

        return $qb->getQuery()->getResult();
    }

    /**
     * Compte tous les profils correspondant aux mêmes filtres que decouvrir(), sans pagination.
     *
     * @param int[] $exclus
     */
    public function compterDecouvrir(array $exclus, string $ville, ?int $ageMin, ?int $ageMax): int
    {
        return (int) $this->creerRequeteDecouvrir($exclus, $ville, $ageMin, $ageMax)
            ->select('COUNT(p.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Mutualise les filtres de « Découvrir » afin que le comptage et les pages restent cohérents.
     *
     * @param int[] $exclus
     */
    private function creerRequeteDecouvrir(
        array $exclus,
        string $ville,
        ?int $ageMin,
        ?int $ageMax
    ): QueryBuilder {
        $aujourdhui = new \DateTimeImmutable('today');

        $qb = $this->createQueryBuilder('p')
            ->andWhere('p.actif = :actif')
            ->setParameter('actif', true)
            ->andWhere('p.id NOT IN (:exclus)')
            ->setParameter('exclus', $exclus);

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
            // La borne stricte exclut les personnes ayant déjà atteint l'âge maximal + 1 an.
            $qb->andWhere('p.dateNaissance > :neApres')
                ->setParameter('neApres', $aujourdhui->modify('-'.($ageMax + 1).' years'), Types::DATE_IMMUTABLE);
        }

        return $qb;
    }

    /**
     * Compte les profils actifs par ville, puis départage les égalités par nom de ville.
     *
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
