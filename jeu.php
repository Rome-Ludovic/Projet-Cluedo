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

function libelle_difficulte(string $diff): string
{
    return match ($diff) {
        'facile'          => 'Facile',
        'normal'          => 'Normal',
        'difficile'       => 'Difficile',
        'extreme'         => 'Extrême',
        'impossible'      => 'Impossible',
        'alexandre_genet' => 'Alexandre Genet',
        default           => 'Normal',
    };
}

// Formate une accusation IA en masquant 0, 1, 2 ou toutes les infos selon la difficulté (hors debug)
function formater_accusation_ia(array $acc, string $difficulte, bool $debug, int $numero = 1): string
{
    $suspect = (string) ($acc['suspect'] ?? '');
    $arme    = (string) ($acc['arme'] ?? '');
    $piece   = (string) ($acc['piece'] ?? '');
    $statut  = !empty($acc['correcte']) ? 'correcte' : 'incorrecte';

    if ($debug) {
        return htmlspecialchars($suspect) . ', '
            . htmlspecialchars($arme)
            . ' dans ' . htmlspecialchars($piece)
            . ' – ' . $statut;
    }

    if ($difficulte === 'alexandre_genet') {
        return 'Accusation #' . $numero . ' effectuée';
    }

    $nb_caches = match ($difficulte) {
        'extreme'    => 1,
        'impossible' => 2,
        default      => 0,
    };

    if ($nb_caches > 0) {
        $champs = ['suspect', 'arme', 'piece'];
        $caches = $acc['caches'] ?? null;
        if (!is_array($caches) || count($caches) !== $nb_caches) {
            shuffle($champs);
            $caches = array_slice($champs, 0, $nb_caches);
        }
        if (in_array('suspect', $caches, true)) {
            $suspect = '???';
        }
        if (in_array('arme', $caches, true)) {
            $arme = '???';
        }
        if (in_array('piece', $caches, true)) {
            $piece = '???';
        }
    }

    return htmlspecialchars($suspect) . ', '
        . htmlspecialchars($arme)
        . ' dans ' . htmlspecialchars($piece)
        . ' – ' . $statut;
}

// Plus court chemin (BFS) entre deux pièces dans le graphe de portes
function prochain_pas_vers(SQLite3 $sqlite, int $depart_id, int $cible_id): int
{
    if ($depart_id === $cible_id) {
        return $depart_id;
    }

    $queue = [[$depart_id]];
    $visite = [$depart_id => true];

    while (!empty($queue)) {
        $chemin = array_shift($queue);
        $courant = end($chemin);

        foreach (pieces_adjacentes($sqlite, $courant) as $adj) {
            $id_adj = (int) $adj['id_piece'];
            if (isset($visite[$id_adj])) {
                continue;
            }
            $nouveau_chemin = array_merge($chemin, [$id_adj]);
            if ($id_adj === $cible_id) {
                return (int) $nouveau_chemin[1];
            }
            $visite[$id_adj] = true;
            $queue[] = $nouveau_chemin;
        }
    }

    $adj_liste = pieces_adjacentes($sqlite, $depart_id);
    return !empty($adj_liste) ? (int) $adj_liste[0]['id_piece'] : $depart_id;
}

