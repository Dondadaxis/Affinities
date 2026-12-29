<?php

namespace App\Controller;

use App\Service\TuteurProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class TuteurController extends AbstractController
{
    #[Route('/tuteurs', name: 'tuteur_index', methods: ['GET'])]
    public function index(Request $request, TuteurProvider $provider): Response
    {
        $tuteurs = $provider->findAll();
        $sort = (string) $request->query->get('sort', 'nom');
        $dir = strtolower((string) $request->query->get('dir', 'asc'));
        $vue = (string) $request->query->get('vue', 'tableau');

        // Les colonnes et les directions sont filtrées avant tout tri.
        $comparateurs = [
            'nom' => static fn (array $a, array $b): int => strcmp($a['nom'], $b['nom']),
            'entreprise' => static fn (array $a, array $b): int => strcmp($a['entreprise'], $b['entreprise']),
            'nbEtudiants' => static fn (array $a, array $b): int => count($a['etudiants']) <=> count($b['etudiants']),
        ];

        if (!isset($comparateurs[$sort])) {
            $sort = 'nom';
        }
        if (!in_array($dir, ['asc', 'desc'], true)) {
            $dir = 'asc';
        }
        if (!in_array($vue, ['tableau', 'cartes'], true)) {
            $vue = 'tableau';
        }

        usort($tuteurs, static function (array $a, array $b) use ($comparateurs, $sort, $dir): int {
            $resultat = $comparateurs[$sort]($a, $b);

            return $dir === 'desc' ? -$resultat : $resultat;
        });

        return $this->render('tuteur/index.html.twig', [
            'tuteurs' => $tuteurs,
            'sort' => $sort,
            'dir' => $dir,
            'vue' => $vue,
            'competences' => $provider->getCompetences(),
        ]);
    }

    #[Route('/tuteurs/{id<\d+>}', name: 'tuteur_show', methods: ['GET'])]
    public function show(int $id, TuteurProvider $provider): Response
    {
        $tuteur = $provider->find($id);
        if ($tuteur === null) {
            throw $this->createNotFoundException('Tuteur introuvable.');
        }

        return $this->render('tuteur/show.html.twig', [
            'tuteur' => $tuteur,
            'competences' => $provider->getCompetences(),
        ]);
    }
}
