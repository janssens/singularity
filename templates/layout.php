<?php /** @var ?array $viewer */ $site = cfg('site_name'); ?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title === $site ? $site : $title . ' · ' . $site) ?></title>
<?php if ($description): ?><meta name="description" content="<?= h($description) ?>"><?php endif ?>
<?php if ($canonical): ?><link rel="canonical" href="<?= h($canonical) ?>"><?php endif ?>
<?php if ($og_image): ?><meta property="og:image" content="<?= h($og_image) ?>"><meta property="og:title" content="<?= h($title) ?>"><?php endif ?>
<meta name="theme-color" content="#000000" media="(prefers-color-scheme: dark)">
<meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
<link rel="manifest" href="/manifest.webmanifest">
<link rel="icon" href="/pwa/icon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/pwa/icon-192.png">
<link rel="preload" href="/assets/fonts/instrument-sans.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/assets/fonts/instrument-serif.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/assets/style.css?v=3">
<script>try{var t=localStorage.getItem('theme');if(t)document.documentElement.dataset.theme=t}catch(e){}</script>
<script src="/assets/app.js?v=3" defer></script>
</head>
<body<?= $viewer ? ' data-auth="1"' : '' ?>>
<header class="top">
  <a class="brand" href="/"><?= h($site) ?></a>
  <nav>
    <?php if ($viewer): ?>
      <a href="/abonnements"<?= !empty($abonnements) ? ' aria-current="page"' : '' ?>>Abonnements</a>
      <a href="/publier">Publier</a>
      <a href="/compte">@<?= h($viewer['nom']) ?></a>
    <?php else: ?>
      <a href="/publier">Publier</a>
      <a href="/connexion">Connexion</a>
    <?php endif ?>
    <button type="button" class="theme" data-theme-toggle aria-label="Changer de thème" hidden>◐</button>
  </nav>
</header>
<main>
<?= $content ?>
</main>
<footer class="foot">
  <a href="/charte">Charte</a>
  <span><?= h($site) ?> — une image par jour pour réanchanter nos imaginaires</span>
</footer>
</body>
</html>
