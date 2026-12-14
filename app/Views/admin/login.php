<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Admin Login | <?= esc($site_name ?? 'NUR-LAB ECOM') ?></title>
    <link rel="stylesheet" href="https://maxst.icons8.com/vue-static/landings/line-awesome/line-awesome/1.3.0/css/line-awesome.min.css">
    <link rel="stylesheet" href="<?= base_url('assets/css/vendors.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/aiz-core.css') ?>">
    <style>
        body { background: #f1f5f9; font-family: 'Public Sans', sans-serif; }
        .login-card { border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 15px 35px rgba(15, 23, 42, 0.08); }
    </style>
</head>
<body class="d-flex align-items-center min-vh-100 py-5">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-5 col-lg-4">
                <div class="card login-card bg-white p-4 p-md-5">
                    <div class="text-center mb-4">
                        <h4 class="fw-800 text-dark mb-1">Admin Panel</h4>
                        <p class="text-muted fs-13 mb-0"><?= esc($site_name ?? 'NUR-LAB ECOM') ?></p>
                    </div>

                    <?php if (session()->getFlashdata('error')): ?>
                        <div class="alert alert-danger border-0 fs-13 mb-3">
                            <i class="las la-exclamation-circle mr-1"></i> <?= esc(session()->getFlashdata('error')) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (session()->getFlashdata('success')): ?>
                        <div class="alert alert-success border-0 fs-13 mb-3">
                            <i class="las la-check-circle mr-1"></i> <?= esc(session()->getFlashdata('success')) ?>
                        </div>
                    <?php endif; ?>

                    <form action="<?= base_url('admin/login-process') ?>" method="POST">
                        <?= csrf_field() ?>
                        <div class="form-group mb-3">
                            <label class="fw-700 fs-13 text-dark">Email Address</label>
                            <input type="email" name="email" class="form-control" placeholder="admin@example.com" required autofocus>
                        </div>
                        <div class="form-group mb-4">
                            <label class="fw-700 fs-13 text-dark">Password</label>
                            <input type="password" name="password" class="form-control" placeholder="••••••••" required>
                        </div>
                        <button type="submit" class="btn btn-primary btn-block btn-lg fw-700">
                            <i class="las la-sign-in-alt mr-1"></i> Sign In
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
