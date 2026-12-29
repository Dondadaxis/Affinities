<?php

namespace App\Command;

use App\Entity\Profil;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Fournit le jeu initial de profils fictifs nécessaire à la démonstration.
 */
#[AsCommand(
    name: 'app:charger-profils',
    description: 'Charge dix profils fictifs majeurs sans créer de doublon.'
)]
final class ChargerProfilsCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    /**
     * Insère uniquement les pseudos absents et regroupe les écritures dans un seul flush.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // Jeu de démonstration requis par le projet : 10 profils, 3 villes, tous majeurs.
        $donnees = [
            ['Lune29', '1998-05-12', 'Brest', 'Cinéma et randonnée.', 'Toujours partante pour un bon film.'],
            ['Pixel35', '1995-11-03', 'Rennes', 'Jeux et cuisine.', 'Entre deux parties, je cuisine.'],
            ['Maree29', '2000-02-18', 'Brest', 'Musique et voile.', 'La musique et la mer me ressourcent.'],
            ['Escapade', '1993-08-21', 'Quimper', 'Voyages et lecture.', 'Un livre et une nouvelle destination.'],
            ['Soline42', '1999-03-15', 'Rennes', 'Photographie et théâtre.', 'Je collectionne les instants et les histoires.'],
            ['Kauna', '1997-07-22', 'Brest', 'Surf et cuisine bretonne.', 'Entre les vagues et les fourneaux.'],
            ['Nomade', '1992-12-05', 'Quimper', 'Randonnée et langues.', 'Toujours un sentier à explorer.'],
            ['Etoile', '2001-04-30', 'Rennes', 'Astronomie et jeux de société.', 'Les étoiles et les bons moments partagés.'],
            ['Boreale', '1996-09-14', 'Brest', 'Dessin et concerts.', 'Je dessine ce que la musique m’inspire.'],
            ['CapHorne', '1994-06-18', 'Quimper', 'Voile et histoire.', 'Cap sur les récits et le grand large.'],
        ];

        $repo = $this->em->getRepository(Profil::class);
        $ajoutes = 0;

        foreach ($donnees as [$pseudo, $date, $ville, $description, $accroche]) {
            // Le pseudo unique métier rend la commande rejouable sans doublon.
            if ($repo->findOneBy(['pseudo' => $pseudo]) !== null) {
                continue;
            }

            $profil = new Profil();
            $profil->setPseudo($pseudo)
                ->setDateNaissance(new \DateTimeImmutable($date))
                ->setVille($ville)
                ->setDescription($description)
                ->setAccroche($accroche);

            $this->em->persist($profil);
            $ajoutes++;
        }

        // Un seul flush synchronise tous les nouveaux objets avec MySQL.
        $this->em->flush();
        $output->writeln(sprintf('%d profil(s) ajouté(s).', $ajoutes));

        return Command::SUCCESS;
    }
}
