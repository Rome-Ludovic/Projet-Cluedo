<?php
session_start();

// Pas d'accusation gagnante : retour à l'accueil
if (!isset($_SESSION['accusation'])) {
    header('Location: index.php');
    exit;
}

function image_piece(string $nom_piece): string
{
    $chemin = 'images/Carte/' . $nom_piece . '.png';
    return is_file($chemin) ? $chemin : 'images/Carte/Null.png';
}

// Données du récapitulatif
$accusation = $_SESSION['accusation'];
$ia_gagne = ($_SESSION['gagnant'] ?? 'joueur') === 'ia';
$nom_ia = $_SESSION['ia_gagnante'] ?? "L'IA";
$nb_pieces_visitees = count($_SESSION['visitees'] ?? []);
$nb_hypotheses = (int) ($_SESSION['nb_hypotheses'] ?? 0);
$nb_deplacements = (int) ($_SESSION['nb_deplacements'] ?? 0);
$historique = $_SESSION['historique'] ?? [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/png" href="images/icone.png">
    <title>Fin de partie – Projet Cluedo</title>
    <link rel="preload" as="image" href="images/Fonds/fond.png">
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header class="entete">
    <a class="logo" href="index.php">Projet Cluedo</a>
    <nav>
        <a href="index.php">Accueil</a>
        <a href="regles.php">Règles</a>
    </nav>
</header>

<main class="container">
    <div class="card vintage-grid accueil">
        <h1>CLUEDO</h1>
        <p class="sous-titre">
            <?= $ia_gagne ? htmlspecialchars($nom_ia) . " (IA) a résolu l'enquête avant toi !" : 'Bravo, tu as gagné !' ?>
        </p>

        <!-- Le crime -->
        <h2>Le crime</h2>
        <div class="cartes-crime">
            <div class="carte-crime">
                <span class="etiquette">Coupable</span>
                <span class="valeur"><?= htmlspecialchars($accusation[0]) ?></span>
            </div>
            <div class="carte-crime">
                <span class="etiquette">Arme</span>
                <span class="valeur"><?= htmlspecialchars($accusation[1]) ?></span>
            </div>
            <div class="carte-crime">
                <span class="etiquette">Pièce</span>
                <img src="<?= htmlspecialchars(image_piece($accusation[2])) ?>" alt="<?= htmlspecialchars($accusation[2]) ?>">
                <span class="valeur"><?= htmlspecialchars($accusation[2]) ?></span>
            </div>
        </div>

        <!-- Compteurs -->
        <h2>Récapitulatif</h2>
        <div class="stats">
            <div class="stat">
                <span class="chiffre"><?= $nb_pieces_visitees ?></span>
                <span class="legende">Pièce(s) visitée(s)</span>
            </div>
            <div class="stat">
                <span class="chiffre"><?= $nb_deplacements ?></span>
                <span class="legende">Déplacement(s)</span>
            </div>
            <div class="stat">
                <span class="chiffre"><?= $nb_hypotheses ?></span>
                <span class="legende">Hypothèse(s)</span>
            </div>
        </div>

        <!-- Historique des coups -->
        <h2>Historique des coups</h2>
        <ol class="historique">
            <?php foreach ($historique as $coup): ?>
                <?php if ($coup['type'] === 'deplacement'): ?>
                    <li>Déplacement : <?= htmlspecialchars($coup['de']) ?> → <?= htmlspecialchars($coup['vers']) ?></li>
                <?php else: ?>
                    <li>
                        Hypothèse : <?= htmlspecialchars($coup['suspect']) ?>,
                        <?= htmlspecialchars($coup['arme']) ?>,
                        <?= htmlspecialchars($coup['piece']) ?>
                        – <?= $coup['correcte'] ? 'correcte' : 'incorrecte' ?>
                    </li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ol>

        <form method="get" action="index.php">
            <button type="submit" name="nouvelle_partie" value="1">Nouvelle partie</button>
        </form>
    </div>
</main>

</body>
</html>
