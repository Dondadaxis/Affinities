<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

final class AppExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('initiales', [$this, 'initiales']),
            // Le HTML est échappé dans tel() puisque Twig ne le fera plus.
            new TwigFilter('tel', [$this, 'tel'], ['is_safe' => ['html']]),
        ];
    }

    public function initiales(array $personne): string
    {
        $prenom = trim((string) ($personne['prenom'] ?? ''));
        $nom = trim((string) ($personne['nom'] ?? ''));

        return trim($this->initiale($prenom).' '.$this->initiale($nom));
    }

    public function tel(string $telephone): string
    {
        $telephone = trim($telephone);
        if ($telephone === '') {
            return '';
        }

        $affiche = htmlspecialchars($telephone, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $lien = preg_replace('/[^0-9+]/', '', $telephone) ?? '';
        $lien = htmlspecialchars($lien, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<a href="tel:'.$lien.'">'.$affiche.'</a>';
    }

    private function initiale(string $valeur): string
    {
        if ($valeur === '') {
            return '';
        }

        return mb_strtoupper(mb_substr($valeur, 0, 1)).'.';
    }
}
