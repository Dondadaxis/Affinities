<?php

namespace App\Controller;

use App\Entity\Coeur;
use App\Entity\Profil;
use App\Repository\CoeurRepository;
use App\Repository\ProfilRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class CoeurController extends AbstractController
{
    #[Route('/profils/{id<\d+>}/coeur', name: 'coeur_envoyer', methods: ['POST'])]
    public function envoyer(
        int $id,
        Request $request,
        ProfilRepository $profils,
        CoeurRepository $coeurs,
        EntityManagerInterface $em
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

        $existant = $coeurs->findOneBy(['emetteur' => $moi, 'destinataire' => $cible]);
        if ($existant !== null) {
            $this->addFlash('error', 'Cœur déjà envoyé à '.$cible->getPseudo().'.');

            return $this->redirectToRoute('profil_show', ['id' => $cible->getId()]);
        }

        $coeur = (new Coeur())
            ->setEmetteur($moi)
            ->setDestinataire($cible);

        $em->persist($coeur);
        $em->flush();

        $reciproque = $coeurs->findOneBy(['emetteur' => $cible, 'destinataire' => $moi]);
        if ($reciproque !== null) {
            $this->addFlash('success', "C'est un match avec ".$cible->getPseudo().' !');
        } else {
            $this->addFlash('success', 'Cœur envoyé à '.$cible->getPseudo().'.');
        }

        return $this->redirectToRoute('profil_show', ['id' => $cible->getId()]);
    }

    private function profilCourant(Request $request, ProfilRepository $profils): ?Profil
    {
        $id = $request->getSession()->get('profil_id');
        $profil = $id ? $profils->find($id) : null;

        return ($profil && $profil->isActif()) ? $profil : null;
    }
}