// Tour d'une IA selon sa difficulté : accusation puis déplacement
function tour_ia(SQLite3 $sqlite, array &$ia, array $crime, string $difficulte): bool
{
    $tous_suspects = array_column(tout_lire($sqlite->query('SELECT nom_personnage FROM personnages')), 'nom_personnage');
    $toutes_armes    = array_column(tout_lire($sqlite->query('SELECT nom_arme FROM armes')), 'nom_arme');
    $toutes_pieces   = tout_lire($sqlite->query('SELECT id_piece, nom_piece FROM pieces'));

    $id_piece_crime = null;
    foreach ($toutes_pieces as $p) {
        if ($p['nom_piece'] === $crime[2]) {
            $id_piece_crime = (int) $p['id_piece'];
            break;
        }
    }

    $suspects_possibles = array_values(array_diff($tous_suspects, $ia['memoire']['suspects']));
    if (empty($suspects_possibles)) {
        $suspects_possibles = $tous_suspects;
    }

    $armes_possibles = array_values(array_diff($toutes_armes, $ia['memoire']['armes']));
    if (empty($armes_possibles)) {
        $armes_possibles = $toutes_armes;
    }

    if ($difficulte === 'impossible' || $difficulte === 'alexandre_genet') {
        $ia['nb_tours']++;
        if ($ia['nb_tours'] >= 2 || $ia['piece'] === $crime[2]) {
            $accusation = [$crime[0], $crime[1], $ia['piece']];
            if ($accusation === $crime) {
                $ia['accusations'][] = [
                    'suspect'  => $accusation[0],
                    'arme'     => $accusation[1],
                    'piece'    => $accusation[2],
                    'correcte' => true,
                    'caches'   => ['suspect', 'arme', 'piece'],
                ];
                return true;
            }
        } else {
            $accusation = [
                $suspects_possibles[array_rand($suspects_possibles)],
                $armes_possibles[array_rand($armes_possibles)],
                $ia['piece'],
            ];
        }
    } elseif ($difficulte === 'extreme') {
        $suspect_choisi = (random_int(1, 100) <= 65) ? $crime[0] : $suspects_possibles[array_rand($suspects_possibles)];
        $arme_choisie    = (random_int(1, 100) <= 65) ? $crime[1] : $armes_possibles[array_rand($armes_possibles)];
        $accusation = [$suspect_choisi, $arme_choisie, $ia['piece']];
    } elseif ($difficulte === 'difficile') {
        $suspect_choisi = (random_int(1, 100) <= 35) ? $crime[0] : $suspects_possibles[array_rand($suspects_possibles)];
        $arme_choisie    = (random_int(1, 100) <= 35) ? $crime[1] : $armes_possibles[array_rand($armes_possibles)];
        $accusation = [$suspect_choisi, $arme_choisie, $ia['piece']];
    } elseif ($difficulte === 'facile') {
        $accusation = [
            $tous_suspects[array_rand($tous_suspects)],
            $toutes_armes[array_rand($toutes_armes)],
            $ia['piece'],
        ];
    } else {
        $accusation = [
            $suspects_possibles[array_rand($suspects_possibles)],
            $armes_possibles[array_rand($armes_possibles)],
            $ia['piece'],
        ];
    }

    $nb_caches = match ($difficulte) {
        'extreme'         => 1,
        'impossible'      => 2,
        'alexandre_genet' => 3,
        default           => 0,
    };
    $champs = ['suspect', 'arme', 'piece'];
    shuffle($champs);
    $caches = array_slice($champs, 0, $nb_caches);

    if ($accusation === $crime) {
        $ia['accusations'][] = [
            'suspect'  => $accusation[0],
            'arme'     => $accusation[1],
            'piece'    => $accusation[2],
            'correcte' => true,
            'caches'   => $caches,
        ];
        return true;
    }

    $faux = [];
    if ($accusation[0] !== $crime[0]) {
        $faux[] = ['suspects', $accusation[0], $accusation[0] . ' est innocent'];
    }
    if ($accusation[1] !== $crime[1]) {
        $faux[] = ['armes', $accusation[1], $accusation[1] . " n'est pas l'arme"];
    }
    if ($accusation[2] !== $crime[2]) {
        $faux[] = ['pieces', $accusation[2], "le crime n'a pas eu lieu dans la pièce " . $accusation[2]];
    }

    $preuve = ['suspects', '', 'aucune nouvelle preuve'];
    if (!empty($faux)) {
        $nouveaux = [];
        foreach ($faux as $p) {
            if (!in_array($p[1], $ia['memoire'][$p[0]])) {
                $nouveaux[] = $p;
            }
        }
        $candidats_preuve = !empty($nouveaux) ? $nouveaux : $faux;
        $preuve = $candidats_preuve[array_rand($candidats_preuve)];

        $apprend = ($difficulte === 'facile') ? (random_int(1, 100) <= 35) : true;

        if ($apprend && $preuve[1] !== '' && !in_array($preuve[1], $ia['memoire'][$preuve[0]])) {
            $ia['memoire'][$preuve[0]][] = $preuve[1];
        }
    }

    $ia['accusations'][] = [
        'suspect'  => $accusation[0],
        'arme'     => $accusation[1],
        'piece'    => $accusation[2],
        'correcte' => false,
        'caches'   => $caches,
    ];

    $adjacentes = pieces_adjacentes($sqlite, $ia['piece_id']);
    $destination = null;

    if (!empty($adjacentes)) {
        if (($difficulte === 'impossible' || $difficulte === 'alexandre_genet') && $id_piece_crime !== null) {
            $prochain_id = prochain_pas_vers($sqlite, $ia['piece_id'], $id_piece_crime);
            foreach ($adjacentes as $adj) {
                if ((int) $adj['id_piece'] === $prochain_id) {
                    $destination = $adj;
                    break;
                }
            }
        } elseif ($difficulte === 'extreme' && $id_piece_crime !== null && random_int(1, 100) <= 75) {
            $prochain_id = prochain_pas_vers($sqlite, $ia['piece_id'], $id_piece_crime);
            foreach ($adjacentes as $adj) {
                if ((int) $adj['id_piece'] === $prochain_id) {
                    $destination = $adj;
                    break;
                }
            }
        } elseif ($difficulte === 'facile') {
            $destination = $adjacentes[array_rand($adjacentes)];
        }

        if ($destination === null) {
            $choix = [];
            foreach ($adjacentes as $adj) {
                if (!in_array($adj['nom_piece'], $ia['memoire']['pieces']) && !isset($ia['visitees'][$adj['id_piece']])) {
                    $choix[] = $adj;
                }
            }
            if (empty($choix)) {
                foreach ($adjacentes as $adj) {
                    if (!in_array($adj['nom_piece'], $ia['memoire']['pieces'])) {
                        $choix[] = $adj;
                    }
                }
            }
            if (empty($choix)) {
                $choix = $adjacentes;
            }
            $destination = $choix[array_rand($choix)];
        }

        $ia['piece_id'] = (int) $destination['id_piece'];
        $ia['piece'] = $destination['nom_piece'];
        $ia['visitees'][$ia['piece_id']] = $ia['piece_id'];
    }

    if ($difficulte !== 'impossible' && $difficulte !== 'alexandre_genet') {
        $ia['nb_tours']++;
    }

    $ia['derniere'] = 'Accuse ' . $accusation[0] . ', ' . $accusation[1] . ' dans ' . $accusation[2]
        . ' : incorrect (' . $preuve[2] . '). Va dans ' . $ia['piece'] . '.';

    return false;
}

