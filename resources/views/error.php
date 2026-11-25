<main>
    <h1><?= $escape($status) ?> - <?= $escape($title) ?></h1>
    <?php if (isset($detail) && $detail !== null): ?>
        <p><?= $escape($detail) ?></p>
    <?php endif; ?>
</main>
