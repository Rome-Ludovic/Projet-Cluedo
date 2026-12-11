<?php
session_start();

$sqlite = new SQLite3('cluedo.db');

function tout_lire(SQLite3Result $resultat): array
{
    $lignes = [];
    while ($ligne = $resultat->fetchArray(SQLITE3_ASSOC)) {
        $lignes[] = $ligne;
    }
    return $lignes;
}

// Liste des personnages pour le choix
$personnages = tout_lire($sqlite->query('SELECT * FROM personnages'));

// Nouvelle partie : on efface les données de la partie
if (isset($_GET['nouvelle_partie'])) {
    unset(
        $_SESSION['crime'],
        $_SESSION['joueur_id'],
        $_SESSION['piece_id'],
        $_SESSION['accusation'],
        $_SESSION['debug'],
        $_SESSION['visitees'],
        $_SESSION['nb_hypotheses'],
        $_SESSION['nb_deplacements'],
        $_SESSION['historique'],
        $_SESSION['ia'],
        $_SESSION['ias'],
        $_SESSION['gagnant'],
        $_SESSION['ia_gagnante'],
        $_SESSION['IA_Adverse'],
        $_SESSION['difficulte_ia']
    );

    header('Location: index.php');
    exit;
}

// Affiche « Retour au jeu » si une partie existe
$partie_en_cours = isset($_SESSION['joueur_id'], $_SESSION['crime'], $_SESSION['piece_id']);

$sqlite->close();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/png" href="images/icone.png">
    <title>Accueil – Projet Cluedo</title>
    <link rel="preload" as="image" href="images/Fonds/fond.png">
    <link rel="stylesheet" href="style.css">
    <style>
        .accueil .btn-jouer {
            margin-top: 32px;
            padding: 20px 72px;
            font-size: 26px;
            letter-spacing: 6px;
            min-height: 68px;
        }
        .accueil .btn-jouer:hover {
            transform: translateY(-3px);
        }
    </style>
</head>
<body>
<header class="entete">
    <a class="logo" href="index.php">Projet Cluedo</a>
    <nav>
        <a href="index.php" class="actif">Accueil</a>
        <a href="regles.php">Règles</a>
    </nav>
    <?php if ($partie_en_cours): ?>
        <a class="btn-entete" href="jeu.php">Retour au jeu</a>
    <?php endif; ?>
</header>

<main class="container">
    <div class="card vintage-grid accueil">
        <h1>CLUEDO</h1>
        <p class="sous-titre">
            Le docteur Lenoir a été assassiné dans sa villa.<br>
            Qui est le meurtrier, avec quelle arme et dans quelle pièce ?
        </p>

        <!-- Choix du personnage, mode debug et IA -->
        <form method="post" action="jeu.php">
            <label for="personnage">Choisis ton personnage</label>
            <select name="personnage" id="personnage" required>
                <?php foreach ($personnages as $p): ?>
                    <option value="<?= (int) $p['id_personnage'] ?>">
                        <?= htmlspecialchars($p['nom_personnage']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <div class="debug">
                <input type="checkbox" name="debug" id="debug">
                <label for="debug">Mode debug</label>
            </div>

            <div class="debug">
                <input type="checkbox" name="IA_Adverse" id="IA_Adverse">
                <label for="IA_Adverse">IA Adverse</label>
            </div>

            <label for="quantite">Quantité d'IA adverses :</label>
            <select id="quantite" name="quantite">
                <?php for ($i = 1; $i <= 3; $i++): ?>
                    <option value="<?= $i ?>"><?= $i ?></option>
                <?php endfor; ?>
            </select>

            <label for="difficulte_ia">Difficulté des IA :</label>
            <select id="difficulte_ia" name="difficulte_ia">
                <option value="facile">Facile</option>
                <option value="normal" selected>Normal</option>
                <option value="difficile">Difficile</option>
                <option value="extreme">Extrême</option>
                <option value="impossible">Impossible</option>
                <option value="alexandre_genet">Alexandre Genet</option>
            </select>

            <button type="submit" class="btn-jouer">Jouer</button>
        </form>
    </div>
</main>

</body>
</html>