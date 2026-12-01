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

function h($texte): string
{
    return htmlspecialchars((string) $texte);
}

// Données de la base
$personnages = tout_lire($sqlite->query('SELECT * FROM personnages ORDER BY id_personnage'));
$armes       = tout_lire($sqlite->query('SELECT * FROM armes ORDER BY id_arme'));
$pieces      = tout_lire($sqlite->query('SELECT * FROM pieces ORDER BY id_piece'));


// Pièces voisines de chaque pièce
$sql  = 'SELECT p.nom_piece, adj.nom_piece AS voisine ';
$sql .= 'FROM pieces AS p INNER JOIN portes ';
$sql .= 'ON portes.id_piece1 = p.id_piece OR portes.id_piece2 = p.id_piece ';
$sql .= 'INNER JOIN pieces AS adj ';
$sql .= 'ON (adj.id_piece = portes.id_piece1 OR adj.id_piece = portes.id_piece2) ';
$sql .= 'AND adj.id_piece != p.id_piece ';
$sql .= 'ORDER BY p.nom_piece, adj.nom_piece';

$voisines = [];
foreach ($pieces as $p) {
    $voisines[$p['nom_piece']] = [];
}
foreach (tout_lire($sqlite->query($sql)) as $ligne) {
    $voisines[$ligne['nom_piece']][] = $ligne['voisine'];
}

$nb_personnages = count($personnages);
$nb_armes       = count($armes);
$nb_pieces      = count($pieces);

// Exemple d'hypothèse tiré au hasard
$ex_personnage = $personnages[random_int(0, $nb_personnages - 1)]['nom_personnage'];
$ex_arme       = $armes[random_int(0, $nb_armes - 1)]['nom_arme'];
$ex_piece      = $pieces[random_int(0, $nb_pieces - 1)]['nom_piece'];

$partie_en_cours = isset($_SESSION['joueur_id'], $_SESSION['crime'], $_SESSION['piece_id']);

$sqlite->close();

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/png" href="images/icone.png">
    <title>Règles – Projet Cluedo</title>
    <link rel="preload" as="image" href="images/Fonds/fond.png">
    <link rel="stylesheet" href="style.css">
</head>
<body class="regles">
<header class="entete">
    <a class="logo" href="index.php">Projet Cluedo</a>
    <nav>
        <a href="index.php">Accueil</a>
        <a href="regles.php" class="actif">Règles</a>
    </nav>
    <?php if ($partie_en_cours): ?>
        <a class="btn-entete" href="jeu.php">Retour au jeu</a>
    <?php endif; ?>
</header>

<main class="container">
    <div class="card vintage-grid">

        <h1>CLUEDO – Règles du jeu</h1>

        <h2>Introduction</h2>
        <p>
            Le docteur Lenoir a été assassiné dans sa villa. Tu joues un détective :
            tu dois découvrir <strong>qui</strong> est le meurtrier,
            <strong>avec quelle arme</strong> et <strong>dans quelle pièce</strong>
            le crime a eu lieu. Le jeu se joue seul.
        </p>

        <h2>1. Le matériel</h2>

        <h3>Les <?= $nb_personnages ?> suspects</h3>
        <ul>
            <?php foreach ($personnages as $p): ?>
                <li><?= h($p['nom_personnage']) ?></li>
            <?php endforeach; ?>
        </ul>

        <h3>Les <?= $nb_armes ?> armes</h3>
        <ul>
            <?php foreach ($armes as $a): ?>
                <li><?= h($a['nom_arme']) ?></li>
            <?php endforeach; ?>
        </ul>

        <h3>Les <?= $nb_pieces ?> pièces de la villa</h3>
        <ul>
            <?php foreach ($pieces as $p): ?>
                <li><?= h($p['nom_piece']) ?></li>
            <?php endforeach; ?>
        </ul>

        <h2>2. Préparation</h2>
        <ol>
            <li>Sur l'accueil, choisis ton personnage puis clique sur <strong>Jouer</strong>.</li>
            <li>Le jeu tire au hasard, en secret, un coupable, une arme et une pièce : c'est le crime à résoudre.</li>
            <li>Ton personnage n'est jamais le coupable.</li>
            <li>Tu commences la partie dans le <strong>Hall</strong>.</li>
        </ol>

        <h2>3. Se déplacer dans la villa</h2>
        <p>
            La villa est composée de <?= $nb_pieces ?> pièces reliées entre elles
            par des portes. Depuis la pièce où tu te trouves, tu ne peux aller que
            dans une pièce voisine, c'est-à-dire reliée par une porte. Les boutons
            affichés sous la carte te proposent les pièces accessibles.
            Voici la carte de la villa, avec les pièces et leurs portes :
            <img class="carte-piece" src="images/Carte/Default.png" alt="Carte de la villa">
        </p>

        <table class="portes">
            <thead>
                <tr><th>Pièce</th><th>Portes vers</th></tr>
            </thead>
            <tbody>
                <?php foreach ($voisines as $nom => $liste): ?>
                    <tr>
                        <td><strong><?= h($nom) ?></strong></td>
                        <td><?= h(implode(', ', $liste)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <h2>4. Accuser</h2>
        <p>
            Dans n'importe quelle pièce, tu peux faire une accusation en choisissant :
        </p>
        <ol>
            <li>un coupable ;</li>
            <li>une arme.</li>
        </ol>
        <p>
            La pièce accusée est <strong>celle où tu te trouves</strong> : pour
            accuser une pièce, tu dois donc t'y rendre. Clique ensuite sur
            <strong>Accuser</strong>.
        </p>
        <p>
            Exemple : « Je pense que <?= h($ex_personnage) ?> a commis le meurtre
            dans la pièce « <?= h($ex_piece) ?> » avec l'arme « <?= h($ex_arme) ?> » ! »
        </p>

        <h3>Si l'accusation est correcte</h3>
        <p>Le coupable, l'arme et la pièce correspondent au crime : tu gagnes la partie et l'écran final s'affiche.</p>

        <h3>Si l'accusation est fausse</h3>
        <p>
            Un message t'indique qu'un des éléments proposés est faux (le coupable, l'arme
            ou la pièce, tiré au hasard parmi ceux qui sont faux). La partie continue :
            tu peux te déplacer et accuser à nouveau.
        </p>

        <h2>5. Fin de la partie</h2>
        <p>
            Tu gagnes dès que tu désignes correctement le coupable, l'arme et la pièce
            du crime. Le bouton <strong>Nouvelle partie</strong> te permet ensuite
            de recommencer avec un nouveau crime.
        </p>
        <p>
            L'écran final affiche un récapitulatif : le crime, le nombre de pièces
            visitées, le nombre de déplacements et le nombre d'hypothèses réalisées,
            ainsi que la liste de tous les coups joués (déplacements et hypothèses).
        </p>

        <h2>Bonne enquête, détective !</h2>
    </div>
</main>

</body>
</html>
