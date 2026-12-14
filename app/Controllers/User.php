<?php

namespace App\Controllers;

use App\Models\CategoryModel;
use App\Models\SettingModel;

class User extends BaseController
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
            'site_name' => $settingModel->getSetting('website_name', 'NUR-LAB ECOM'),
            'categories' => $categoryModel->getMainCategories(12)
        ];

        return view('frontend/user/login', $data);
    }

    public function loginProcess()
    {
        $email = trim((string) $this->request->getPost('email'));
        $password = (string) $this->request->getPost('password');

        if ($email === '' || $password === '') {
            return redirect()->back()->with('error', 'Email and password are required.');
        }

        $user = $this->db->table('users')->where('email', $email)->get()->getRowArray();

        if ($user && !empty($user['password']) && password_verify($password, $user['password'])) {
            unset($user['password']);
            $this->session->regenerate();
            $this->session->set('user', $user);
            if (($user['user_type'] ?? '') === 'admin') {
                return redirect()->to(base_url('admin'));
            }
            return redirect()->to(base_url('user/dashboard'));
        }

        return redirect()->back()->with('error', 'Invalid email or password credentials.');
    }

    public function register()
    {
        $categoryModel = new CategoryModel();
        $settingModel = new SettingModel();

        $data = [
            'site_name' => $settingModel->getSetting('website_name', 'NUR-LAB ECOM'),
            'categories' => $categoryModel->getMainCategories(12)
        ];

        return view('frontend/user/register', $data);
    }

    public function registerProcess()
    {
        $name = trim((string) $this->request->getPost('name'));
        $email = trim((string) $this->request->getPost('email'));
        $password = (string) $this->request->getPost('password');

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            return redirect()->back()->with('error', 'Please enter a valid name, email, and password (minimum 6 characters).');
        }

        $exists = $this->db->table('users')->where('email', $email)->get()->getRowArray();
        if ($exists) {
            return redirect()->back()->with('error', 'Email is already registered.');
        }

        $userData = [
            'user_type' => 'customer',
            'name' => $name,
            'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ];

        $this->db->table('users')->insert($userData);
        $userId = $this->db->insertID();
        unset($userData['password']);
        $userData['id'] = $userId;

        $this->session->regenerate();
        $this->session->set('user', $userData);

        return redirect()->to(base_url('user/dashboard'));
    }

    public function dashboard()
    {
        $user = $this->session->get('user');
        if (!$user) {
            return redirect()->to(base_url('user/login'));
        }

        $categoryModel = new CategoryModel();
        $settingModel = new SettingModel();

        $data = [
            'site_name' => $settingModel->getSetting('website_name', 'NUR-LAB ECOM'),
            'categories' => $categoryModel->getMainCategories(12),
            'user' => $user
        ];

        return view('frontend/user/dashboard', $data);
    }

    public function logout()
    {
        $this->session->remove('user');
        return redirect()->to(base_url());
    }
}
