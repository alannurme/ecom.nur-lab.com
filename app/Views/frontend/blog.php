<?= view('frontend/layouts/header', ['site_name' => $site_name, 'categories' => $categories]) ?>

<main class="py-4">
    <div class="container">
        <h3 class="fs-22 fw-800 text-dark mb-4"><i class="las la-newspaper text-primary mr-1"></i> Latest Blog Posts</h3>

        <?php if (!empty($blogs)): ?>
            <div class="row">
                <?php foreach ($blogs as $post): ?>
                    <div class="col-md-4 mb-4">
                        <div class="card border shadow-sm h-100 rounded-lg overflow-hidden">
                            <?php if (!empty($post['banner_path'])): ?>
                                <img src="<?= base_url($post['banner_path']) ?>" class="card-img-top" style="height: 200px; object-fit: cover;" alt="<?= esc($post['title']) ?>">
                            <?php endif; ?>
                            <div class="card-body d-flex flex-column">
                                <?php if (!empty($post['category_name'])): ?>
                                    <span class="badge badge-soft-primary mb-2 align-self-start"><?= esc($post['category_name']) ?></span>
                                <?php endif; ?>
                                <h5 class="fw-700 text-dark"><?= esc($post['title']) ?></h5>
                                <p class="text-secondary fs-13 flex-grow-1"><?= esc($post['short_description'] ?? '') ?></p>
                                <a href="<?= base_url('blog/' . esc($post['slug'])) ?>" class="btn btn-sm btn-outline-primary align-self-start">Read More</a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="bg-white rounded-lg border shadow-sm text-center py-5">
                <i class="las la-newspaper fs-48 text-muted mb-2"></i>
                <h5 class="fw-700 text-dark">No blog posts published yet</h5>
                <p class="text-muted fs-13 mb-0">Check back later for articles and updates.</p>
            </div>
        <?php endif; ?>
    </div>
</main>

<?= view('frontend/layouts/footer', ['site_name' => $site_name]) ?>
