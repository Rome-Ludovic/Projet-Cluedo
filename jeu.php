<?php
session_start();

$sqlite = new SQLite3('cluedo.db');

// Fonctions utilitaires
function tout_lire(SQLite3Result $resultat): array
{
    $lignes = [];
    while ($ligne = $resultat->fetchArray(SQLITE3_ASSOC)) {
        $lignes[] = $ligne;
    }
    return $lignes;
}

function pieces_adjacentes(SQLite3 $sqlite, int $id_piece): array
{
    $sql  = 'SELECT p.id_piece, p.nom_piece FROM portes ';
    $sql .= 'INNER JOIN pieces AS p ON p.id_piece = portes.id_piece2 ';
    $sql .= 'WHERE portes.id_piece1 = :id ';
    $sql .= 'UNION ';
    $sql .= 'SELECT p.id_piece, p.nom_piece FROM portes ';
    $sql .= 'INNER JOIN pieces AS p ON p.id_piece = portes.id_piece1 ';
    $sql .= 'WHERE portes.id_piece2 = :id ';
    $sql .= 'ORDER BY nom_piece';

    $requete = $sqlite->prepare($sql);
    $requete->bindValue(':id', $id_piece, SQLITE3_INTEGER);
    return tout_lire($requete->execute());
}

function image_piece(string $nom_piece): string
{
    $chemin = 'images/Carte/' . $nom_piece . '.png';
    return is_file($chemin) ? $chemin : 'images/Carte/Null.png';
}

// Nouvelle partie : tirage du crime et initialisation de la session
if (isset($_POST['personnage'])) {
    $id_joueur = (int) $_POST['personnage'];

    $requete = $sqlite->prepare('SELECT nom_personnage FROM personnages WHERE id_personnage != :id');
    $requete->bindValue(':id', $id_joueur, SQLITE3_INTEGER);
    $suspects = tout_lire($requete->execute());

    $armes  = tout_lire($sqlite->query('SELECT nom_arme FROM armes'));
    $pieces = tout_lire($sqlite->query('SELECT nom_piece FROM pieces'));

    if (count($suspects) === 0 || count($armes) === 0 || count($pieces) === 0) {
        header('Location: index.php');
        exit;
    }

    $depart = $sqlite->querySingle("SELECT id_piece FROM pieces WHERE nom_piece = 'Hall'");
    if (!$depart) {
        $depart = $sqlite->querySingle('SELECT MIN(id_piece) FROM pieces');
    }

    $_SESSION['joueur_id'] = $id_joueur;
    $_SESSION['debug']     = isset($_POST['debug']);
    $_SESSION['piece_id']  = (int) $depart;
    $_SESSION['visitees']  = [(int) $depart => (int) $depart];
    $_SESSION['nb_hypotheses'] = 0;
    $_SESSION['nb_deplacements'] = 0;
    $_SESSION['a_accuse']  = false;
    $_SESSION['partie_id'] = bin2hex(random_bytes(4));
    $_SESSION['historique'] = [];
    $_SESSION['crime'] = [
        $suspects[random_int(0, count($suspects) - 1)]['nom_personnage'],
        $armes[random_int(0, count($armes) - 1)]['nom_arme'],
        $pieces[random_int(0, count($pieces) - 1)]['nom_piece'],
    ];

    header('Location: jeu.php');
    exit;
}

// Pas de partie en cours : retour à l'accueil
if (!isset($_SESSION['joueur_id'], $_SESSION['crime'], $_SESSION['piece_id'])) {
    header('Location: index.php');
    exit;
}

// Pièce actuelle du joueur
$requete = $sqlite->prepare('SELECT nom_piece FROM pieces WHERE id_piece = :id');
$requete->bindValue(':id', $_SESSION['piece_id'], SQLITE3_INTEGER);
$piece_actuelle = $requete->execute()->fetchArray(SQLITE3_ASSOC)['nom_piece'];

// Accusation : comparaison avec le crime et enregistrement du coup
$message = '';

if (isset($_POST['accuser'], $_POST['suspect'], $_POST['arme']) && empty($_SESSION['a_accuse'])) {
    $_SESSION['nb_hypotheses']++;
    $accusation = [$_POST['suspect'], $_POST['arme'], $piece_actuelle];
    $correcte = $accusation === $_SESSION['crime'];
    $_SESSION['historique'][] = ['type' => 'hypothese', 'suspect' => $accusation[0], 'arme' => $accusation[1], 'piece' => $accusation[2], 'correcte' => $correcte];
    if ($correcte) {
        $_SESSION['accusation'] = $accusation;
        header('Location: ecranfinal.php');
        exit;
    }
    $_SESSION['a_accuse'] = true;
    // Un des éléments faux, tiré au hasard
    $messages = [];
    if ($accusation[0] !== $_SESSION['crime'][0]) {
        $messages[] = "Le coupable n'est pas " . $accusation[0] . ".";
    }
    if ($accusation[1] !== $_SESSION['crime'][1]) {
        $messages[] = "L'arme n'est pas " . $accusation[1] . ".";
    }
    if ($accusation[2] !== $_SESSION['crime'][2]) {
        $messages[] = "Le crime n'a pas eu lieu dans la pièce " . $accusation[2] . ".";
    }
    $message = 'Accusation incorrecte. ' . $messages[array_rand($messages)];
}

