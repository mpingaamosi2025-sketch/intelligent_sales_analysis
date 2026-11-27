<main>
    <h1>Customers</h1>
    <form method="get" action="/customers">
        <label for="search">Search</label>
        <input id="search" name="search" value="<?= $escape($search) ?>">
        <button type="submit">Search</button>
    </form>

    <?php if ($customers === []): ?>
        <p>No customers found.</p>
    <?php else: ?>
        <table>
            <thead><tr><th>Name</th><th>Phone</th><th>Email</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($customers as $customer): ?>
                <tr>
                    <td><?= $escape((string) $customer['customer_name']) ?></td>
                    <td><?= $escape((string) ($customer['phone_number'] ?? '')) ?></td>
                    <td><?= $escape((string) ($customer['email'] ?? '')) ?></td>
                    <td><?= $escape((string) $customer['customer_status']) ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    <?php endif ?>

    <h2>Add customer</h2>
    <form method="post" action="/customers">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
        <label>Name <input name="customer_name" required></label>
        <label>Phone <input name="phone_number"></label>
        <label>Email <input type="email" name="email"></label>
        <label>Notes <textarea name="notes"></textarea></label>
        <button type="submit">Create customer</button>
    </form>
</main>