// Nouvelle partie : tirage du crime et initialisation de la session
if (isset($_POST['personnage'])) {
    $id_joueur = (int) $_POST['personnage'];

    // Tous les personnages (y compris celui du joueur) peuvent être le meurtrier
    $suspects = tout_lire($sqlite->query('SELECT nom_personnage FROM personnages'));
    $armes    = tout_lire($sqlite->query('SELECT nom_arme FROM armes'));
    $pieces   = tout_lire($sqlite->query('SELECT nom_piece FROM pieces'));

    if (count($suspects) === 0 || count($armes) === 0 || count($pieces) === 0) {
        header('Location: index.php');
        exit;
    }

    $depart = $sqlite->querySingle("SELECT id_piece FROM pieces WHERE nom_piece = 'Hall'");
    if (!$depart) {
        $depart = $sqlite->querySingle('SELECT MIN(id_piece) FROM pieces');
    }

    $difficultes_valides = ['facile', 'normal', 'difficile', 'extreme', 'impossible', 'alexandre_genet'];
    $diff_choisie = $_POST['difficulte_ia'] ?? 'normal';
    if (!in_array($diff_choisie, $difficultes_valides, true)) {
        $diff_choisie = 'normal';
    }

    $_SESSION['joueur_id']       = $id_joueur;
    $_SESSION['debug']           = isset($_POST['debug']);
    $_SESSION['IA_Adverse']      = isset($_POST['IA_Adverse']);
    $_SESSION['difficulte_ia']   = $diff_choisie;
    $_SESSION['piece_id']        = (int) $depart;
    $_SESSION['visitees']        = [(int) $depart => (int) $depart];
    $_SESSION['nb_hypotheses']   = 0;
    $_SESSION['nb_deplacements'] = 0;
    $_SESSION['a_accuse']        = false;
    $_SESSION['partie_id']       = bin2hex(random_bytes(4));
    $_SESSION['historique']      = [];
    $_SESSION['crime']           = [
        $suspects[random_int(0, count($suspects) - 1)]['nom_personnage'],
        $armes[random_int(0, count($armes) - 1)]['nom_arme'],
        $pieces[random_int(0, count($pieces) - 1)]['nom_piece'],
    ];

    $nb_ia = isset($_POST['quantite']) ? max(1, min(3, (int) $_POST['quantite'])) : 1;

    $requete_ia = $sqlite->prepare('SELECT nom_personnage FROM personnages WHERE id_personnage != :id');
    $requete_ia->bindValue(':id', $id_joueur, SQLITE3_INTEGER);
    $candidats = [];
    foreach (tout_lire($requete_ia->execute()) as $s) {
        $candidats[] = $s['nom_personnage'];
    }
    shuffle($candidats);

    $nom_piece_depart = $sqlite->querySingle('SELECT nom_piece FROM pieces WHERE id_piece = ' . (int) $depart);
    $_SESSION['ias'] = [];

    for ($i = 0; $i < $nb_ia; $i++) {
        $nom_ia = $candidats[$i] ?? ("IA " . ($i + 1));
        $_SESSION['ias'][] = [
            'nom'         => $nom_ia,
            'piece_id'    => (int) $depart,
            'piece'       => $nom_piece_depart,
            'visitees'    => [(int) $depart => (int) $depart],
            'nb_tours'    => 0,
            'derniere'    => '',
            'accusations' => [],
            'memoire'     => ['suspects' => [], 'armes' => [], 'pieces' => []],
        ];
    }

    header('Location: jeu.php');
    exit;
}

