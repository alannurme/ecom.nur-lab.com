<?= view('admin/layouts/header', ['page_title' => $page_title, 'site_name' => $site_name]) ?>

<?php $shipping = json_decode($order['shipping_address'] ?? '{}', true) ?: []; ?>

<div class="d-flex align-items-center justify-content-between mb-4">
    <div>
        <h2 class="fs-18 fw-700 text-dark mb-1">Order #<?= esc($order['code'] ?? $order['id']) ?></h2>
        <span class="fs-12 text-muted">Placed on <?= esc($order['created_at'] ?? '') ?></span>
    </div>
    <a href="<?= base_url('admin/orders') ?>" class="btn btn-soft-secondary btn-sm">
        <i class="las la-arrow-left mr-1"></i> Back to Orders
    </a>
</div>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success"><?= esc(session()->getFlashdata('success')) ?></div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-8 mb-4">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white border-bottom">
                <h6 class="mb-0 fw-700">Order Items</h6>
            </div>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th>Product</th>
                            <th>Price</th>
                            <th>Qty</th>
                            <th class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td class="fw-600"><?= esc($item['product_name'] ?? ('Product #' . $item['product_id'])) ?></td>
                                <td>৳<?= number_format((float) $item['price'], 2) ?></td>
                                <td><?= (int) $item['quantity'] ?></td>
                                <td class="text-right fw-700">৳<?= number_format((float) $item['price'] * (int) $item['quantity'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white border-bottom">
                <h6 class="mb-0 fw-700">Customer & Shipping</h6>
            </div>
            <div class="card-body fs-13">
                <p class="mb-1"><strong>Name:</strong> <?= esc($shipping['name'] ?? $order['customer_name'] ?? 'Guest') ?></p>
                <p class="mb-1"><strong>Email:</strong> <?= esc($shipping['email'] ?? $order['customer_email'] ?? 'N/A') ?></p>
                <p class="mb-1"><strong>Phone:</strong> <?= esc($shipping['phone'] ?? 'N/A') ?></p>
                <p class="mb-2"><strong>Address:</strong> <?= esc($shipping['address'] ?? 'N/A') ?></p>
                <hr>
                <p class="mb-1"><strong>Payment Type:</strong> <?= esc(ucwords(str_replace('_', ' ', $order['payment_type'] ?? ''))) ?></p>
                <p class="mb-0 fs-16 fw-800 text-primary">Grand Total: ৳<?= number_format((float) ($order['grand_total'] ?? 0), 2) ?></p>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom">
                <h6 class="mb-0 fw-700">Update Status</h6>
            </div>
            <div class="card-body">
                <form action="<?= base_url('admin/orders/update-status') ?>" method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                    <div class="form-group mb-3">
                        <label class="fs-13 fw-600">Payment Status</label>
                        <select name="payment_status" class="form-control">
                            <?php foreach (['unpaid', 'paid', 'refunded'] as $ps): ?>
                                <option value="<?= $ps ?>" <?= ($order['payment_status'] ?? '') === $ps ? 'selected' : '' ?>><?= ucfirst($ps) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-3">
                        <label class="fs-13 fw-600">Delivery Status</label>
                        <select name="delivery_status" class="form-control">
                            <?php foreach (['pending', 'confirmed', 'picked_up', 'on_the_way', 'delivered', 'cancelled'] as $ds): ?>
                                <option value="<?= $ds ?>" <?= ($order['delivery_status'] ?? '') === $ds ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $ds)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block fw-600">Update Order</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?= view('admin/layouts/footer') ?>
