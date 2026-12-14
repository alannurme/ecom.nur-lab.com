<?php

namespace App\Controllers;

use App\Models\ProductModel;
use App\Models\CategoryModel;
use App\Models\SettingModel;

class Home extends BaseController
{
    public function index(): string
    {
        $productModel = new ProductModel();
        $categoryModel = new CategoryModel();
        $settingModel = new SettingModel();

        $db = \Config\Database::connect();
        $brands = $db->table('brands b')
            ->select('b.*, u.file_name as logo_path')
            ->join('uploads u', 'b.logo = u.id', 'left')
            ->limit(12)
            ->get()
            ->getResultArray();

        // Fetch category-wise products for home page showcases
        $mainCats = $categoryModel->getMainCategories(4);
        $categoryWiseProducts = [];
        foreach ($mainCats as $cat) {
            $catProducts = $productModel->getProductsByCategory($cat['id'], 6);
            if (!empty($catProducts)) {
                $categoryWiseProducts[] = [
                    'category' => $cat,
                    'products' => $catProducts
                ];
            }
        }

        // Fetch top sellers/shops
        $shops = $db->table('shops s')
            ->select('s.*, u.file_name as logo_path')
            ->join('uploads u', 's.logo = u.id', 'left')
            ->limit(6)
            ->get()
            ->getResultArray();

        // Fetch auction products
        $auction_products = $db->table('products p')
            ->select('p.*, u.file_name as thumbnail_path')
            ->join('uploads u', 'p.thumbnail_img = u.id', 'left')
            ->where('p.auction_product', 1)
            ->where('p.published', 1)
            ->where('p.approved', 1)
            ->limit(8)
            ->get()
            ->getResultArray();

        // Fetch wholesale products
        $wholesale_products = $db->table('products p')
            ->select('p.*, u.file_name as thumbnail_path')
            ->join('uploads u', 'p.thumbnail_img = u.id', 'left')
            ->where('p.wholesale_product', 1)
            ->where('p.published', 1)
            ->where('p.approved', 1)
            ->limit(8)
            ->get()
            ->getResultArray();

        $data = [
            'site_name'             => $settingModel->getSetting('website_name', 'NUR-LAB ECOM'),
            'sliders'               => $settingModel->getSliders(),
            'categories'            => $categoryModel->getMainCategories(12),
            'featured_categories'   => $categoryModel->getFeaturedCategories(8),
            'hot_categories'        => $categoryModel->getHotCategories(12),
            'featured_products'     => $productModel->getFeaturedProducts(10),
            'todays_deals'          => $productModel->getTodaysDeals(10),
            'latest_products'       => $productModel->getLatestProducts(24),
            'auction_products'      => $auction_products,
            'wholesale_products'    => $wholesale_products,
            'category_wise_products'=> $categoryWiseProducts,
            'home_showcase_categories' => $categoryModel->getHomeShowcaseCategories(6),
            'shops'                 => $shops,
            'brands'                => $brands,
            'productModel'          => $productModel
        ];

        return view('frontend/home', $data);
    }

    public function blog()
    {
        $categoryModel = new CategoryModel();
        $settingModel = new SettingModel();
        $db = \Config\Database::connect();

        $blogs = [];
        if ($db->tableExists('blogs')) {
            $blogs = $db->table('blogs b')
                ->select('b.*, bc.category_name, u.file_name as banner_path')
                ->join('blog_categories bc', 'b.category_id = bc.id', 'left')
                ->join('uploads u', 'b.banner = u.id', 'left')
                ->where('b.status', 1)
                ->orderBy('b.id', 'DESC')
                ->get()
                ->getResultArray();
        }

        return view('frontend/blog', [
            'site_name'  => $settingModel->getSetting('website_name', 'NUR-LAB ECOM'),
            'categories' => $categoryModel->getMainCategories(12),
            'blogs'      => $blogs,
        ]);
    }

    public function blogDetail($slug)
    {
        $categoryModel = new CategoryModel();
        $settingModel = new SettingModel();
        $db = \Config\Database::connect();

        $post = null;
        if ($db->tableExists('blogs')) {
            $post = $db->table('blogs b')
                ->select('b.*, bc.category_name, u.file_name as banner_path')
                ->join('blog_categories bc', 'b.category_id = bc.id', 'left')
                ->join('uploads u', 'b.banner = u.id', 'left')
                ->where('b.slug', $slug)
                ->where('b.status', 1)
                ->get()
                ->getRowArray();
        }

        if (!$post) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Blog post not found.');
        }

        return view('frontend/blog_detail', [
            'site_name'  => $settingModel->getSetting('website_name', 'NUR-LAB ECOM'),
            'categories' => $categoryModel->getMainCategories(12),
            'post'       => $post,
        ]);
    }

    public function flashDeal($slug)
    {
        $db = \Config\Database::connect();
        $deal = $db->tableExists('flash_deals')
            ? $db->table('flash_deals')->where('slug', $slug)->get()->getRowArray()
            : null;

        if (!$deal) {
            return redirect()->to(base_url('products?discounted=1'));
        }

        return redirect()->to(base_url('products?discounted=1'));
    }

    public function subscribeNewsletter()
    {
        $email = trim((string) $this->request->getPost('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect()->back()->with('error', 'Please enter a valid email address.');
        }

        $db = \Config\Database::connect();
        if ($db->tableExists('subscribers')) {
            $exists = $db->table('subscribers')->where('email', $email)->get()->getRowArray();
            if (!$exists) {
                $db->table('subscribers')->insert([
                    'email'      => $email,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
        }

        return redirect()->back()->with('success', 'Subscribed to our newsletter successfully!');
    }
}