// Pas de partie en cours : retour à l'accueil
if (!isset($_SESSION['joueur_id'], $_SESSION['crime'], $_SESSION['piece_id'], $_SESSION['ias'])) {
    header('Location: index.php');
    exit;
}

$difficulte_ia = $_SESSION['difficulte_ia'] ?? 'normal';
$debug_actif   = !empty($_SESSION['debug']);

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
        $_SESSION['gagnant'] = 'joueur';
        $_SESSION['accusation'] = $accusation;
        header('Location: ecranfinal.php');
        exit;
    }
    $_SESSION['a_accuse'] = true;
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

            if (!empty($_SESSION['IA_Adverse'])) {
                foreach ($_SESSION['ias'] as $index => $ia) {
                    $ia_a_gagne = tour_ia($sqlite, $ia, $_SESSION['crime'], $difficulte_ia);
                    $_SESSION['ias'][$index] = $ia;
                    if ($ia_a_gagne) {
                        $_SESSION['gagnant'] = 'ia';
                        $_SESSION['ia_gagnante'] = $ia['nom'];
                        $_SESSION['accusation'] = $_SESSION['crime'];
                        header('Location: ecranfinal.php');
                        exit;
                    }
                }
            }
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

$libelles_memoire = ['suspects' => 'Suspects innocents', 'armes' => 'Armes écartées', 'pieces' => 'Pièces écartées'];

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
    <style>
        .page-jeu {
            font-size: 20px;
        }
        .page-jeu .plateau-principal.accueil h1 {
            font-size: 56px;
        }
        .page-jeu h2 {
            font-size: 30px;
        }
        .page-jeu h3 {
            font-size: 23px;
        }
        .page-jeu p,
        .page-jeu li {
            font-size: 21px;
            line-height: 1.55;
        }
        .page-jeu .sous-titre {
            font-size: 22px;
            line-height: 1.65;
        }
        .page-jeu label {
            font-size: 22px;
        }
        .page-jeu select {
            font-size: 21px;
            padding: 14px 16px;
        }
        .page-jeu button {
            font-size: 22px;
            padding: 16px 40px;
        }
        .page-jeu .deplacements button {
            font-size: 20px;
            padding: 13px 26px;
        }
        .page-jeu .carnet {
            font-size: 22px;
            line-height: 34px;
        }
        .page-jeu .ia-panel h2 {
            font-size: 26px;
        }
        .page-jeu .ia-panel h3 {
            font-size: 21px;
        }
        .page-jeu .ia-panel p,
        .page-jeu .ia-panel li {
            font-size: 19px;
            line-height: 1.5;
        }
    </style>