// Déplacement vers une pièce adjacente
if (isset($_POST['deplacer']) && !empty($_SESSION['a_accuse'])) {
    $destination = (int) $_POST['deplacer'];
    foreach (pieces_adjacentes($sqlite, $_SESSION['piece_id']) as $adj) {
        if ((int) $adj['id_piece'] === $destination) {
            $_SESSION['piece_id'] = $destination;
            $_SESSION['visitees'][$destination] = $destination;
            $_SESSION['nb_deplacements']++;
            $_SESSION['a_accuse'] = false;
            $_SESSION['historique'][] = ['type' => 'deplacement', 'de' => $piece_actuelle, 'vers' => $adj['nom_piece']];
            break;
        }
    }
    header('Location: jeu.php');
    exit;
}

// Données pour l'affichage
$requete = $sqlite->prepare('SELECT * FROM personnages WHERE id_personnage = :id');
$requete->bindValue(':id', $_SESSION['joueur_id'], SQLITE3_INTEGER);
$joueur = $requete->execute()->fetchArray(SQLITE3_ASSOC);

if (!$joueur) {
    unset($_SESSION['joueur_id']);
    header('Location: index.php');
    exit;
}

$adjacentes = pieces_adjacentes($sqlite, $_SESSION['piece_id']);

$suspects = tout_lire($sqlite->query('SELECT nom_personnage FROM personnages'));
$armes    = tout_lire($sqlite->query('SELECT nom_arme FROM armes'));

$sqlite->close();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/png" href="images/icone.png">
    <title>Jeu – Projet Cluedo</title>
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
    <a class="btn-entete" href="regles.php">Règles</a>
</header>

<main class="container">
    <div class="card vintage-grid accueil">
        <h1>CLUEDO</h1>
        <p class="sous-titre">
            Tu joues : <strong><?= htmlspecialchars($joueur['nom_personnage']) ?></strong><br>
            Le crime a été tiré au sort.
        </p>

        <!-- Déplacement -->
        <h2>Déplacement</h2>
        <p>Tu es dans : <strong><?= htmlspecialchars($piece_actuelle) ?></strong></p>
        <img class="carte-piece" src="<?= htmlspecialchars(image_piece($piece_actuelle)) ?>" alt="<?= htmlspecialchars($piece_actuelle) ?>">
        <?php if (empty($_SESSION['a_accuse'])): ?>
            <p><em>Fais une accusation avant de pouvoir te déplacer.</em></p>
        <?php endif; ?>
        <form class="deplacements" method="post" action="jeu.php">
            <?php foreach ($adjacentes as $adj): ?>
                <button type="submit" name="deplacer" value="<?= (int) $adj['id_piece'] ?>"<?= empty($_SESSION['a_accuse']) ? ' disabled' : '' ?>>
                    <?= htmlspecialchars($adj['nom_piece']) ?>
                </button>
            <?php endforeach; ?>
        </form>

        <!-- Accusation -->
        <h2>Accusation</h2>
        <?php if ($message !== ''): ?>
            <p><strong><?= htmlspecialchars($message) ?></strong></p>
        <?php endif; ?>
        <?php if (!empty($_SESSION['a_accuse'])): ?>
            <p><em>Quitte la pièce avant de pouvoir accuser à nouveau.</em></p>
        <?php endif; ?>
        <form method="post" action="jeu.php">
          <fieldset class="accusation"<?= !empty($_SESSION['a_accuse']) ? ' disabled' : '' ?>>
            <label for="suspect">Coupable</label>
            <select name="suspect" id="suspect" required>
                <option value="">-- Choisir --</option>
                <?php foreach ($suspects as $s): ?>
                    <option value="<?= htmlspecialchars($s['nom_personnage']) ?>"><?= htmlspecialchars($s['nom_personnage']) ?></option>
                <?php endforeach; ?>
            </select>

            <label for="arme">Arme</label>
            <select name="arme" id="arme" required>
                <option value="">-- Choisir --</option>
                <?php foreach ($armes as $a): ?>
                    <option value="<?= htmlspecialchars($a['nom_arme']) ?>"><?= htmlspecialchars($a['nom_arme']) ?></option>
                <?php endforeach; ?>
            </select>

            <p>Pièce : <strong><?= htmlspecialchars($piece_actuelle) ?></strong></p>

            <button type="submit" name="accuser" value="1">Accuser</button>
          </fieldset>
        </form>

        <!-- Mode debug : affichage du crime -->
        <?php if (!empty($_SESSION['debug'])): ?>
            <h2>Crime (test)</h2>
            <ul>
                <li>Coupable : <?= htmlspecialchars($_SESSION['crime'][0]) ?></li>
                <li>Arme : <?= htmlspecialchars($_SESSION['crime'][1]) ?></li>
                <li>Pièce : <?= htmlspecialchars($_SESSION['crime'][2]) ?></li>
            </ul>
        <?php endif; ?>

        <form method="get" action="index.php">
            <button type="submit" name="nouvelle_partie" value="1">Nouvelle partie</button>
        </form>
    </div>

    <!-- Carnet de notes -->
    <aside class="card vintage-grid carnet-panel">
        <h2>Carnet</h2>
        <textarea id="carnet" class="carnet" placeholder="Note tes déductions ici..."></textarea>
    </aside>
</main>

<script>
// Le carnet est sauvegardé dans le navigateur, une clé par partie
const carnet = document.getElementById('carnet');
const cle = 'carnet_' + <?= json_encode($_SESSION['partie_id'] ?? '') ?>;
carnet.value = sessionStorage.getItem(cle) || '';
carnet.addEventListener('input', () => sessionStorage.setItem(cle, carnet.value));
</script>

</body>
</html>
