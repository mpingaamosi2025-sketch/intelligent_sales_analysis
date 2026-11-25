<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="/assets/css/auth.css">
    <title>Login - Sales Intelligence System</title>
</head>
<body>
<main>
    <h1>Log in</h1>
    <?php if (isset($success) && is_string($success) && $success !== ''): ?>
        <p><?= $escape($success) ?></p>
    <?php endif; ?>
    <?php if (!empty($errors['credentials'])): ?>
        <p><?= $escape($errors['credentials']) ?></p>
    <?php endif; ?>
    <form method="post" action="/login">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
        <label for="email">Email</label>
        <input id="email" name="email" type="email" maxlength="190" autocomplete="username" required value="<?= $escape($old['email'] ?? '') ?>">
        <?php if (!empty($errors['email'])): ?><p><?= $escape($errors['email']) ?></p><?php endif; ?>
        <label for="password">Password</label>
        <input id="password" name="password" type="password" maxlength="1024" autocomplete="current-password" required>
        <?php if (!empty($errors['password'])): ?><p><?= $escape($errors['password']) ?></p><?php endif; ?>
        <button type="submit">Log in</button>
    </form>
    <p><a href="/register">Create an account</a></p>
</main>
</body>
</html>
