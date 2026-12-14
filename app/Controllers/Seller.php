<?php

namespace App\Controllers;

use App\Models\CategoryModel;
use App\Models\SettingModel;

class Seller extends BaseController
{
    protected $session;
    protected $db;

    public function __construct()
    {
        $this->session = \Config\Services::session();
        $this->db = \Config\Database::connect();
    }

    public function login()
    {
        $categoryModel = new CategoryModel();
        $settingModel = new SettingModel();

        $data = [
            'page_title' => 'Seller Login',
            'site_name' => $settingModel->getSetting('website_name', 'NUR-LAB ECOM'),
            'categories' => $categoryModel->getMainCategories(12),
            'system_logo' => $settingModel->getSetting('system_logo', 'assets/img/logo.png')
        ];

        return view('seller/login', $data);
    }

    public function loginProcess()
    {
        $email = trim((string) $this->request->getPost('email'));
        $password = (string) $this->request->getPost('password');

        if ($email === '' || $password === '') {
            return redirect()->back()->with('error', 'Email and password are required.');
        }

        $user = $this->db->table('users')
            ->where('email', $email)
            ->whereIn('user_type', ['seller', 'admin'])
            ->get()
            ->getRowArray();

        if ($user && !empty($user['password']) && password_verify($password, $user['password'])) {
            unset($user['password']);
            $this->session->regenerate();
            $this->session->set('seller', $user);
            return redirect()->to(base_url('seller/dashboard'));
        }

        return redirect()->back()->with('error', 'Invalid seller email or password credentials.');
    }

    public function register()
    {
        $categoryModel = new CategoryModel();
        $settingModel = new SettingModel();

        $data = [
            'page_title' => 'Seller Registration',
            'site_name' => $settingModel->getSetting('website_name', 'NUR-LAB ECOM'),
            'categories' => $categoryModel->getMainCategories(12)
        ];

        return view('seller/register', $data);
    }

    public function registerProcess()
    {
        $name = trim((string) $this->request->getPost('name'));
        $shopName = trim((string) $this->request->getPost('shop_name'));
        $email = trim((string) $this->request->getPost('email'));
        $password = (string) $this->request->getPost('password');

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            return redirect()->back()->with('error', 'Please provide a valid name, email, and a password of at least 6 characters.');
        }

        $exists = $this->db->table('users')->where('email', $email)->get()->getRowArray();
        if ($exists) {
            return redirect()->back()->with('error', 'Email is already registered.');
        }

        $this->db->transStart();
        $userData = [
            'user_type' => 'seller',
            'name' => $name,
            'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ];

        $this->db->table('users')->insert($userData);
        $userId = $this->db->insertID();

        $shopLabel = $shopName !== '' ? $shopName : ($name . "'s Shop");
        // Create shop record
        $this->db->table('shops')->insert([
            'user_id' => $userId,
            'name' => $shopLabel,
            'slug' => trim(preg_replace('/[^A-Za-z0-9-]+/', '-', strtolower($shopLabel)), '-') . '-' . rand(1000, 9999),
            'verification_status' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ]);
        $this->db->transComplete();

        if ($this->db->transStatus() === false) {
            return redirect()->back()->with('error', 'Registration failed. Please try again.');
        }

        unset($userData['password']);
        $userData['id'] = $userId;
        $this->session->regenerate();
        $this->session->set('seller', $userData);

        return redirect()->to(base_url('seller/dashboard'));
    }

    public function dashboard()
    {
        $seller = $this->session->get('seller');
        if (!$seller) {
            return redirect()->to(base_url('seller/login'));
        }

        $settingModel = new SettingModel();
        $categoryModel = new CategoryModel();
        $sellerId = (int) ($seller['id'] ?? 0);

        $totalProducts = $this->db->table('products')->where('user_id', $sellerId)->countAllResults();
        $totalOrders = $this->db->table('orders')->where('seller_id', $sellerId)->countAllResults();
        $earningsRow = $this->db->table('orders')
            ->selectSum('grand_total')
            ->where('seller_id', $sellerId)
            ->where('payment_status', 'paid')
            ->get()
            ->getRowArray();
        $totalEarnings = (float) ($earningsRow['grand_total'] ?? 0);

        $shop = $this->db->table('shops')->where('user_id', $sellerId)->get()->getRowArray();

        $data = [
            'page_title' => 'Seller Dashboard',
            'site_name' => $settingModel->getSetting('website_name', 'NUR-LAB ECOM'),
            'categories' => $categoryModel->getMainCategories(12),
            'seller' => $seller,
            'shop' => $shop,
            'total_products' => $totalProducts,
            'total_orders' => $totalOrders,
            'total_earnings' => $totalEarnings,
        ];

        return view('seller/dashboard', $data);
    }

    public function logout()
    {
        $this->session->remove('seller');
        return redirect()->to(base_url('seller/login'));
    }
}
