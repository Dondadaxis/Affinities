<?php

namespace App\Controller;

use App\Entity\Blocage;
use App\Entity\Profil;
use App\Repository\BlocageRepository;
use App\Repository\CoeurRepository;
use App\Repository\ProfilRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Expose la consultation et la gestion des profils de démonstration.
 */
class ProfilController extends AbstractController
{
    /**
     * Filtre les profils actifs et applique le tri demandé après validation des paramètres.
     */
    #[Route('/profils', name: 'profil_index', methods: ['GET'])]
    public function index(Request $request, ProfilRepository $repo): Response
    {
        $ville = trim((string) $request->query->get('ville', ''));
        $pseudo = trim((string) $request->query->get('pseudo', ''));
        $tri = (string) $request->query->get('tri', 'pseudo');
        $dir = strtolower((string) $request->query->get('dir', 'asc'));

        $tris = [
            'pseudo' => 'pseudo',
            'date' => 'dateInscription',
        ];
        if (!isset($tris[$tri])) {
            $tri = 'pseudo';
        }
        if (!in_array($dir, ['asc', 'desc'], true)) {
            $dir = 'asc';
        }

        return $this->render('profil/index.html.twig', [
            'profils' => $repo->rechercher($ville, $pseudo, $tris[$tri], strtoupper($dir)),
            'ville' => $ville,
            'pseudo' => $pseudo,
            'tri' => $tri,
            'dir' => $dir,
        ]);
    }

    /**
     * Propose six profils actifs par page en excluant le profil courant, les destinataires contactés
     * et les profils que le profil courant a bloqués.
     */
    #[Route('/decouvrir', name: 'profil_decouvrir', methods: ['GET'])]
    public function decouvrir(
        Request $request,
        ProfilRepository $repo,
        CoeurRepository $coeurRepo,
        BlocageRepository $blocageRepo
    ): Response {
        $moi = $this->profilCourant($request, $repo);
        if ($moi === null) {
            $this->addFlash('error', "Choisissez d'abord un profil.");

            return $this->redirectToRoute('demo_connexion');
        }

        $ville = trim((string) $request->query->get('ville', ''));
        $ageMinBrut = trim((string) $request->query->get('ageMin', ''));
        $ageMaxBrut = trim((string) $request->query->get('ageMax', ''));
        $ageMin = ctype_digit($ageMinBrut) ? (int) $ageMinBrut : null;
        $ageMax = ctype_digit($ageMaxBrut) ? (int) $ageMaxBrut : null;
        $pageBrut = trim((string) $request->query->get('page', '1'));
        $page = ctype_digit($pageBrut) ? max(1, (int) $pageBrut) : 1;
        $parPage = 6;

        $erreur = null;
        if (
            ($ageMin !== null && ($ageMin < 18 || $ageMin > 99))
            || ($ageMax !== null && ($ageMax < 18 || $ageMax > 99))
        ) {
            $erreur = 'Les âges doivent être compris entre 18 et 99 ans.';
        } elseif ($ageMin !== null && $ageMax !== null && $ageMin > $ageMax) {
            $erreur = "L'âge minimum ne peut pas dépasser l'âge maximum.";
        }

        $profils = [];
        $nbPages = 1;
        if ($erreur === null) {
            $exclus = array_values(array_unique(array_merge(
                [$moi->getId()],
                $coeurRepo->findIdsDestinataires($moi),
                $blocageRepo->findIdsBloques($moi)
            )));

            $total = $repo->compterDecouvrir($exclus, $ville, $ageMin, $ageMax);
            $nbPages = max(1, (int) ceil($total / $parPage));
            // Une page invalide retombe sur la première ; une page trop grande sur la dernière.
            $page = min($page, $nbPages);
            $profils = $repo->decouvrir($exclus, $ville, $ageMin, $ageMax, $page, $parPage);
        }

        return $this->render('profil/decouvrir.html.twig', [
            'profils' => $profils,
            'ville' => $ville,
            'ageMin' => $ageMin,
            'ageMax' => $ageMax,
            'erreur' => $erreur,
            'page' => $page,
            'nbPages' => $nbPages,
        ]);
    }

