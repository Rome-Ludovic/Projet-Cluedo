<?php
session_start();

if (!isset($_SESSION['accusation'])) {
    header('Location: index.php');
    exit;
}

$accusation = $_SESSION['accusation'];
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
    <div class="card cadre-jeu">
        <h1>Écran final</h1>
        <p>Bravo, tu as gagné !</p>
        <p>
            Ton accusation :
            <?= htmlspecialchars($accusation[0]) ?>,
            <?= htmlspecialchars($accusation[1]) ?>,
            <?= htmlspecialchars($accusation[2]) ?>
        </p>
        <p><a href="index.php?nouvelle_partie=1">Nouvelle partie</a></p>
    </div>
</main>

</body>
</html>
