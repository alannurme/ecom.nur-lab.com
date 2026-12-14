<?php

namespace App\Models;

use CodeIgniter\Model;

class CategoryModel extends Model
{
    protected $table = 'categories';

    public function __construct()
    {
        parent::__construct();
        $this->ensureSchemaIntegrity();
    }

    public function ensureSchemaIntegrity(): void
    {
        static $done = false;
        if ($done) return;
        $done = true;

        try {
            $db = \Config\Database::connect();
            if (!$db->tableExists('categories')) return;

            $requiredColumns = [
                'home_showcase' => "TINYINT(1) DEFAULT 0",
                'hot_category'  => "VARCHAR(10) DEFAULT '0'",
                'featured'      => "INT(11) DEFAULT 0",
                'cover_image'   => "VARCHAR(100) NULL DEFAULT NULL"
            ];

            foreach ($requiredColumns as $column => $definition) {
                if (!$db->fieldExists($column, 'categories')) {
                    $db->query("ALTER TABLE `categories` ADD COLUMN `{$column}` {$definition}");
                }
            }
        } catch (\Throwable $e) {
            log_message('error', 'CategoryModel schema auto-repair notice: ' . $e->getMessage());
        }
    }

    public function getAllDescendantIds(int $categoryId, array &$visited = []): array
    {
        if (isset($visited[$categoryId])) {
            return [];
        }
        $visited[$categoryId] = true;

        $db = \Config\Database::connect();
        $ids = [];
        $children = $db->table('categories')->select('id')->where('parent_id', $categoryId)->get()->getResultArray();
        foreach ($children as $child) {
            $childId = (int) $child['id'];
            if (!isset($visited[$childId])) {
                $ids[] = $childId;
                $ids = array_merge($ids, $this->getAllDescendantIds($childId, $visited));
            }
        }
        return $ids;
    }

    public function getAllSubcategoriesRecursive(int $categoryId, array &$visited = []): array
    {
        if (isset($visited[$categoryId])) {
            return [];
        }
        $visited[$categoryId] = true;

        $db = \Config\Database::connect();
        $builder = $db->table('categories c');
        $builder->select('c.*, COALESCE(u.file_name, IF(c.icon REGEXP "^[0-9]+$", NULL, c.icon)) as icon_img');
        $builder->join('uploads u', 'c.icon = u.id', 'left');
        $builder->where('c.parent_id', $categoryId);
        $builder->orderBy('c.order_level', 'DESC');
        $children = $builder->get()->getResultArray();

        $allSubs = [];
        foreach ($children as $child) {
            $childId = (int) $child['id'];
            if (!isset($visited[$childId])) {
                $allSubs[] = $child;
                $grandChildren = $this->getAllSubcategoriesRecursive($childId, $visited);
                if (!empty($grandChildren)) {
                    $allSubs = array_merge($allSubs, $grandChildren);
                }
            }
        }
        return $allSubs;
    }

    private function getCacheVersion(): int
    {
        try {
            $cache = \Config\Services::cache();
            $ver = (int) ($cache->get('cat_cache_version') ?? 1);
            return $ver > 0 ? $ver : 1;
        } catch (\Throwable $e) {
            return 1;
        }
    }

    public function clearCache(): void
    {
        try {
            $cache = \Config\Services::cache();
            $ver = (int) ($cache->get('cat_cache_version') ?? 1);
            $cache->save('cat_cache_version', $ver + 1, 86400);
        } catch (\Throwable $e) {
            // Ignore cache errors
        }
    }

