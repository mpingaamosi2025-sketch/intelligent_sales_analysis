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
    <form method="post" action="/logout">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
        <button type="submit">Log out</button>
    </form>
</main>
</body>
</html>
