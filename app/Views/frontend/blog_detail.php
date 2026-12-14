<?= view('frontend/layouts/header', ['site_name' => $site_name, 'categories' => $categories]) ?>

<main class="py-4">
    <div class="container">
        <div class="bg-white rounded-lg border shadow-sm p-4 p-md-5">
            <a href="<?= base_url('blog') ?>" class="btn btn-sm btn-soft-secondary mb-3"><i class="las la-arrow-left mr-1"></i> Back to Blogs</a>
            <h1 class="fw-800 text-dark mb-2"><?= esc($post['title']) ?></h1>
            <div class="text-muted fs-13 mb-4">
                <?php if (!empty($post['category_name'])): ?>
                    <span class="mr-3"><i class="las la-folder mr-1"></i><?= esc($post['category_name']) ?></span>
                <?php endif; ?>
                <span><i class="las la-calendar mr-1"></i><?= esc($post['created_at'] ?? '') ?></span>
            </div>
            <?php if (!empty($post['banner_path'])): ?>
                <img src="<?= base_url($post['banner_path']) ?>" class="img-fluid rounded mb-4" alt="<?= esc($post['title']) ?>">
            <?php endif; ?>
            <div class="fs-15 text-dark">
                <?= esc($post['description'] ?? $post['short_description'] ?? '') ?>
            </div>
        </div>
    </div>
</main>

<?= view('frontend/layouts/footer', ['site_name' => $site_name]) ?>
