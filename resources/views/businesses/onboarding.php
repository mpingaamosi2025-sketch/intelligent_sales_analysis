<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="/assets/css/auth.css">
    <title>Create a business - Sales Intelligence System</title>
</head>
<body>
<main>
    <h1>Create your business</h1>
    <p>Register a business to set up its owner access and open your workspace.</p>

    <?php if (isset($errors['_form'])): ?>
        <p role="alert"><?= $escape($errors['_form']) ?></p>
    <?php endif ?>

    <form method="post" action="/businesses">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">

        <label for="business_name">Business name</label>
        <input
            id="business_name"
            name="business_name"
            maxlength="180"
            required
            value="<?= $escape($old['business_name'] ?? '') ?>"
        >
        <?php if (isset($errors['business_name'])): ?>
            <p role="alert"><?= $escape($errors['business_name']) ?></p>
        <?php endif ?>

        <label for="business_type">Business type</label>
        <select id="business_type" name="business_type" required>
            <option value="">Select a type</option>
            <?php foreach ([
                'PRODUCT_ONLY' => 'Products',
                'SERVICE_ONLY' => 'Services',
                'MIXED' => 'Products and services',
            ] as $value => $label): ?>
                <option
                    value="<?= $escape($value) ?>"
                    <?= ($old['business_type'] ?? '') === $value ? 'selected' : '' ?>
                ><?= $escape($label) ?></option>
            <?php endforeach ?>
        </select>
        <?php if (isset($errors['business_type'])): ?>
            <p role="alert"><?= $escape($errors['business_type']) ?></p>
        <?php endif ?>

        <label for="business_description">Description (optional)</label>
        <textarea
            id="business_description"
            name="business_description"
            rows="4"
        ><?= $escape($old['business_description'] ?? '') ?></textarea>
        <?php if (isset($errors['business_description'])): ?>
            <p role="alert"><?= $escape($errors['business_description']) ?></p>
        <?php endif ?>

        <label for="timezone">Time zone</label>
        <input
            id="timezone"
            name="timezone"
            maxlength="64"
            required
            value="<?= $escape($old['timezone'] ?? 'Africa/Dar_es_Salaam') ?>"
        >
        <?php if (isset($errors['timezone'])): ?>
            <p role="alert"><?= $escape($errors['timezone']) ?></p>
        <?php endif ?>

        <label for="contact_information">Contact information (optional)</label>
        <input
            id="contact_information"
            name="contact_information"
            maxlength="255"
            value="<?= $escape($old['contact_information'] ?? '') ?>"
        >
        <?php if (isset($errors['contact_information'])): ?>
            <p role="alert"><?= $escape($errors['contact_information']) ?></p>
        <?php endif ?>

        <p>Currency: TZS</p>
        <button type="submit">Create business</button>
    </form>
    <p><a href="/dashboard">Back to dashboard</a></p>
</main>
</body>
</html>
