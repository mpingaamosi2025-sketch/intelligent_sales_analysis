<main>
    <h1>Catalog</h1>
    <form method="get" action="/catalog">
        <label for="search">Search</label>
        <input id="search" name="search" value="<?= $escape($search) ?>">
        <button type="submit">Search</button>
    </form>

    <h2>Offerings</h2>
    <?php if ($items === []): ?>
        <p>No offerings found.</p>
    <?php else: ?>
        <table>
            <thead><tr><th>Name</th><th>Type</th><th>Price</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><?= $escape((string) $item['offering_name']) ?></td>
                    <td><?= $escape((string) $item['offering_type']) ?></td>
                    <td><?= $escape((string) $item['default_unit_price']) ?> TZS</td>
                    <td><?= $escape((string) $item['offering_status']) ?></td>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    <?php endif ?>

    <h2>Add offering</h2>
    <form method="post" action="/catalog">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
        <label>Type
            <select name="offering_type">
                <option value="PRODUCT">Product</option>
                <option value="SERVICE">Service</option>
            </select>
        </label>
        <label>Name <input name="offering_name" required></label>
        <label>SKU <input name="sku"></label>
        <label>Description <textarea name="description"></textarea></label>
        <label>Price (TZS) <input name="default_unit_price" inputmode="decimal" required></label>
        <label>Cost (TZS) <input name="unit_cost" inputmode="decimal"></label>
        <button type="submit">Create offering</button>
    </form>
</main>