</head>
<body class="page-jeu">
<header class="entete">
    <a class="logo" href="index.php">Projet Cluedo</a>
    <nav>
        <a href="index.php">Accueil</a>
        <a href="regles.php">Règles</a>
    </nav>
    <a class="btn-entete" href="regles.php">Règles</a>
</header>

<main class="container jeu-layout">
    <div class="card vintage-grid accueil plateau-principal">
        <h1>CLUEDO</h1>
        <p class="sous-titre">
            Tu joues : <strong><?= htmlspecialchars($joueur['nom_personnage']) ?></strong><br>
            Le crime a été tiré au sort.
            <?php if (!empty($_SESSION['IA_Adverse'])): ?>
                <br>Difficulté IA : <strong><?= htmlspecialchars(libelle_difficulte($difficulte_ia)) ?></strong>
            <?php endif; ?>
        </p>

        <!-- Déplacement -->
        <h2>Déplacement</h2>
        <p>Tu es dans : <strong><?= htmlspecialchars($piece_actuelle) ?></strong></p>
        <img class="carte-piece carte-piece-grande" src="<?= htmlspecialchars(image_piece($piece_actuelle)) ?>" alt="<?= htmlspecialchars($piece_actuelle) ?>">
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
        <?php if ($debug_actif): ?>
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

    <!-- Espaces IA adverses empilés à droite -->
    <?php if (!empty($_SESSION['IA_Adverse'])): ?>
        <div class="ias-colonne">
            <?php foreach ($_SESSION['ias'] as $index => $ia): ?>
                <?php $accusations_ia = $ia['accusations'] ?? []; ?>
                <aside class="card vintage-grid ia-panel">
                    <h2>IA <?= $index + 1 ?> : <?= htmlspecialchars($ia['nom']) ?></h2>
                    <p>Difficulté : <strong><?= htmlspecialchars(libelle_difficulte($difficulte_ia)) ?></strong></p>

                    <h3>Accusations (<?= count($accusations_ia) ?>)</h3>
                    <?php if (count($accusations_ia) === 0): ?>
                        <p><em>Aucune accusation pour le moment.</em></p>
                    <?php elseif ($difficulte_ia === 'alexandre_genet' && !$debug_actif): ?>
                        <p><em>Détails des accusations masqués.</em></p>
                    <?php else: ?>
                        <ul>
                            <?php foreach ($accusations_ia as $acc_index => $acc): ?>
                                <li><?= formater_accusation_ia($acc, $difficulte_ia, $debug_actif, $acc_index + 1) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <?php if ($debug_actif): ?>
                        <p>Elle est dans : <strong><?= htmlspecialchars($ia['piece']) ?></strong></p>
                        <?php if ($ia['derniere'] !== ''): ?>
                            <p><em><?= htmlspecialchars($ia['derniere']) ?></em></p>
                        <?php endif; ?>

                        <?php foreach ($ia['memoire'] as $categorie => $elements): ?>
                            <h3><?= $libelles_memoire[$categorie] ?> (<?= count($elements) ?>)</h3>
                            <ul>
                                <?php foreach ($elements as $element): ?>
                                    <li><?= htmlspecialchars($element) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </aside>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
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