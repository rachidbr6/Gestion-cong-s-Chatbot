<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $e($title) ?> | <?= $e($appName) ?></title>
<link rel="preload" href="<?= $e($asset('fonts/atkinson-next-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= $e($asset('app.css')) ?>">
<link rel="icon" href="<?= $e($asset('favicon.svg')) ?>" type="image/svg+xml">
<script src="<?= $e($asset('app.js')) ?>" defer></script>
</head>
<body class="guest">
<main id="contenu" class="guest-main">
<?= $content ?>
</main>
</body>
</html>
