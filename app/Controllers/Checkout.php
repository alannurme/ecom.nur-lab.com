<?php

namespace App\Controllers;

use App\Models\CategoryModel;
use App\Models\SettingModel;

class Checkout extends BaseController
{
    protected $session;
    protected $db;

    public function __construct()
    {
        $this->session = \Config\Services::session();
        $this->db = \Config\Database::connect();
    }

    public function index()
    {
        $categoryModel = new CategoryModel();
        $settingModel = new SettingModel();

        $cart = $this->session->get('cart') ?? [];
        if (empty($cart)) {
            return redirect()->to(base_url('cart'))->with('error', 'Your cart is empty.');
        }

        $total = 0;
        foreach ($cart as $item) {
            $total += max(0, (float) ($item['price'] ?? 0)) * max(1, (int) ($item['qty'] ?? 1));
        }

        $shippingCost = (float) $settingModel->getSetting('flat_rate_shipping_cost', 60.00);

        $data = [
            'site_name'       => $settingModel->getSetting('website_name', 'NUR-LAB ECOM'),
            'categories'      => $categoryModel->getMainCategories(12),
            'cart'            => $cart,
            'total'           => $total,
            'shipping_cost'   => $shippingCost,
            'cod_active'      => (int)$settingModel->getSetting('cash_on_delivery', 1),
            'piprapay_active' => (int)$settingModel->getSetting('piprapay', 1),
            'piprapay_title'  => $settingModel->getSetting('piprapay_display_title', 'PipraPay / Online Payment')
        ];

        return view('frontend/checkout', $data);
    }

    public function process()
    {
        $cart = $this->session->get('cart') ?? [];
        if (empty($cart)) {
            return redirect()->to(base_url('cart'))->with('error', 'Your cart is empty.');
        }

        $name = trim((string) $this->request->getPost('name'));
        $email = trim((string) $this->request->getPost('email'));
        $phone = trim((string) $this->request->getPost('phone'));
        $address = trim((string) $this->request->getPost('address'));
        $paymentMethod = trim((string) ($this->request->getPost('payment_option') ?? 'cash_on_delivery'));

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '' || $address === '') {
            return redirect()->back()->withInput()->with('error', 'Please fill in all required shipping fields accurately.');
        }

        $settingModel = new SettingModel();
        $codActive = (int) $settingModel->getSetting('cash_on_delivery', 1);
        $piprapayActive = (int) $settingModel->getSetting('piprapay', 1);

        $allowedMethods = [];
        if ($codActive === 1) $allowedMethods[] = 'cash_on_delivery';
        if ($piprapayActive === 1) $allowedMethods[] = 'online_payment';

        if (!in_array($paymentMethod, $allowedMethods, true)) {
            return redirect()->back()->withInput()->with('error', 'Selected payment method is not available.');
        }

        $productModel = new \App\Models\ProductModel();
        $lineItems = [];
        $subtotal = 0.0;
        $shippingType = (string) $settingModel->getSetting('shipping_type', 'flat_rate');
        $shipping = $shippingType === 'flat_rate'
            ? (float) $settingModel->getSetting('flat_rate_shipping_cost', 60.00)
            : 0.0;

        $this->db->transStart();

        foreach ($cart as $cartKey => $item) {
            $productId = (int) ($item['id'] ?? $cartKey);
            $qty = max(1, (int) ($item['qty'] ?? 1));

            $product = $this->db->table('products')
                ->where('id', $productId)
                ->where('published', 1)
                ->get()
                ->getRowArray();

            if (!$product) {
                $this->db->transRollback();
                return redirect()->to(base_url('cart'))->with('error', 'One of the products in your cart is no longer available.');
            }

            if ((int) $product['current_stock'] < $qty) {
                $this->db->transRollback();
                return redirect()->to(base_url('cart'))->with('error', 'Insufficient stock for ' . esc($product['name']) . '.');
            }

            $unitPrice = $productModel->calculateFinalPrice($product);
            $itemShipping = $shippingType === 'product_wise' ? (float) ($product['shipping_cost'] ?? 0) : 0.0;
            if ($shippingType === 'product_wise') {
                $shipping += $itemShipping;
            }

            $subtotal += $unitPrice * $qty;
            $lineItems[] = [
                'product' => $product,
                'qty' => $qty,
                'price' => $unitPrice,
                'shipping_cost' => $itemShipping,
            ];
        }