    /**
     * Affiche un profil actif, l'état de sa relation et l'éventuel blocage du profil courant.
     */
    #[Route('/profils/{id<\d+>}', name: 'profil_show', methods: ['GET'])]
    public function show(
        int $id,
        Request $request,
        ProfilRepository $repo,
        CoeurRepository $coeurs,
        BlocageRepository $blocages
    ): Response {
        $profil = $this->trouverProfil($id, $repo);
        $moi = $this->profilCourant($request, $repo);
        $envoye = false;
        $recu = false;
        $bloque = false;

        if ($moi !== null) {
            $envoye = $coeurs->findOneBy(['emetteur' => $moi, 'destinataire' => $profil]) !== null;
            $recu = $coeurs->findOneBy(['emetteur' => $profil, 'destinataire' => $moi]) !== null;
            $bloque = $blocages->aBloque($moi, $profil);
        }

        return $this->render('profil/show.html.twig', [
            'profil' => $profil,
            'profilCourant' => $moi,
            'envoye' => $envoye,
            'recu' => $recu,
            'match' => $envoye && $recu,
            'bloque' => $bloque,
        ]);
    }

    /**
     * Bloque un autre profil après validation du jeton, de la cible et de l'absence de doublon.
     *
     * Le blocage est orienté : il masque la cible dans le « Découvrir » du profil courant et
     * interdit à la cible de lui envoyer un cœur, sans interdire le trajet inverse.
     */
    #[Route('/profils/{id<\d+>}/bloquer', name: 'profil_bloquer', methods: ['POST'])]
    public function bloquer(
        int $id,
        Request $request,
        ProfilRepository $repo,
        BlocageRepository $blocages,
        ManagerRegistry $doctrine
    ): Response {
        $this->verifierJeton($request, 'profil_bloquer_'.$id);

        $moi = $this->profilCourant($request, $repo);
        if ($moi === null) {
            $this->addFlash('error', "Choisissez d'abord un profil.");

            return $this->redirectToRoute('demo_connexion');
        }

        $cible = $this->trouverProfil($id, $repo);
        if ($moi->getId() === $cible->getId()) {
            $this->addFlash('error', 'Vous ne pouvez pas bloquer votre propre profil.');

            return $this->redirectToRoute('profil_show', ['id' => $cible->getId()]);
        }

        if ($blocages->aBloque($moi, $cible)) {
            $this->addFlash('error', 'Ce profil est déjà bloqué.');

            return $this->redirectToRoute('profil_show', ['id' => $cible->getId()]);
        }

        $blocage = (new Blocage())
            ->setBloqueur($moi)
            ->setBloque($cible);

        $em = $doctrine->getManager();
        try {
            $em->persist($blocage);
            $em->flush();
        } catch (UniqueConstraintViolationException $exception) {
            // Une violation d'unicité ferme l'EntityManager : le remplacer avant de confirmer le doublon concurrent.
            $em = $doctrine->resetManager();
            $existant = $em->getRepository(Blocage::class)->findOneBy([
                'bloqueur' => $em->getReference(Profil::class, $moi->getId()),
                'bloque' => $em->getReference(Profil::class, $cible->getId()),
            ]);
            if ($existant === null) {
                throw $exception;
            }

            $this->addFlash('error', 'Ce profil est déjà bloqué.');

            return $this->redirectToRoute('profil_show', ['id' => $cible->getId()]);
        }

        $this->addFlash('success', $cible->getPseudo().' est maintenant bloqué.');

        return $this->redirectToRoute('profil_show', ['id' => $cible->getId()]);
    }

    /**
     * Crée un profil après validation des champs et du jeton CSRF.
     */
    #[Route('/profils/nouveau', name: 'profil_nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request, ProfilRepository $repo, ManagerRegistry $doctrine): Response
    {
        if ($request->isMethod('POST')) {
            $this->verifierJeton($request, 'profil_nouveau');
            $validation = $this->validerProfil($request, $repo);

            if ($validation['erreurs'] === []) {
                $profil = new Profil();
                $this->hydraterProfil($profil, $validation['valeurs'], $validation['dateNaissance']);

                try {
                    $em = $doctrine->getManager();
                    $em->persist($profil);
                    $em->flush();

                    $this->addFlash('success', 'Le profil a été créé.');

                    return $this->redirectToRoute('profil_show', ['id' => $profil->getId()]);
                } catch (UniqueConstraintViolationException $exception) {
                    $this->confirmerCollisionPseudo(
                        $doctrine,
                        $validation['valeurs']['pseudo'],
                        null,
                        $exception
                    );
                    $validation['erreurs'][] = 'Ce pseudo est déjà utilisé.';
                }
            }

            return $this->renderFormulaire(
                'Nouveau profil',
                'profil_nouveau',
                [],
                'profil_nouveau',
                $validation['valeurs'],
                $validation['erreurs']
            );
        }

        return $this->renderFormulaire('Nouveau profil', 'profil_nouveau', [], 'profil_nouveau', [], []);
    }