    public function getMainCategories(int $limit = 50): array
    {
        $cacheKey = 'cat_main_' . $this->getCacheVersion() . '_' . $limit;
        try {
            $cache = \Config\Services::cache();
            $cached = $cache->get($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        } catch (\Throwable $e) {
            $cache = null;
        }

        try {
            $db = \Config\Database::connect();
            if (!$db->tableExists('categories')) {
                return [];
            }

            $allCategories = $db->table('categories c')
                ->select('c.*, u.file_name as icon_upload_path, ub.file_name as banner_upload_path')
                ->join('uploads u', 'c.icon = u.id', 'left')
                ->join('uploads ub', 'c.banner = ub.id', 'left')
                ->orderBy('c.order_level', 'DESC')
                ->orderBy('c.id', 'ASC')
                ->get()
                ->getResultArray();

            if (empty($allCategories)) {
                return [];
            }

            // Load published product counts per category in a single grouped query
            $productCounts = [];
            if ($db->tableExists('products')) {
                $countRows = $db->table('products')
                    ->select('category_id, COUNT(id) as cnt')
                    ->where('published', 1)
                    ->groupBy('category_id')
                    ->get()
                    ->getResultArray();
                foreach ($countRows as $cr) {
                    $productCounts[(int) $cr['category_id']] = (int) $cr['cnt'];
                }
            }

            $byParent = [];
            $roots = [];
            foreach ($allCategories as &$cat) {
                $cat['icon_img'] = !empty($cat['icon_upload_path'])
                    ? $cat['icon_upload_path']
                    : (!empty($cat['icon']) && !is_numeric($cat['icon']) ? $cat['icon'] : '');
                $cat['banner_img'] = !empty($cat['banner_upload_path'])
                    ? $cat['banner_upload_path']
                    : (!empty($cat['banner']) && !is_numeric($cat['banner']) ? $cat['banner'] : '');

                $parentId = (int) ($cat['parent_id'] ?? 0);
                if ($parentId === 0 || $parentId === (int) $cat['id']) {
                    $roots[] = &$cat;
                } else {
                    $byParent[$parentId][] = &$cat;
                }
            }
            unset($cat);

            // Fallback: if all categories have non-zero parent_id (or level=0), treat all as roots
            if (empty($roots)) {
                foreach ($allCategories as &$cat) {
                    if ((int) ($cat['level'] ?? 0) === 0) {
                        $roots[] = &$cat;
                    }
                }
                unset($cat);
                if (empty($roots)) {
                    $roots = $allCategories;
                }
            }

            $collectDescendants = static function (int $catId, array &$visited = []) use (&$byParent, &$collectDescendants): array {
                if (isset($visited[$catId])) {
                    return [];
                }
                $visited[$catId] = true;
                $list = [];
                foreach ($byParent[$catId] ?? [] as $child) {
                    $cid = (int) $child['id'];
                    if (!isset($visited[$cid])) {
                        $list[] = $child;
                        foreach ($collectDescendants($cid, $visited) as $grand) {
                            $list[] = $grand;
                        }
                    }
                }
                return $list;
            };

            $result = array_slice($roots, 0, $limit);
            foreach ($result as &$root) {
                $rootId = (int) $root['id'];
                $visited = [];
                $subs = $collectDescendants($rootId, $visited);
                $root['subcategories'] = $subs;

                $totalCount = $productCounts[$rootId] ?? 0;
                foreach ($subs as $sub) {
                    $totalCount += $productCounts[(int) $sub['id']] ?? 0;
                }
                $root['product_count'] = $totalCount;
            }
            unset($root);

            if (isset($cache)) {
                try {
                    $cache->save($cacheKey, $result, 300);
                } catch (\Throwable $e) {
                    // Ignore cache write errors
                }
            }

            return $result;
        } catch (\Throwable $e) {
            log_message('error', 'getMainCategories error: ' . $e->getMessage());
            return [];
        }
    }

    public function getFeaturedCategories(int $limit = 8): array
    {
        $cacheKey = 'cat_featured_' . $this->getCacheVersion() . '_' . $limit;
        try {
            $cache = \Config\Services::cache();
            $cached = $cache->get($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        } catch (\Throwable $e) {
            $cache = null;
        }

        $this->ensureSchemaIntegrity();
        try {
            $db = \Config\Database::connect();
            if (!$db->tableExists('categories')) return [];

            $results = [];
            if ($db->fieldExists('featured', 'categories')) {
                $builder = $db->table('categories c');
                $builder->select('c.*, u.file_name as banner_img');
                $builder->join('uploads u', 'c.banner = u.id', 'left');
                $builder->where('c.featured', 1);
                $builder->orderBy('c.order_level', 'DESC');
                $builder->limit($limit);
                $results = $builder->get()->getResultArray();
            }

            // Fallback to main categories if none are marked featured yet
            if (empty($results)) {
                $results = $db->table('categories c')
                    ->select('c.*, u.file_name as banner_img')
                    ->join('uploads u', 'c.banner = u.id', 'left')
                    ->groupStart()
                        ->where('c.parent_id', 0)
                        ->orWhere('c.parent_id IS NULL', null, false)
                    ->groupEnd()
                    ->orderBy('c.order_level', 'DESC')
                    ->limit($limit)
                    ->get()
                    ->getResultArray();
            }

            if (isset($cache)) {
                try {
                    $cache->save($cacheKey, $results, 300);
                } catch (\Throwable $e) {
                    // Ignore cache write errors
                }
            }

            return $results;
        } catch (\Throwable $e) {
            log_message('error', 'getFeaturedCategories error: ' . $e->getMessage());
            return [];
        }
    }

    public function getHotCategories(int $limit = 8): array
    {
        $cacheKey = 'cat_hot_' . $this->getCacheVersion() . '_' . $limit;
        try {
            $cache = \Config\Services::cache();
            $cached = $cache->get($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        } catch (\Throwable $e) {
            $cache = null;
        }

        $this->ensureSchemaIntegrity();
        try {
            $db = \Config\Database::connect();
            if (!$db->tableExists('categories')) return [];

            $results = [];
            if ($db->fieldExists('hot_category', 'categories')) {
                $builder = $db->table('categories c');
                $builder->select('c.*, u.file_name as banner_img, u2.file_name as icon_img');
                $builder->join('uploads u', 'c.banner = u.id', 'left');
                $builder->join('uploads u2', 'c.icon = u2.id', 'left');
                $builder->where('c.hot_category', '1');
                $builder->orderBy('c.order_level', 'DESC');
                $builder->limit($limit);
                $results = $builder->get()->getResultArray();
            }

            // Fallback to top-level categories if none are marked hot
            if (empty($results)) {
                $results = $db->table('categories c')
                    ->select('c.*, u.file_name as banner_img, u2.file_name as icon_img')
                    ->join('uploads u', 'c.banner = u.id', 'left')
                    ->join('uploads u2', 'c.icon = u2.id', 'left')
                    ->groupStart()
                        ->where('c.parent_id', 0)
                        ->orWhere('c.parent_id IS NULL', null, false)
                    ->groupEnd()
                    ->orderBy('c.order_level', 'DESC')
                    ->limit($limit)
                    ->get()
                    ->getResultArray();
            }

            if (isset($cache)) {
                try {
                    $cache->save($cacheKey, $results, 300);
                } catch (\Throwable $e) {
                    // Ignore cache write errors
                }
            }

            return $results;
        } catch (\Throwable $e) {
            log_message('error', 'getHotCategories error: ' . $e->getMessage());
            return [];
        }
    }

    public function getHomeShowcaseCategories(int $limit = 6): array
    {
        $cacheKey = 'cat_showcase_' . $this->getCacheVersion() . '_' . $limit;
        try {
            $cache = \Config\Services::cache();
            $cached = $cache->get($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        } catch (\Throwable $e) {
            $cache = null;
        }

        $this->ensureSchemaIntegrity();
        try {
            $db = \Config\Database::connect();
            if (!$db->tableExists('categories') || !$db->fieldExists('home_showcase', 'categories')) {
                return [];
            }

            $hasCover = $db->fieldExists('cover_image', 'categories');
            $builder = $db->table('categories c');
            if ($hasCover) {
                $builder->select('c.*, u.file_name as banner_img, u2.file_name as icon_img, u3.file_name as cover_img');
                $builder->join('uploads u3', 'c.cover_image = u3.id', 'left');
            } else {
                $builder->select('c.*, u.file_name as banner_img, u2.file_name as icon_img, NULL as cover_img', false);
            }
            $builder->join('uploads u', 'c.banner = u.id', 'left');
            $builder->join('uploads u2', 'c.icon = u2.id', 'left');
            $builder->where('c.home_showcase', 1);
            $builder->limit($limit);

            $categories = $builder->get()->getResultArray();

            if (empty($categories)) {
                return [];
            }

            $result = [];
            foreach ($categories as $cat) {
                $visited = [];
                $descendantIds = $this->getAllDescendantIds((int)$cat['id'], $visited);
                $catIds = array_merge([(int)$cat['id']], $descendantIds);

                $prodBuilder = $db->table('products p');
                $prodBuilder->select('p.*, COALESCE(u.file_name, p.thumbnail_img) as thumbnail_img');
                $prodBuilder->join('uploads u', 'p.thumbnail_img = u.id', 'left');
                $prodBuilder->where('p.published', 1);
                $prodBuilder->whereIn('p.category_id', $catIds);
                $prodBuilder->orderBy('p.id', 'DESC');
                $prodBuilder->limit(10);
                $cat['products'] = $prodBuilder->get()->getResultArray();

                // Only include if category has at least 1 product
                if (!empty($cat['products'])) {
                    $result[] = $cat;
                }
            }

            if (isset($cache)) {
                try {
                    $cache->save($cacheKey, $result, 300);
                } catch (\Throwable $e) {
                    // Ignore cache write errors
                }
            }

            return $result;
        } catch (\Throwable $e) {
            log_message('error', 'getHomeShowcaseCategories error: ' . $e->getMessage());
            return [];
        }
    }
}
