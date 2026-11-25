<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="/assets/css/auth.css">
    <title>Register - Sales Intelligence System</title>
</head>
<body>
<main>
    <h1>Create an account</h1>
    <form method="post" action="/register">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
        <label for="full_name">Full name</label>
        <input id="full_name" name="full_name" type="text" maxlength="150" autocomplete="name" required value="<?= $escape($old['full_name'] ?? '') ?>">
        <?php if (!empty($errors['full_name'])): ?><p><?= $escape($errors['full_name']) ?></p><?php endif; ?>
        <label for="email">Email</label>
        <input id="email" name="email" type="email" maxlength="190" autocomplete="username" required value="<?= $escape($old['email'] ?? '') ?>">
        <?php if (!empty($errors['email'])): ?><p><?= $escape($errors['email']) ?></p><?php endif; ?>
        <label for="password">Password</label>
        <input id="password" name="password" type="password" minlength="12" maxlength="1024" autocomplete="new-password" required>
        <?php if (!empty($errors['password'])): ?><p><?= $escape($errors['password']) ?></p><?php endif; ?>
        <label for="password_confirmation">Confirm password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" minlength="12" maxlength="1024" autocomplete="new-password" required>
        <?php if (!empty($errors['password_confirmation'])): ?><p><?= $escape($errors['password_confirmation']) ?></p><?php endif; ?>
        <button type="submit">Register</button>
    </form>
    <p><a href="/login">Already have an account?</a></p>
</main>
</body>
</html>