    /**
     * Modifie un profil actif après validation des champs et du jeton CSRF.
     */
    #[Route('/profils/{id<\d+>}/modifier', name: 'profil_modifier', methods: ['GET', 'POST'])]
    public function modifier(int $id, Request $request, ProfilRepository $repo, ManagerRegistry $doctrine): Response
    {
        $profil = $this->trouverProfil($id, $repo);
        $jeton = 'profil_modifier_'.$id;

        if ($request->isMethod('POST')) {
            $this->verifierJeton($request, $jeton);
            $validation = $this->validerProfil($request, $repo, $profil);

            if ($validation['erreurs'] === []) {
                // L'objet est déjà géré par Doctrine : seul flush() est nécessaire.
                $this->hydraterProfil($profil, $validation['valeurs'], $validation['dateNaissance']);

                try {
                    $em = $doctrine->getManager();
                    $em->flush();

                    $this->addFlash('success', 'Le profil a été modifié.');

                    return $this->redirectToRoute('profil_show', ['id' => $profil->getId()]);
                } catch (UniqueConstraintViolationException $exception) {
                    $this->confirmerCollisionPseudo(
                        $doctrine,
                        $validation['valeurs']['pseudo'],
                        $id,
                        $exception
                    );
                    $validation['erreurs'][] = 'Ce pseudo est déjà utilisé.';
                }
            }

            return $this->renderFormulaire(
                'Modifier le profil',
                'profil_modifier',
                ['id' => $id],
                $jeton,
                $validation['valeurs'],
                $validation['erreurs']
            );
        }

        return $this->renderFormulaire(
            'Modifier le profil',
            'profil_modifier',
            ['id' => $id],
            $jeton,
            [
                'pseudo' => $profil->getPseudo(),
                'dateNaissance' => $profil->getDateNaissance()?->format('Y-m-d'),
                'ville' => $profil->getVille(),
                'description' => $profil->getDescription(),
                'accroche' => $profil->getAccroche(),
            ],
            []
        );
    }

    /**
     * Masque un profil sans supprimer sa ligne ni les relations historiques.
     */
    #[Route('/profils/{id<\d+>}/desactiver', name: 'profil_desactiver', methods: ['POST'])]
    public function desactiver(int $id, Request $request, ProfilRepository $repo, EntityManagerInterface $em): Response
    {
        $profil = $this->trouverProfil($id, $repo);
        $this->verifierJeton($request, 'profil_desactiver_'.$id);

        $profil->setActif(false);
        $em->flush();

        $this->addFlash('success', 'Le profil a été désactivé. Sa ligne reste en base.');

        return $this->redirectToRoute('profil_index');
    }

    /**
     * Supprime définitivement un profil après validation du jeton CSRF.
     */
    #[Route('/profils/{id<\d+>}/supprimer', name: 'profil_supprimer', methods: ['POST'])]
    public function supprimer(int $id, Request $request, ProfilRepository $repo, EntityManagerInterface $em): Response
    {
        $profil = $repo->find($id);
        if ($profil === null) {
            throw $this->createNotFoundException('Profil introuvable.');
        }
        $this->verifierJeton($request, 'profil_supprimer_'.$id);

        $em->remove($profil);
        $em->flush();

        $this->addFlash('success', 'Le profil a été supprimé définitivement.');

        return $this->redirectToRoute('profil_index');
    }

    /**
     * Réinitialise Doctrine après une violation d'unicité et confirme la collision de pseudo.
     *
     * @throws UniqueConstraintViolationException Si la collision n'est pas confirmée.
     */
    private function confirmerCollisionPseudo(
        ManagerRegistry $doctrine,
        string $pseudo,
        ?int $idExclu,
        UniqueConstraintViolationException $exception
    ): void {
        $em = $doctrine->resetManager();
        $existant = $em->getRepository(Profil::class)->findOneBy(['pseudo' => $pseudo]);

        if ($existant === null || ($idExclu !== null && $existant->getId() === $idExclu)) {
            throw $exception;
        }
    }

    /**
     * Recharge le profil de session et le refuse s'il a été supprimé ou désactivé.
     */
    private function profilCourant(Request $request, ProfilRepository $repo): ?Profil
    {
        $id = $request->getSession()->get('profil_id');
        $profil = $id ? $repo->find($id) : null;

        return ($profil && $profil->isActif()) ? $profil : null;
    }

