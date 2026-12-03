<?php

namespace App\Service;

use App\Entity\Livre;
use App\Repository\LivreRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

class AgentBibliotheque
{
    private const CHAMPS_RECHERCHE = ['titre', 'auteur', 'categorie', 'genre', 'editeur', 'isbn'];

    private const MOTS_VIDES = [
        // articles, prépositions, pronoms
        'les', 'des', 'une', 'aux', 'dans', 'pour', 'sur', 'par', 'avec', 'sans',
        'que', 'qui', 'quoi', 'est', 'sont', 'ont', 'avez', 'vous', 'avoir', 'etes', 'êtes',
        'nous', 'mon', 'mes', 'ton', 'tes', 'son', 'ses', 'cet', 'cette', 'ces',
        'peux', 'peut', 'pouvez', 'veux', 'voudrais', 'souhaite', 'aimerais', 'faut',
        'quel', 'quels', 'quelle', 'quelles', 'combien', 'encore', 'aussi', 'plus',
        // verbes de demande
        'cherche', 'chercher', 'recherche', 'rechercher', 'trouve', 'trouver', 'trouvez',
        'montre', 'montrez', 'afficher', 'affiche', 'voir', 'donne', 'donnez', 'liste',
        'lister', 'existe', 'dispo',
        // vocabulaire de la bibliothèque
        'livre', 'livres', 'bouquin', 'bouquins', 'ouvrage', 'ouvrages', 'roman', 'romans',
        'catalogue', 'disponible', 'disponibles', 'disponibilite', 'disponibilité',
        'exemplaire', 'exemplaires', 'bibliotheque', 'bibliothèque', 'titre', 'auteur',
        'ecrit', 'écrit', 'tous', 'toutes', 'tout', 'moi',
        // politesse
        'bonjour', 'bonsoir', 'salut', 'coucou', 'hello', 'merci', 'svp', 'stp',
    ];

    public function __construct(
        private LivreRepository $livreRepository,
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
    ) {
    }

    public function repondre(string $question): string
    {
        $question = mb_strtolower(trim($question));

        try {
            // 1. Recherche d'un livre précis (titre, auteur, catégorie...)
            $motsCles = $this->extraireMotsCles($question);

            if ($motsCles !== []) {
                $livres = $this->chercherLivres($motsCles, true);   // tous les mots

                if ($livres === []) {
                    $livres = $this->chercherLivres($motsCles, false); // au moins un mot
                }

                if ($livres === []) {
                    return "Je n'ai trouvé aucun livre correspondant à « "
                        . implode(' ', $motsCles)
                        . " ». Essayez avec un autre mot du titre ou le nom de l'auteur.";
                }

                return $this->formaterLivres($livres);
            }

            // 2. Rechercher les livres disponibles
            if (str_contains($question, 'disponible')) {

                $livres = $this->livreRepository->findBy(
                    [],
                    ['titre' => 'ASC']
                );

                $titres = [];

                foreach ($livres as $livre) {
                    if ($livre->getQuantite() > 0) {
                        $titres[] = $livre->getTitre();
                    }
                }

                if (empty($titres)) {
                    return "Aucun livre n'est disponible actuellement.";
                }

                return "Voici les livres disponibles : "
                    . implode(', ', $titres);
            }

            // 3. Afficher tous les livres du catalogue
            if (str_contains($question, 'livre')
                || str_contains($question, 'catalogue')) {

                $livres = $this->livreRepository->findBy(
                    [],
                    ['titre' => 'ASC']
                );

                if (empty($livres)) {
                    return "Le catalogue est vide.";
                }

                $titres = [];

                foreach ($livres as $livre) {
                    $titres[] = $livre->getTitre();
                }

                return "Voici notre catalogue : "
                    . implode(', ', $titres);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Chatbot : erreur pendant la recherche', [
                'message' => $e->getMessage(),
                'question' => $question,
            ]);

            return "Désolé, une erreur est survenue pendant la recherche. Veuillez réessayer.";
        }

        // 4. Réponse par défaut
        return "Bonjour ! Je suis l'assistant de la bibliothèque. "
            . "Je peux vous aider à rechercher des livres, "
            . "consulter le catalogue et vérifier leur disponibilité.";
    }

    /** @return string[] */
    private function extraireMotsCles(string $texte): array
    {
        $texte = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $texte) ?? '';
        $mots = preg_split('/\s+/u', trim($texte), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $mots = array_filter(
            $mots,
            fn (string $m) => mb_strlen($m) >= 3 && !in_array($m, self::MOTS_VIDES, true)
        );

        return array_values(array_unique($mots));
    }

    /** @return string[] champs de recherche qui existent réellement dans l'entité Livre */
    private function champsRecherche(): array
    {
        $meta = $this->em->getClassMetadata(Livre::class);

        return array_values(array_filter(
            self::CHAMPS_RECHERCHE,
            fn (string $champ) => $meta->hasField($champ)
        ));
    }

    private function chercherLivres(array $mots, bool $tousLesMots): array
    {
        $champs = $this->champsRecherche();

        if ($champs === []) {
            return [];
        }

        $qb = $this->livreRepository->createQueryBuilder('l')
            ->orderBy('l.titre', 'ASC')
            ->setMaxResults(10);

        $blocs = [];
        foreach ($mots as $i => $mot) {
            $ou = [];
            foreach ($champs as $champ) {
                $ou[] = sprintf('l.%s LIKE :kw%d', $champ, $i);
            }
            $blocs[] = '(' . implode(' OR ', $ou) . ')';
            $qb->setParameter('kw' . $i, '%' . $mot . '%');
        }

        $qb->andWhere(implode($tousLesMots ? ' AND ' : ' OR ', $blocs));

        return $qb->getQuery()->getArrayResult();
    }

    private function formaterLivres(array $livres): string
    {
        $lignes = [count($livres) > 1
            ? "J'ai trouvé " . count($livres) . " livres :"
            : "J'ai trouvé 1 livre :"];

        foreach ($livres as $l) {
            $ligne = '• ' . ($l['titre'] ?? 'Sans titre');

            if (!empty($l['auteur']) && is_string($l['auteur'])) {
                $ligne .= ' — ' . $l['auteur'];
            }

            if (isset($l['quantite']) && is_numeric($l['quantite'])) {
                $ligne .= ((int) $l['quantite'] > 0)
                    ? ' : disponible (' . (int) $l['quantite'] . ' exemplaire(s))'
                    : ' : indisponible';
            }

            $lignes[] = $ligne;
        }

        return implode("\n", $lignes);
    }
}