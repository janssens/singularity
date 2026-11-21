<?php /** @var array $days */ ?>
<?php if (!empty($abonnements)): ?>
  <div class="toggle"><a href="/">Tout</a><a href="/abonnements" aria-current="page">Abonnements</a></div>
<?php elseif ($viewer): ?>
  <div class="toggle"><a href="/" aria-current="page">Tout</a><a href="/abonnements">Abonnements</a></div>
<?php endif ?>

<?php if (!$days): ?>
  <p class="empty"><?= !empty($abonnements) ? 'Aucune photo des comptes que vous suivez.' : 'Aucune photo pour le moment.' ?></p>
<?php endif ?>

<?php foreach ($days as $day => $imgs): ?>
<section class="day">
  <h2><time datetime="<?= h($day) ?>"><?= h(U::frDate($day)) ?></time> <span class="count"><?= count($imgs) ?></span></h2>
  <div class="row">
    <?php foreach ($imgs as $i => $img): ?>
    <a class="thumb" href="/photo/<?= h($img['id']) ?>" title="<?= h($img['titre']) ?> — @<?= h($img['auteur']) ?>">
      <img src="<?= h(Images::url($img['id'], 'th')) ?>" data-auteur="<?= h($img['auteur']) ?>" draggable="false" width="<?= (int)$img['tw'] ?>" height="<?= (int)$img['th'] ?>"
           alt="<?= h($img['titre'] ?: 'Photo de @' . $img['auteur']) ?>" loading="<?= $i < 4 && $day === array_key_first($days) ? 'eager' : 'lazy' ?>" decoding="async">
    </a>
    <?php endforeach ?>
  </div>
</section>
<?php endforeach ?>

<?php if ($prev || $next): ?>
<nav class="pager">
  <?php if ($prev): ?><a href="<?= h($prev) ?>">← Plus récents</a><?php else: ?><span></span><?php endif ?>
  <?php if ($next): ?><a href="<?= h($next) ?>">Plus anciens →</a><?php endif ?>
</nav>
<?php endif ?>
