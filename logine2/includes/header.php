<!-- header.php -->
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion Conges</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-light bg-light">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">Mon Application</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav">
                    <li class="nav-item">
                        <a class="nav-link" href="indexx.php">Accueil</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="employee.php">Espace Employé</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="rh_dashboard.php">Espace RH</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="chef_dashboard.php">Espace Chef</a>
                    </li>
                </ul>
            </div>
            <form method="post" action="indexx.php">
                <button type="submit" name="logout" class="btn btn-danger">Déconnexion</button>
            </form>
        </div>
    </nav>
