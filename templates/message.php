<section class="narrow">
  <h1><?= h($title) ?></h1>
  <p><?= nl2br(h($message)) ?></p>
  <?php if (!empty($link)): ?><p><a class="btn" href="<?= h($link) ?>"><?= h($linkLabel ?? 'Continuer') ?></a></p><?php endif ?>
</section>
