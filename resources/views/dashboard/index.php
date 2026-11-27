<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="/assets/css/auth.css">
    <title>Authenticated - Sales Intelligence System</title>
</head>
<body>
<main>
    <h1>Authenticated</h1>
    <p>Welcome<?= isset($user['full_name']) ? ', ' . $escape($user['full_name']) : '' ?>.</p>
    <?php if (is_string($success) && $success !== ''): ?>
        <p role="status"><?= $escape($success) ?></p>
    <?php endif ?>

    <?php if ($businesses === []): ?>
        <p>You do not have a business yet. Create one to continue.</p>
    <?php elseif (count($businesses) > 1): ?>
        <form method="post" action="/business/select">
            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
            <label for="business_id">Business</label>
            <select id="business_id" name="business_id">
                <?php foreach ($businesses as $business): ?>
                    <option
                        value="<?= $escape((string) $business['business_id']) ?>"
                        <?= (int) $business['business_id'] === $selectedBusinessId ? 'selected' : '' ?>
                    ><?= $escape((string) $business['business_name']) ?></option>
                <?php endforeach ?>
            </select>
            <button type="submit">Switch business</button>
        </form>
    <?php else: ?>
        <p>Business: <?= $escape($selectedBusinessName ?? '') ?></p>
    <?php endif ?>

    <?php if ($canViewCatalog): ?>
        <p><a href="/catalog">Catalog</a></p>
    <?php endif ?>
    <?php if ($canViewCustomers): ?>
        <p><a href="/customers">Customers</a></p>
    <?php endif ?>
    <p><a href="/businesses/new">Create another business</a></p>

    <form method="post" action="/logout">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
        <button type="submit">Log out</button>
    </form>
</main>
</body>
</html>