    private function trouverProfil(int $id, ProfilRepository $repo): Profil
    {
        $profil = $repo->find($id);
        if ($profil === null || !$profil->isActif()) {
            throw $this->createNotFoundException('Profil introuvable.');
        }

        return $profil;
    }

    private function verifierJeton(Request $request, string $jeton): void
    {
        if (!$this->isCsrfTokenValid($jeton, $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }

    /**
     * Rend le formulaire mutualisé de création et de modification.
     *
     * @param array<string, int> $parametres
     * @param array<string, string|null> $valeurs
     * @param string[] $erreurs
     */
    private function renderFormulaire(
        string $titre,
        string $action,
        array $parametres,
        string $jeton,
        array $valeurs,
        array $erreurs
    ): Response {
        return $this->render('profil/formulaire.html.twig', [
            'titre' => $titre,
            'action' => $action,
            'parametres' => $parametres,
            'token_id' => $jeton,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
        ]);
    }

    /**
     * Valide les champs et renvoie aussi la date typée pour l'hydratation.
     *
     * @return array{
     *     valeurs: array{pseudo: string, dateNaissance: string, ville: string, description: string, accroche: string},
     *     erreurs: string[],
     *     dateNaissance: \DateTimeImmutable|null
     * }
     */
    private function validerProfil(Request $request, ProfilRepository $repo, ?Profil $profilCourant = null): array
    {
        $valeurs = [
            'pseudo' => trim((string) $request->request->get('pseudo', '')),
            'dateNaissance' => trim((string) $request->request->get('dateNaissance', '')),
            'ville' => trim((string) $request->request->get('ville', '')),
            'description' => trim((string) $request->request->get('description', '')),
            'accroche' => trim((string) $request->request->get('accroche', '')),
        ];
        $erreurs = [];

        if ($valeurs['pseudo'] === '') {
            $erreurs[] = 'Le pseudo est obligatoire.';
        } elseif (mb_strlen($valeurs['pseudo']) > 50) {
            $erreurs[] = 'Le pseudo ne doit pas dépasser 50 caractères.';
        }

        if ($valeurs['ville'] === '') {
            $erreurs[] = 'La ville est obligatoire.';
        } elseif (mb_strlen($valeurs['ville']) > 100) {
            $erreurs[] = 'La ville ne doit pas dépasser 100 caractères.';
        }

        if ($valeurs['description'] === '') {
            $erreurs[] = 'La présentation est obligatoire.';
        }

        if (mb_strlen($valeurs['accroche']) > 120) {
            $erreurs[] = 'L’accroche ne doit pas dépasser 120 caractères.';
        }

        $dateNaissance = null;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $valeurs['dateNaissance']);
        $erreursDate = \DateTimeImmutable::getLastErrors();

        // Le format de sortie doit être identique à la saisie pour refuser les dates normalisées.
        if (
            $date === false
            || ($erreursDate !== false && ($erreursDate['warning_count'] > 0 || $erreursDate['error_count'] > 0))
            || $date->format('Y-m-d') !== $valeurs['dateNaissance']
        ) {
            $erreurs[] = 'La date de naissance est invalide.';
        } else {
            $dateNaissance = $date;
            $dateMajorite = (new \DateTimeImmutable('today'))->modify('-18 years');
            if ($date > $dateMajorite) {
                $erreurs[] = 'Le profil doit correspondre à une personne âgée d’au moins 18 ans.';
            }
        }

        if ($valeurs['pseudo'] !== '') {
            $existant = $repo->findOneBy(['pseudo' => $valeurs['pseudo']]);
            if ($existant !== null && ($profilCourant === null || $existant->getId() !== $profilCourant->getId())) {
                $erreurs[] = 'Ce pseudo est déjà utilisé.';
            }
        }

        return [
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'dateNaissance' => $dateNaissance,
        ];
    }

    /**
     * @param array{pseudo: string, dateNaissance: string, ville: string, description: string, accroche: string} $valeurs
     */
    private function hydraterProfil(Profil $profil, array $valeurs, \DateTimeImmutable $dateNaissance): void
    {
        $profil->setPseudo($valeurs['pseudo'])
            ->setDateNaissance($dateNaissance)
            ->setVille($valeurs['ville'])
            ->setDescription($valeurs['description'])
            ->setAccroche($valeurs['accroche'] !== '' ? $valeurs['accroche'] : null);
    }
}
