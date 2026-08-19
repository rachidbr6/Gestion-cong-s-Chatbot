<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.6/dist/umd/popper.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.min.js"></script>
    <title>Page de Connexion</title>
    <style>
        body {
            background-image: url('background.jpg'); /* Chemin vers votre image de fond */
            background-size: cover; /* Ajuste la taille de l'image pour couvrir tout l'écran */
            background-position: center; /* Centre l'image */
            background-repeat: no-repeat; /* Empêche la répétition de l'image */
            color: #003366;
        }
        .container {
            margin-top: 150px;
           
            padding: 20px;
        }
            border-radius: 10px;
        input {
            max-width: 200px;
            min-width: 300px;
            margin-bottom: 15px;
        }
        .btn-success {
            width: 200px;
        }
        .register-link {
            margin-top: 15px;
        }
        .toast {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1050;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6 col-md-offset-3" align="center">
                <img src="image.jpg" alt="Logo" style="max-width: 150px; margin-bottom: 20px;">
                
                <!-- Affichage des notifications toast -->
                <?php
                session_start();
                if (isset($_SESSION['error_message'])) {
                    echo '<div class="toast align-items-center text-white bg-danger border-0" role="alert" aria-live="assertive" aria-atomic="true" data-bs-autohide="true">
                            <div class="d-flex">
                                <div class="toast-body">
                                    ' . $_SESSION['error_message'] . '
                                </div>
                                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                            </div>
                          </div>';
                    unset($_SESSION['error_message']); // Supprimer le message après l'affichage
                }
                ?>
                
                <form action="login.php" method="POST">
                    <input 
                        type="email" 
                        name="email" 
                        class="form-control" 
                        placeholder="Entrez votre email"
                        required
                    /><br/>
                    <input 
                        type="password" 
                        name="password" 
                        class="form-control" 
                        placeholder="Entrez votre mot de passe"
                        required
                    /><br/>
                    <input type="submit" value="Connexion" class="btn btn-success">
                </form>
                
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var toastElList = [].slice.call(document.querySelectorAll('.toast'))
            var toastList = toastElList.map(function (toastEl) {
                return new bootstrap.Toast(toastEl)
            })
            toastList.forEach(function (toast) {
                toast.show();
            });
        });
    </script>
</body>
</html>