        $grandTotal = $subtotal + $shipping;
        $orderCode = date('Ymd-His') . rand(10, 99);
        $sessionUser = $this->session->get('user');
        $userId = (int) ($sessionUser['id'] ?? 0);
        $primarySellerId = (int) ($lineItems[0]['product']['user_id'] ?? 1);

        // Save order to database
        $orderData = [
            'user_id' => $userId,
            'guest_id' => $userId > 0 ? null : rand(10000, 99999),
            'seller_id' => $primarySellerId,
            'shipping_type' => $shippingType,
            'shipping_address' => json_encode(['name' => $name, 'email' => $email, 'phone' => $phone, 'address' => $address]),
            'delivery_status' => 'pending',
            'payment_type' => $paymentMethod,
            'payment_status' => 'unpaid',
            'grand_total' => $grandTotal,
            'coupon_discount' => 0,
            'code' => $orderCode,
            'date' => strtotime('now'),
            'viewed' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ];

        $this->db->table('orders')->insert($orderData);
        $orderId = $this->db->insertID();

        foreach ($lineItems as $li) {
            $prod = $li['product'];
            $this->db->table('order_details')->insert([
                'order_id' => $orderId,
                'seller_id' => (int) ($prod['user_id'] ?? 1),
                'product_id' => (int) $prod['id'],
                'price' => $li['price'],
                'tax' => 0,
                'shipping_cost' => $li['shipping_cost'],
                'quantity' => $li['qty'],
                'payment_status' => 'unpaid',
                'delivery_status' => 'pending',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);

            $this->db->table('products')
                ->where('id', (int) $prod['id'])
                ->set('current_stock', 'GREATEST(0, current_stock - ' . (int) $li['qty'] . ')', false)
                ->set('num_of_sale', 'num_of_sale + ' . (int) $li['qty'], false)
                ->update();
        }

        $this->db->transComplete();

        if ($this->db->transStatus() === false) {
            return redirect()->back()->with('error', 'Could not place order. Please try again.');
        }

        // If online payment selected, initiate PipraPay gateway redirect
        if ($paymentMethod === 'online_payment') {
            $apiKey = trim((string) $settingModel->getSetting('piprapay_api_key', ''));
            $baseUrl = rtrim((string) $settingModel->getSetting('piprapay_base_url', ''), '/');

            if ($apiKey !== '' && $baseUrl !== '') {
                $endpoint = (strpos($baseUrl, '/api') !== false ? $baseUrl : $baseUrl . '/api') . '/checkout/redirect';
                $payload = [
                    'amount'         => $grandTotal,
                    'currency'       => 'BDT',
                    'customer_name'  => $name,
                    'customer_email' => $email,
                    'customer_phone' => $phone,
                    'metadata'       => ['order_code' => $orderCode],
                    'redirect_url'   => base_url('checkout/piprapay-callback?order_code=' . urlencode($orderCode)),
                    'webhook_url'    => base_url('checkout/piprapay-webhook'),
                ];

                $ch = curl_init($endpoint);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 15);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'Content-Type: application/json',
                    'x-api-key: ' . $apiKey,
                    'Authorization: Bearer ' . $apiKey,
                ]);
                $response = curl_exec($ch);
                curl_close($ch);

