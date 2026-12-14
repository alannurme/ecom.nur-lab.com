<?= $this->include('admin/layouts/header') ?>

<div class="aiz-titlebar text-left mt-2 mb-3 px-3 px-md-2rem">
    <div class="row align-items-center">
        <div class="col">
            <h1 class="h3 fw-700"><?= !empty($page) ? 'Edit Page' : 'Add New Page' ?></h1>
        </div>
        <div class="col text-right">
            <a href="<?= base_url('admin/website/pages') ?>" class="btn btn-soft-secondary btn-sm">Back to Pages</a>
        </div>
    </div>
</div>

<div class="px-3 px-md-2rem mb-4">
    <div class="card shadow-sm border-0 rounded-2">
        <div class="card-body">
            <form action="<?= !empty($page) ? base_url('admin/website/pages/update/' . (int) $page['id']) : base_url('admin/website/pages/store') ?>" method="POST">
                <?= csrf_field() ?>
                <div class="form-group mb-3">
                    <label class="fs-14 fw-600">Page Title *</label>
                    <input type="text" name="title" class="form-control" value="<?= esc($page['title'] ?? '') ?>" required>
                </div>
                <?php if (empty($page)): ?>
                <div class="form-group mb-3">
                    <label class="fs-14 fw-600">Slug</label>
                    <input type="text" name="slug" class="form-control" placeholder="about-us">
                </div>
                <?php endif; ?>
                <div class="form-group mb-4">
                    <label class="fs-14 fw-600">Content</label>
                    <textarea name="content" rows="8" class="form-control aiz-text-editor"><?= esc($page['content'] ?? '') ?></textarea>
                </div>
                <button type="submit" class="btn btn-primary px-4 fw-600">Save Page</button>
            </form>
        </div>
    </div>
</div>

<?= $this->include('admin/layouts/footer') ?>
