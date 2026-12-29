<?php

namespace App\Controller;

use App\Entity\Coeur;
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
 * Gère l'envoi, la consultation et le retrait des cœurs entre profils.
 */
class CoeurController extends AbstractController
{
    /**
     * Valide le jeton et les règles métier avant de créer un cœur unique.
     */
    #[Route('/profils/{id<\d+>}/coeur', name: 'coeur_envoyer', methods: ['POST'])]
    public function envoyer(
        int $id,
        Request $request,
        ProfilRepository $profils,
        CoeurRepository $coeurs,
        BlocageRepository $blocages,
        ManagerRegistry $doctrine
    ): Response {
        if (!$this->isCsrfTokenValid('coeur_envoyer_'.$id, $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $moi = $this->profilCourant($request, $profils);
        if ($moi === null) {
            $this->addFlash('error', "Choisissez d'abord un profil.");

            return $this->redirectToRoute('demo_connexion');
        }

        $cible = $profils->find($id);
        if ($cible === null || !$cible->isActif()) {
            throw $this->createNotFoundException('Profil introuvable.');
        }

        if ($moi->getId() === $cible->getId()) {
            $this->addFlash('error', 'Vous ne pouvez pas vous envoyer un cœur.');

            return $this->redirectToRoute('profil_show', ['id' => $cible->getId()]);
        }

        // Le blocage est orienté : ici, la cible a bloqué le profil courant, qui ne peut plus lui écrire.
        if ($blocages->aBloque($cible, $moi)) {
            $this->addFlash('error', 'Ce profil vous a bloqué : vous ne pouvez pas lui envoyer de cœur.');

            return $this->redirectToRoute('profil_show', ['id' => $cible->getId()]);
        }

        $existant = $coeurs->findOneBy(['emetteur' => $moi, 'destinataire' => $cible]);
        if ($existant !== null) {
            $this->addFlash('error', 'Cœur déjà envoyé à '.$cible->getPseudo().'.');

            return $this->redirectToRoute('profil_show', ['id' => $cible->getId()]);
        }

        $coeur = (new Coeur())
            ->setEmetteur($moi)
            ->setDestinataire($cible);

        $em = $doctrine->getManager();
        try {
            $em->persist($coeur);
            $em->flush();
        } catch (UniqueConstraintViolationException $exception) {
            // Une violation d'unicité ferme l'EntityManager : le remplacer avant de vérifier l'insertion concurrente.
            $em = $doctrine->resetManager();
            $existant = $em->getRepository(Coeur::class)->findOneBy([
                'emetteur' => $em->getReference(Profil::class, $moi->getId()),
                'destinataire' => $em->getReference(Profil::class, $cible->getId()),
            ]);
            if ($existant === null) {
                throw $exception;
            }

            $this->addFlash('error', 'Cœur déjà envoyé à '.$cible->getPseudo().'.');

            return $this->redirectToRoute('profil_show', ['id' => $cible->getId()]);
        }

        $reciproque = $coeurs->findOneBy(['emetteur' => $cible, 'destinataire' => $moi]);
        if ($reciproque !== null) {
            $this->addFlash('success', "C'est un match avec ".$cible->getPseudo().' !');
        } else {
            $this->addFlash('success', 'Cœur envoyé à '.$cible->getPseudo().'.');
        }

        return $this->redirectToRoute('profil_show', ['id' => $cible->getId()]);
    }

    /**
     * Présente les matchs triés par date ou pseudo, ainsi que les cœurs envoyés et reçus.
     *
     * Les paramètres tri et dir sont comparés à une liste blanche ; les valeurs inconnues
     * retombent sur le tri initial par date décroissante.
     */
    #[Route('/mes-coeurs', name: 'coeur_mes_coeurs', methods: ['GET'])]
    public function mesCoeurs(Request $request, ProfilRepository $profils, CoeurRepository $coeurs): Response
    {
        $moi = $this->profilCourant($request, $profils);
        if ($moi === null) {
            $this->addFlash('error', "Choisissez d'abord un profil.");

            return $this->redirectToRoute('demo_connexion');
        }

        $tri = strtolower((string) $request->query->get('tri', 'date'));
        $dir = strtolower((string) $request->query->get('dir', 'desc'));
        if (!in_array($tri, ['date', 'pseudo'], true)) {
            $tri = 'date';
        }
        if (!in_array($dir, ['asc', 'desc'], true)) {
            $dir = 'desc';
        }

        return $this->render('coeur/mes_coeurs.html.twig', [
            'matchs' => $coeurs->findMatchs($moi, $tri, strtoupper($dir)),
            'envoyes' => $coeurs->findEnvoyesAvecDestinataire($moi),
            'recus' => $coeurs->findRecusAvecEmetteur($moi),
            'tri' => $tri,
            'dir' => $dir,
        ]);
    }

    /**
     * Supprime un cœur après avoir vérifié que son émetteur est bien le profil courant.
     */
    #[Route('/coeurs/{id<\d+>}/retirer', name: 'coeur_retirer', methods: ['POST'])]
    public function retirer(
        int $id,
        Request $request,
        ProfilRepository $profils,
        CoeurRepository $coeurs,
        EntityManagerInterface $em
    ): Response {
        if (!$this->isCsrfTokenValid('coeur_retirer_'.$id, $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $moi = $this->profilCourant($request, $profils);
        if ($moi === null) {
            $this->addFlash('error', "Choisissez d'abord un profil.");

            return $this->redirectToRoute('demo_connexion');
        }

        $coeur = $coeurs->find($id);
        if ($coeur === null) {
            throw $this->createNotFoundException('Cœur introuvable.');
        }

        if ($coeur->getEmetteur()?->getId() !== $moi->getId()) {
            throw $this->createAccessDeniedException('Vous ne pouvez retirer que vos propres cœurs.');
        }

        $em->remove($coeur);
        $em->flush();

        $this->addFlash('success', 'Le cœur a été retiré.');

        return $this->redirectToRoute('coeur_mes_coeurs');
    }

    /**
     * Recharge le profil de session et le refuse s'il a été supprimé ou désactivé.
     */
    private function profilCourant(Request $request, ProfilRepository $profils): ?Profil
    {
        $id = $request->getSession()->get('profil_id');
        $profil = $id ? $profils->find($id) : null;

        return ($profil && $profil->isActif()) ? $profil : null;
    }
}