                if ($response) {
                    $resData = json_decode($response, true);
                    $paymentUrl = $resData['pp_url'] ?? ($resData['data']['payment_url'] ?? ($resData['payment_url'] ?? ($resData['url'] ?? '')));
                    if (!empty($paymentUrl) && filter_var($paymentUrl, FILTER_VALIDATE_URL)) {
                        $this->session->remove('cart');
                        return redirect()->to($paymentUrl);
                    }
                }
            }

            // Gateway unavailable or misconfigured: keep order unpaid and inform customer
            $this->session->remove('cart');
            return redirect()->to(base_url('order-success/' . $orderCode))
                ->with('warning', 'Order created, but online payment gateway could not be reached. Status remains unpaid.');
        }

        // Clear cart
        $this->session->remove('cart');

        return redirect()->to(base_url('order-success/' . $orderCode));
    }

    public function piprapayCallback()
    {
        $orderCode = trim((string) $this->request->getGet('order_code'));
        $ppId = trim((string) ($this->request->getGet('pp_id') ?? $this->request->getGet('transaction_id') ?? ''));

        if ($orderCode === '') {
            return redirect()->to(base_url());
        }

        if ($ppId !== '') {
            $settingModel = new SettingModel();
            $apiKey = trim((string) $settingModel->getSetting('piprapay_api_key', ''));
            $baseUrl = rtrim((string) $settingModel->getSetting('piprapay_base_url', ''), '/');
            if ($apiKey !== '' && $baseUrl !== '') {
                $verifyEndpoint = (strpos($baseUrl, '/api') !== false ? $baseUrl : $baseUrl . '/api') . '/verify-payments';
                $ch = curl_init($verifyEndpoint);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['pp_id' => $ppId]));
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 10);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'Content-Type: application/json',
                    'x-api-key: ' . $apiKey,
                    'Authorization: Bearer ' . $apiKey,
                ]);
                $resp = curl_exec($ch);
                curl_close($ch);
                $data = $resp ? json_decode($resp, true) : null;
                if (is_array($data) && (($data['status'] ?? '') === 'completed' || ($data['payment_status'] ?? '') === 'paid')) {
                    $order = $this->db->table('orders')->where('code', $orderCode)->get()->getRowArray();
                    if ($order) {
                        $this->db->table('orders')->where('id', $order['id'])->update([
                            'payment_status' => 'paid',
                            'payment_details' => json_encode($data),
                            'updated_at' => date('Y-m-d H:i:s'),
                        ]);
                        $this->db->table('order_details')->where('order_id', $order['id'])->update([
                            'payment_status' => 'paid',
                            'updated_at' => date('Y-m-d H:i:s'),
                        ]);
                    }
                }
            }
        }

        return redirect()->to(base_url('order-success/' . $orderCode));
    }

    public function piprapayWebhook()
    {
        $payload = json_decode((string) $this->request->getBody(), true);
        if (!is_array($payload)) {
            return $this->response->setStatusCode(400)->setJSON(['status' => 'error']);
        }

        $settingModel = new SettingModel();
        $apiKey = trim((string) $settingModel->getSetting('piprapay_api_key', ''));
        $incomingKey = $this->request->getHeaderLine('x-api-key') ?: $this->request->getHeaderLine('mh-piprapay-api-key');

        if ($apiKey === '' || !hash_equals($apiKey, $incomingKey)) {
            return $this->response->setStatusCode(403)->setJSON(['status' => 'unauthorized']);
        }

        $orderCode = $payload['metadata']['order_code'] ?? ($payload['order_code'] ?? '');
        if ($orderCode !== '' && (($payload['status'] ?? '') === 'completed' || ($payload['payment_status'] ?? '') === 'paid')) {
            $order = $this->db->table('orders')->where('code', $orderCode)->get()->getRowArray();
            if ($order) {
                $this->db->table('orders')->where('id', $order['id'])->update([
                    'payment_status' => 'paid',
                    'payment_details' => json_encode($payload),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                $this->db->table('order_details')->where('order_id', $order['id'])->update([
                    'payment_status' => 'paid',
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
        }

        return $this->response->setJSON(['status' => 'ok']);
    }

    public function success($code)
    {
        $categoryModel = new CategoryModel();
        $settingModel = new SettingModel();

        $data = [
            'site_name' => $settingModel->getSetting('website_name', 'NUR-LAB ECOM'),
            'categories' => $categoryModel->getMainCategories(12),
            'order_code' => $code
        ];

        return view('frontend/order_success', $data);
    }
}
